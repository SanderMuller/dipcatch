<?php declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Actions\Shops\TrackedElsewhere;
use App\Actions\Tracking\ConfirmShop;
use App\Actions\Tracking\DuplicateShop;
use App\Actions\Tracking\PreviewShopForProduct;
use App\Billing\PlanLimitReached;
use App\Mcp\Concerns\InteractsWithOwner;
use App\Mcp\Support\ProbeReporter;
use App\Mcp\Support\ProductPresenter;
use App\Models\Product;
use App\PriceAdapters\VariantCandidate;
use App\Support\Drafts\DraftFailure;
use App\Support\PackSize;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('add_shop')]
#[Title('Add shop')]
#[Description('Adds a shop to a tracked product, from the link to its product page. It takes two calls: without `draft` it reads the page, returns the name, price and pack size it found, and adds nothing yet; with the returned `draft` and confirm: true it adds the shop. The first call adds a note when the pack size or the product seems to differ from the shops already there, and the user decides. A shop is accepted even when its price is high today, because tracking is for catching a later drop. With `keep_as_link: true` a single call saves the link right away, without reading the page or a price.')]
#[IsReadOnly(false)]
#[IsDestructive(false)]
#[IsOpenWorld]
final class AddShopTool extends Tool
{
    use InteractsWithOwner;

    public function __construct(
        private readonly ProbeReporter $reporter,
        private readonly ProductPresenter $presenter,
    ) {}

    public function handle(Request $request): Response|ResponseFactory
    {
        // One message per mistake. `required_without:draft` and
        // `required_unless:confirm,true` are each true too often on their own,
        // and either one alone leaves a case answering with two sentences that
        // steer opposite ways.
        $arguments = $request->all();
        $confirming = ($arguments['confirm'] ?? null) === true;
        $draftSent = ($arguments['draft'] ?? '') !== '';
        $keepingAsLink = ($arguments['keep_as_link'] ?? null) === true;

        $validated = $request->validate([
            'product_id' => ['required', 'uuid'],
            'url' => [Rule::requiredIf(! $confirming && ! $draftSent), 'nullable', 'string', 'max:2048'],
            'draft' => [Rule::requiredIf($confirming && ! $keepingAsLink), 'prohibited_unless:confirm,true', 'nullable', 'string'],
            // `strict`, because 1 and "1" pass a plain `boolean` and then fail
            // the `=== true` below — the preview branch, on a call that meant
            // to confirm.
            'confirm' => ['nullable', 'boolean:strict'],
            // A key can be an offer URL, so longer than a name; the column is text.
            'variant_key' => ['nullable', 'string', 'max:2048'],
            'keep_as_link' => ['nullable', 'boolean:strict', Rule::prohibitedIf($keepingAsLink && $confirming)],
        ], [
            'url.required' => 'Pass a url to preview a product page.',
            'confirm.boolean' => 'confirm takes a JSON boolean: true or false, not a number and not a string.',
            'draft.prohibited_unless' => 'A draft adds the shop only with confirm: true. Send the draft again with confirm: true once the user has agreed to the preview, or drop the draft to preview a url instead.',
            'draft.required' => 'Pass the draft from the preview call alongside confirm: true.',
            'keep_as_link.prohibited' => 'keep_as_link cannot be combined with confirm: true. To add the shop you previewed, send the draft with confirm: true and without keep_as_link. To keep a page DipCatch cannot read, send its url with keep_as_link: true and no draft or confirm.',
        ]);

        $product = $this->ownedProduct($request, $this->str($validated, 'product_id'));

        if ($product === null) {
            return Response::error('No such product.');
        }

        if (($validated['keep_as_link'] ?? null) === true) {
            return $this->keepAsLink($product, $this->str($validated, 'url'));
        }

        if ($confirming) {
            try {
                $shop = app(ConfirmShop::class)($this->user($request), $product, $this->str($validated, 'draft'));
            } catch (DuplicateShop $e) {
                return Response::error($e->getMessage());
            } catch (PlanLimitReached $e) {
                return Response::error($e->forAssistant);
            }

            if ($shop instanceof DraftFailure) {
                return Response::error($shop->message('add_shop'));
            }

            $product->refresh()->load('shops');

            return Response::structured($this->presenter->detail($product));
        }

        $variantKey = is_string($validated['variant_key'] ?? null) ? $validated['variant_key'] : null;

        $result = app(PreviewShopForProduct::class)($this->user($request), $product, $this->str($validated, 'url'), $variantKey);

        if (! $result->isSuccess()) {
            return $this->reporter->explain($result->outcome);
        }

        $preview = ['found' => $this->reporter->preview((array) $result->snapshot, $result->outcome, countsItems: $product->category?->department()->countsItems() === true)];

        if ($result->variantPicked) {
            $preview['variant_note'] = 'The page names no variant, so the one matching the pack size already on this product was picked. To track another, call add_shop again with its variant_key.';
            $preview['other_variants'] = array_map(
                static fn (VariantCandidate $variant): array => ['variant_key' => $variant->key, 'title' => $variant->title, 'price' => $variant->price],
                $result->otherVariants,
            );
        }

        if ($result->packSizeMismatch !== null) {
            $preview['pack_size_note'] = sprintf(
                'This page sells %s. The shops already on this product sell %s. That is a different pack, not a cheaper price — add it only if the user wants the smaller or larger size tracked alongside.',
                self::amount($result->packSizeMismatch->page),
                self::amount($result->packSizeMismatch->product),
            );
        }

        if ($result->doubtsSameProduct) {
            $preview['same_product_note'] = 'An AI check doubts that this page sells the same product in the same pack as the shops already on this product. Show the user both names and pack sizes, and add it only if they confirm it is the same.';
        }

        $elsewhere = TrackedElsewhere::note($result->trackedElsewhere);

        if ($elsewhere !== null) {
            $preview['already_tracked_note'] = $elsewhere;
        }

        return Response::structured($preview + [
            'draft' => $result->draft,
            'next' => 'Show this to the user. If they agree, call add_shop again with the draft and confirm: true.',
        ]);
    }

    private static function amount(?PackSize $size): string
    {
        if (! $size instanceof PackSize) {
            return 'an unknown amount';
        }

        return match ($size->unit) {
            'g' => rtrim(rtrim(number_format($size->quantity, 1, '.', ''), '0'), '.') . ' g',
            'ml' => rtrim(rtrim(number_format($size->quantity, 1, '.', ''), '0'), '.') . ' ml',
            default => rtrim(rtrim(number_format($size->quantity, 1, '.', ''), '0'), '.') . ' pieces',
        };
    }

    /**
     * Keep the URL without reading it.
     *
     * One call rather than two: the two-step confirm exists because a scrape
     * can read the wrong number, and there is no number here to read wrongly.
     */
    private function keepAsLink(Product $product, string $url): Response|ResponseFactory
    {
        try {
            app(ConfirmShop::class)->keepAsLink($product, $url);
        } catch (InvalidArgumentException) {
            return Response::error('That does not look like a URL. Paste the address of a product page.');
        } catch (DuplicateShop $e) {
            return Response::error($e->existingIsReference()
                ? 'That page is already kept as a link on this product.'
                : 'That shop is already tracked on this product, and its price is being read.');
        } catch (PlanLimitReached $e) {
            return Response::error($e->forAssistant);
        }

        $product->refresh()->load('shops');

        return Response::structured($this->presenter->detail($product));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'product_id' => $schema->string()->format('uuid')->description('The product to add this shop to.')->required(),
            'url' => $schema->string()->description('A product page at another shop. Required unless confirm is true.'),
            'draft' => $schema->string()->description('The draft id from the previous call, such as "draft-7k3m9q2x5w8r1t4z". Send it only alongside confirm: true; on its own it is refused.'),
            'confirm' => $schema->boolean()->description('Set true, with a draft, to actually add the shop.'),
            'variant_key' => $schema->string()->description('Which variant to track, when the previous call reported several.'),
            'keep_as_link' => $schema->boolean()->description('Set true with a url to keep a page DipCatch cannot read — one this tool has already refused, or one a shop blocks. It is saved as a link, never priced, and never counts towards cheapest or best value. No draft and no confirm: there is no price to check. DipCatch retries it weekly and starts tracking it by itself if the page ever becomes readable, so a blocked shop is worth keeping rather than discarding.'),
        ];
    }
}
