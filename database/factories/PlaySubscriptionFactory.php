<?php declare(strict_types=1);

namespace Database\Factories;

use App\Billing\GooglePlay\PlayRefusal;
use App\Models\PlaySubscription;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<PlaySubscription>
 */
class PlaySubscriptionFactory extends Factory
{
    protected $model = PlaySubscription::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'product_id' => 'pro',
            'base_plan_id' => 'monthly',
            'purchase_token' => 'token-' . Str::random(40),
            'linked_purchase_token' => null,
            'state' => PlaySubscription::STATE_ACTIVE,
            'expires_at' => now()->addMonth(),
            'auto_renewing' => true,
            'latest_order_id' => 'GPA.' . fake()->numerify('####-####-####-#####'),
            'acknowledged_at' => now(),
            'refused_reason' => null,
            'synced_at' => now(),
        ];
    }

    public function active(): self
    {
        return $this->state(['state' => PlaySubscription::STATE_ACTIVE]);
    }

    /** Paid until its end, and not renewed. */
    public function canceled(): self
    {
        return $this->state(['state' => PlaySubscription::STATE_CANCELED, 'auto_renewing' => false]);
    }

    public function inGracePeriod(): self
    {
        return $this->state(['state' => PlaySubscription::STATE_IN_GRACE_PERIOD, 'expires_at' => now()->addDays(3)]);
    }

    public function onHold(): self
    {
        return $this->state(['state' => PlaySubscription::STATE_ON_HOLD, 'expires_at' => now()->subDay()]);
    }

    public function expired(): self
    {
        return $this->state(['state' => PlaySubscription::STATE_EXPIRED, 'expires_at' => now()->subDay(), 'auto_renewing' => false]);
    }

    public function pending(): self
    {
        return $this->state(['state' => PlaySubscription::STATE_PENDING, 'expires_at' => null, 'latest_order_id' => null, 'acknowledged_at' => null]);
    }

    public function refused(PlayRefusal $reason = PlayRefusal::StripeActive): self
    {
        return $this->state(['refused_reason' => $reason, 'acknowledged_at' => null]);
    }

    public function unacknowledged(): self
    {
        return $this->state(['acknowledged_at' => null]);
    }
}
