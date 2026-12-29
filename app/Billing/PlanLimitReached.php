<?php declare(strict_types=1);

namespace App\Billing;

use RuntimeException;

/**
 * Thrown when a creation would cross a plan limit. Carries the message the
 * user sees — a limit is a normal state, not a fault, so the wording names
 * the limit and the way past it.
 *
 * An assistant gets {@see self::$forAssistant} instead: OpenAI's rules for
 * its directory do not allow a tool to promote an upgrade.
 */
final class PlanLimitReached extends RuntimeException
{
    public function __construct(string $message, public readonly string $forAssistant)
    {
        parent::__construct($message);
    }

    public static function products(int $limit, Plan $plan = Plan::Free): self
    {
        if ($plan === Plan::Pro) {
            return new self(
                __('Pro tracks up to :limit products. Remove one before you add another.', ['limit' => $limit]),
                self::productsForAssistant($limit),
            );
        }

        $proLimit = Entitlements::of(Plan::Pro)->maxProducts();

        return new self(trans_choice(
            'Your plan tracks one product. Upgrade to Pro to track up to :pro, or remove it first.|Your plan tracks up to :limit products. Upgrade to Pro to track up to :pro, or remove one first.',
            $limit,
            ['limit' => $limit, 'pro' => $proLimit ?? __('any number')],
        ), self::productsForAssistant($limit));
    }

    public static function shops(int $limit): self
    {
        return new self(trans_choice(
            'Your plan compares one shop per product. Upgrade to Pro for unlimited shops, or remove it first.|Your plan compares up to :limit shops per product. Upgrade to Pro for unlimited shops, or remove one first.',
            $limit,
            ['limit' => $limit],
        ), sprintf('Nothing was saved. This product has reached the shop limit of the account\'s plan (%d). Removing a shop makes room.', $limit));
    }

    private static function productsForAssistant(int $limit): string
    {
        return sprintf('Nothing was saved. This account has reached the product limit of its plan (%d). Removing a product makes room.', $limit);
    }
}
