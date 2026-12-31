<?php declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Actions\Tracking\ConfirmNewProduct;
use App\Actions\Tracking\PreviewNewProduct;
use App\Billing\PlanLimitReached;
use App\Enums\ProductCategory;
use App\Mcp\Concerns\InteractsWithOwner;
use App\Mcp\Support\ProbeReporter;
use App\Mcp\Support\ProductPresenter;
use App\Support\Drafts\DraftFailure;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Validation\Rule;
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

#[Name('create_product')]
#[Title('Create product')]
#[Description('Creates a tracked product from the link to a product page at a shop. It takes two calls: without `draft` it reads the page, returns the name, price and pack size it found, and creates nothing yet, so the user can check it; with the returned `draft` and confirm: true it creates the product with that shop.')]
#[IsReadOnly(false)]
#[IsDestructive(false)]
#[IsOpenWorld]
final class CreateProductTool extends Tool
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

        $validated = $request->validate([
            'url' => [Rule::requiredIf(! $confirming && ! $draftSent), 'nullable', 'string', 'max:2048'],
            'draft' => ['required_if:confirm,true', 'prohibited_unless:confirm,true', 'nullable', 'string'],
            // `strict`, because 1 and "1" pass a plain `boolean` and then fail
            // the `=== true` below — the preview branch, on a call that meant
            // to confirm.
            'confirm' => ['nullable', 'boolean:strict'],
            'title' => ['nullable', 'string', 'max:255'],
            // A key can be an offer URL, so longer than a name; the column is text.
            'variant_key' => ['nullable', 'string', 'max:2048'],
            'category' => ['nullable', 'string', Rule::enum(ProductCategory::class)],
        ], [
            'url.required' => 'Pass a url to preview a product page.',
            'confirm.boolean' => 'confirm takes a JSON boolean: true or false, not a number and not a string.',
            'draft.prohibited_unless' => 'A draft creates the product only with confirm: true. Send the draft again with confirm: true once the user has agreed to the preview, or drop the draft to preview a url instead.',
            'draft.required_if' => 'Pass the draft from the preview call alongside confirm: true.',
        ]);

        $user = $this->user($request);

        if ($confirming) {
            try {
                $product = app(ConfirmNewProduct::class)(
                    $user,
                    $this->str($validated, 'draft'),
                    $this->givenTitle($validated),
                    is_string($validated['category'] ?? null) ? ProductCategory::from($validated['category']) : null,
                );
            } catch (PlanLimitReached $e) {
                return Response::error($e->forAssistant);
            }

            if ($product instanceof DraftFailure) {
                return Response::error($product->message('create_product'));
            }

            return Response::structured($this->presenter->detail($product));
        }

        $variantKey = is_string($validated['variant_key'] ?? null) ? $validated['variant_key'] : null;

        $preview = app(PreviewNewProduct::class)($user, $this->str($validated, 'url'), $variantKey, $this->givenTitle($validated));

        if (! $preview->isSuccess()) {
            return $this->reporter->explain($preview->outcome);
        }

        return Response::structured([
            'found' => $this->reporter->preview((array) $preview->snapshot, $preview->outcome),
            'already_tracked_as' => $preview->alreadyTrackedAs,
            'draft' => $preview->draft,
            'next' => 'Show this to the user. If they agree, call create_product again with the draft and confirm: true.',
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'url' => $schema->string()->description('A product page at a shop. Required unless confirm is true.'),
            'draft' => $schema->string()->description('The draft id from the previous call, such as "draft-7k3m9q2x5w8r1t4z". Send it only alongside confirm: true; on its own it is refused.'),
            'confirm' => $schema->boolean()->description('Set true, with a draft, to actually create the product.'),
            'title' => $schema->string()->description('Overrides the title read from the page. DipCatch already strips the shop name, "kopen" and Shopify\'s "- Default Title"; pass this when what is left still is not the product\'s name — brand, product, flavour, pack size, nothing else.'),
            'variant_key' => $schema->string()->description('Which variant to track, when the previous call reported several.'),
            'category' => $schema->string()->description('A category key from list_categories, such as "food.coffee_tea". Stored as the user\'s own choice, so nothing sorts the product again.'),
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function givenTitle(array $validated): ?string
    {
        $given = $validated['title'] ?? null;

        return is_string($given) && trim($given) !== '' ? trim($given) : null;
    }
}
