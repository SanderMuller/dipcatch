<?php declare(strict_types=1);

namespace App\Http\Web;

use App\Billing\PlanLimits;
use App\Enums\AiPromptPlace;
use App\Enums\TrackingIdea;
use App\Http\Extension\ExtensionScope;
use App\Http\Web\Data\AiPrompt;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\Services\ShopDiscovery\DiscoveryReach;
use App\Support\ConnectedAssistant;
use App\Support\LiveGrant;
use App\Support\MoneyFormatter;
use Closure;
use Inertia\DeferProp;
use Inertia\Inertia;
use Laravel\Passport\Token;

/**
 * The steps of the wizard to track a product. `resources/js/types/wizard.ts`
 * has the shapes.
 */
final readonly class WizardPresenter
{
    public function __construct(
        private AlertFormPresenter $alert,
        private PlanLimits $limits,
        private DiscoveryReach $reach,
    ) {}

    /**
     * Step 1 before there is a product.
     *
     * @return array{idea: array<string, mixed>|null, assistant: ?string, extensionUrl: ?string}
     */
    public function start(User $user, ?TrackingIdea $idea): array
    {
        return [
            'idea' => $idea === null ? null : [
                'label' => $idea->label(),
                'shops' => array_map(static fn (string $host): array => [
                    ...(array) ShopPresenter::name($host),
                    'href' => "https://www.{$host}",
                    'rel' => 'noopener noreferrer',
                ], $idea->group()->shops()),
            ],
            'assistant' => ConnectedAssistant::nameFor($user),
            'extensionUrl' => LiveGrant::withScope($user, ExtensionScope::NAME) instanceof Token ? null : route('extension.chrome'),
        ];
    }

    /**
     * A saved product, at one of the steps.
     *
     * @return array<string, mixed>
     */
    public function step(int $step, Product $product, User $user): array
    {
        return [
            'product' => [
                'id' => $product->id,
                'title' => $product->title,
                'imageUrl' => (string) $product->image_url,
                'currency' => $product->currency,
            ],
            ...match ($step) {
                1 => ['shopImages' => ProductFormPresenter::shopImages($product)],
                2 => $this->shops($product, $user),
                default => ['alert' => fn (): array => $this->alert->forWizard($product, $user)],
            },
        ];
    }

    /**
     * @return array{shops: Closure, aiPrompt: Closure, shopSuggestions?: DeferProp}
     */
    private function shops(Product $product, User $user): array
    {
        $prompt = fn (): ?AiPrompt => $this->reach->coversProduct($product) ? AiPromptPresenter::at(AiPromptPlace::WizardShops, $user) : null;
        $canAdd = $this->limits->canAddShop($product);

        return [
            'shops' => static fn (): array => [
                'list' => array_values($product->shops->sortBy('created_at')->map(static fn (Shop $shop): array => [
                    'id' => $shop->id,
                    'shop' => ShopPresenter::name($shop->host),
                    'price' => $shop->current_price === null ? null : MoneyFormatter::format((string) $shop->current_price, $product->currency),
                ])->all()),
                'canAdd' => $canAdd,
                'limit' => $user->entitlements()->maxShopsPerProduct(),
                'searchesWeb' => $user->wantsShopChecks(),
            ],
            'aiPrompt' => $prompt,
            ...($canAdd ? ['shopSuggestions' => Inertia::defer(static function () use ($product, $user, $prompt): array {
                // The suggestions come in a request of their own, and offer the
                // same AI feature. This page already does, so it takes it here too.
                $prompt();

                return ShopSuggestionsPresenter::of($product, $user);
            })] : []),
        ];
    }
}
