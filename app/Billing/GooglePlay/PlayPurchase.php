<?php declare(strict_types=1);

namespace App\Billing\GooglePlay;

use Carbon\CarbonImmutable;

/**
 * What Google says about a subscription purchase now: the fields this app uses
 * of a SubscriptionPurchaseV2.
 */
final readonly class PlayPurchase
{
    public function __construct(
        public string $state,
        public ?string $productId = null,
        public ?string $basePlanId = null,
        public ?CarbonImmutable $expiresAt = null,
        public bool $autoRenewing = false,
        public ?string $latestOrderId = null,
        public ?string $linkedPurchaseToken = null,
        public bool $acknowledged = false,
        public ?string $accountId = null,
        public ?string $expiredPurchaseToken = null,
        public ?string $expiredAccountId = null,
    ) {}

    /**
     * @param  array<array-key, mixed>  $answer
     */
    public static function fromGoogle(array $answer): self
    {
        $text = static function (string $key) use ($answer): ?string {
            $value = data_get($answer, $key);

            return is_string($value) && $value !== '' ? $value : null;
        };
        $expiry = $text('lineItems.0.expiryTime');

        return new self(
            state: $text('subscriptionState') ?? 'SUBSCRIPTION_STATE_UNSPECIFIED',
            productId: $text('lineItems.0.productId'),
            basePlanId: $text('lineItems.0.offerDetails.basePlanId'),
            expiresAt: $expiry === null ? null : CarbonImmutable::parse($expiry)->utc(),
            autoRenewing: data_get($answer, 'lineItems.0.autoRenewingPlan.autoRenewEnabled') === true,
            latestOrderId: $text('lineItems.0.latestSuccessfulOrderId'),
            linkedPurchaseToken: $text('linkedPurchaseToken'),
            acknowledged: $text('acknowledgementState') === 'ACKNOWLEDGEMENT_STATE_ACKNOWLEDGED',
            accountId: $text('externalAccountIdentifiers.obfuscatedExternalAccountId'),
            expiredPurchaseToken: $text('outOfAppPurchaseContext.expiredPurchaseToken'),
            expiredAccountId: $text('outOfAppPurchaseContext.expiredExternalAccountIdentifiers.obfuscatedExternalAccountId'),
        );
    }

    /**
     * What a stored purchase repeats of it, but for the product and the acknowledgement.
     *
     * @return array{base_plan_id: ?string, linked_purchase_token: ?string, state: string, expires_at: ?CarbonImmutable, auto_renewing: bool, latest_order_id: ?string}
     */
    public function columns(): array
    {
        return [
            'base_plan_id' => $this->basePlanId,
            'linked_purchase_token' => $this->linkedPurchaseToken,
            'state' => $this->state,
            'expires_at' => $this->expiresAt,
            'auto_renewing' => $this->autoRenewing,
            'latest_order_id' => $this->latestOrderId,
        ];
    }
}
