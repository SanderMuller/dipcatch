<?php declare(strict_types=1);

namespace App\Enums;

use App\Support\Drafts\DraftFailure;

/**
 * Every refusal the browser extension's and the app's API can give, with the
 * text a person reads and what may be offered next.
 *
 * The codes are part of the API contract with shipped extensions and apps: add new
 * cases, never rename one.
 */
enum ExtensionErrorCode: string
{
    case Unauthenticated = 'unauthenticated';
    case VerifyEmail = 'verify_email';
    case MissingScope = 'missing_scope';
    case RateLimited = 'rate_limited';
    case InvalidInput = 'invalid_input';
    case NotFound = 'not_found';
    case InvalidUrl = 'invalid_url';
    case PageUnreadable = 'page_unreadable';
    case ShopRefusesReading = 'shop_refuses_reading';
    case ShopNotServable = 'shop_not_servable';
    case NotAShop = 'not_a_shop';
    case CurrencyMismatch = 'currency_mismatch';
    case NotListed = 'not_listed';
    case ChooseVariant = 'choose_variant';
    case Duplicate = 'duplicate';
    case PlanLimit = 'plan_limit';
    case DraftExpired = 'draft_expired';
    case DraftSpent = 'draft_spent';
    case DraftInvalid = 'draft_invalid';
    // The four below are given to the app only.
    case AppOutdated = 'app_outdated';
    case NotForSale = 'not_for_sale';
    case PurchaseRefused = 'purchase_refused';
    case TryAgainLater = 'try_again_later';

    public const string ACTION_SIGN_IN = 'sign_in';

    public const string ACTION_VERIFY_EMAIL = 'verify_email';

    public const string ACTION_TRY_AGAIN = 'try_again';

    public const string ACTION_KEEP_AS_LINK = 'keep_as_link';

    public const string ACTION_CHOOSE_VARIANT = 'choose_variant';

    public const string ACTION_UPGRADE = 'upgrade';

    public const string ACTION_OPEN_IN_DIPCATCH = 'open_in_dipcatch';

    public const string ACTION_PREVIEW_AGAIN = 'preview_again';

    public static function fromDraftFailure(DraftFailure $failure): self
    {
        return match ($failure) {
            DraftFailure::Expired => self::DraftExpired,
            DraftFailure::Spent => self::DraftSpent,
            DraftFailure::Malformed, DraftFailure::WrongOwner, DraftFailure::WrongProduct => self::DraftInvalid,
        };
    }

    public static function fromProbeFailure(?ProbeFailure $failure): self
    {
        return match ($failure) {
            ProbeFailure::InvalidUrl => self::InvalidUrl,
            ProbeFailure::ProbeRateLimited, ProbeFailure::LocalThrottle, ProbeFailure::HostRateLimited => self::RateLimited,
            ProbeFailure::RobotsDisallowed, ProbeFailure::Blocked => self::ShopRefusesReading,
            ProbeFailure::ShopNotServable => self::ShopNotServable,
            ProbeFailure::NotAShop => self::NotAShop,
            ProbeFailure::CurrencyMismatch => self::CurrencyMismatch,
            ProbeFailure::NotInDataset, ProbeFailure::NotListedOnline => self::NotListed,
            ProbeFailure::ExtractionFailed, ProbeFailure::TemporaryFailure, ProbeFailure::HttpError, null => self::PageUnreadable,
        };
    }

    public function status(): int
    {
        return match ($this) {
            self::Unauthenticated => 401,
            self::VerifyEmail, self::MissingScope => 403,
            self::NotFound => 404,
            self::Duplicate => 409,
            self::AppOutdated => 426,
            self::RateLimited => 429,
            self::TryAgainLater => 503,
            default => 422,
        };
    }

    public function message(): string
    {
        return match ($this) {
            self::Unauthenticated => __('Sign in to DipCatch to track this page.'),
            self::VerifyEmail => __('Verify your e-mail address in DipCatch first.'),
            self::MissingScope => __('This sign-in cannot be used by the extension. Sign out and sign in again.'),
            self::RateLimited => __('Wait a minute and try again.'),
            self::InvalidInput => __('Something in this request was not valid.'),
            self::NotFound => __('That product is not in your DipCatch.'),
            self::InvalidUrl => __('This page has no address DipCatch can track.'),
            self::PageUnreadable => __('DipCatch could not read a price on this page.'),
            self::ShopRefusesReading => __('This shop does not let DipCatch read its pages.'),
            self::ShopNotServable => __('This shop builds its prices in the browser, so DipCatch cannot read them.'),
            self::NotAShop => __('This is a comparison site, not a shop. Open the shop that sells it.'),
            self::CurrencyMismatch => __('This page uses a different currency from that product.'),
            self::NotListed => __('DipCatch cannot find this product at this shop yet.'),
            self::ChooseVariant => __('This page sells more than one version. Pick one.'),
            self::Duplicate => __('This page is already on that product.'),
            self::PlanLimit => __('You have reached the limit of your plan.'),
            self::AppOutdated => __('Update the DipCatch app to continue.'),
            self::NotForSale => __('You cannot get Pro in the app right now.'),
            self::PurchaseRefused => __('This purchase cannot be used for this account.'),
            self::TryAgainLater => __('That did not work right now. Try again in a moment.'),
            self::DraftExpired, self::DraftSpent, self::DraftInvalid => __('This preview is too old. DipCatch reads the page again.'),
        };
    }

    /**
     * What the extension or the app may offer, in order.
     *
     * @return list<string>
     */
    public function actions(?ProbeFailure $failure = null): array
    {
        $keepAsLink = $failure?->isWorthKeepingAsLink() === true ? [self::ACTION_KEEP_AS_LINK] : [];

        return match ($this) {
            self::Unauthenticated, self::MissingScope => [self::ACTION_SIGN_IN],
            self::VerifyEmail => [self::ACTION_VERIFY_EMAIL],
            self::RateLimited, self::TryAgainLater => [self::ACTION_TRY_AGAIN],
            self::PageUnreadable, self::ShopRefusesReading, self::ShopNotServable => [...$keepAsLink, self::ACTION_TRY_AGAIN],
            self::ChooseVariant => [self::ACTION_CHOOSE_VARIANT],
            self::Duplicate => [self::ACTION_OPEN_IN_DIPCATCH],
            self::PlanLimit => [self::ACTION_UPGRADE],
            self::DraftExpired, self::DraftSpent, self::DraftInvalid => [self::ACTION_PREVIEW_AGAIN],
            default => [],
        };
    }
}
