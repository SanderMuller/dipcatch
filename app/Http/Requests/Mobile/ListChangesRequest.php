<?php declare(strict_types=1);

namespace App\Http\Requests\Mobile;

use App\Actions\ShoppingList\ListChange;
use App\Actions\ShoppingList\ListChangeAction;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\Contracts\FluentRuleContract;
use SanderMuller\FluentValidation\FluentSchema;
use SanderMuller\FluentValidation\HasFluentRules;

/**
 * The app drops a whole batch that is refused, so only a request it could
 * never send is refused. A change without the `listed_at` it needs is skipped.
 */
final class ListChangesRequest extends FormRequest
{
    use HasFluentRules;

    public const int MAX_CHANGES = 200;

    /**
     * @return array<string, FluentRuleContract>
     */
    public function schema(FluentSchema $rules): array
    {
        return [
            'changes' => $rules->list()
                ->required()
                ->max(self::MAX_CHANGES)
                ->each([
                    'id' => $rules->string()->required()->max(64),
                    'product_id' => $rules->uuid()->required(),
                    'listed_at' => $rules->date()->nullable(),
                    'action' => $rules->string()->required()->enum(ListChangeAction::class),
                ]),
        ];
    }

    /**
     * @return list<ListChange>
     */
    public function changes(): array
    {
        /** @var list<array{id: string, product_id: string, listed_at?: ?string, action: string}> $rows */
        $rows = $this->safe()->array('changes');

        return array_map(static fn (array $row): ListChange => new ListChange(
            id: $row['id'],
            productId: mb_strtolower($row['product_id']),
            action: ListChangeAction::from($row['action']),
            listedAt: isset($row['listed_at']) ? CarbonImmutable::parse($row['listed_at']) : null,
        ), $rows);
    }
}
