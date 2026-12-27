<?php declare(strict_types=1);

namespace App\Actions\ShoppingList;

use App\Models\AppliedListChange;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Applies the shopping list changes an app kept while it had no connection,
 * in the order they were made.
 *
 * A change to an entry applies only while the product still has that same
 * entry, known by its `listed_at`. A product that was taken off and put back
 * on is a new entry, and an old cross-off must not touch it.
 *
 * An app that never got the answer sends the same changes again. By then the
 * person may have changed the product on the website, so a change that was
 * applied once is not applied a second time.
 */
final readonly class ApplyListChanges
{
    /** Applied changes to remember per account, so an app that never stops sending cannot fill the table. */
    public const int REMEMBERED = 5000;

    /**
     * @param  list<ListChange>  $changes
     * @return list<string>  The ids of the changes that did not apply.
     */
    public function __invoke(User $user, array $changes): array
    {
        return DB::transaction(function () use ($user, $changes): array {
            // Locked in one order, so two requests cannot wait on each other.
            $products = $user->products()
                ->whereKey(array_values(array_unique(array_map(static fn (ListChange $change): string => $change->productId, $changes))))
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy(static fn (Product $product): string => (string) $product->id);

            // After the lock, so the same request in parallel has finished.
            $known = AppliedListChange::query()
                ->where('user_id', $user->id)
                ->whereIn('change_hash', array_map(self::hash(...), $changes))
                ->pluck('change_hash')
                ->flip()
                ->all();
            $applied = [];
            $skipped = [];

            foreach ($changes as $change) {
                $hash = self::hash($change);

                if (isset($known[$hash]) || isset($applied[$hash])) {
                    continue;
                }

                $product = $products->get($change->productId);

                if ($product instanceof Product && $this->apply($product, $change)) {
                    $applied[$hash] = ['user_id' => $user->id, 'change_hash' => $hash, 'applied_at' => now()];
                } else {
                    $skipped[] = $change->id;
                }
            }

            if ($applied !== []) {
                AppliedListChange::query()->insert(array_values($applied));
                self::forgetOldest($user);
            }

            return $skipped;
        });
    }

    private static function forgetOldest(User $user): void
    {
        $newestToForget = AppliedListChange::query()
            ->where('user_id', $user->id)
            ->latest('id')
            ->skip(self::REMEMBERED)
            ->value('id');

        if ($newestToForget !== null) {
            AppliedListChange::query()->where('user_id', $user->id)->where('id', '<=', $newestToForget)->delete();
        }
    }

    /** The product is part of it, for an app that would use an id twice. */
    private static function hash(ListChange $change): string
    {
        return hash('sha256', "{$change->id}|{$change->productId}|{$change->action->value}");
    }

    /** False when the entry the change was made on is gone. */
    private function apply(Product $product, ListChange $change): bool
    {
        if ($change->action === ListChangeAction::Add) {
            // An open product keeps its place in the list.
            if (! $product->isOnShoppingList() || $product->isCrossedOff()) {
                $product->addToShoppingList();
            }

            return true;
        }

        if ($change->listedAt === null || $product->listed_at?->getTimestamp() !== $change->listedAt->getTimestamp()) {
            return false;
        }

        if ($change->action === ListChangeAction::Remove) {
            $product->removeFromShoppingList();

            return true;
        }

        $crossedOff = $change->action === ListChangeAction::CrossOff;

        if ($product->isCrossedOff() !== $crossedOff) {
            $product->setCrossedOff($crossedOff);
        }

        return true;
    }
}
