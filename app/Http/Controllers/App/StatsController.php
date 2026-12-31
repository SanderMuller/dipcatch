<?php declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Charts\SavingsByMonthSeries;
use App\Http\Controllers\App\Concerns\ReadsOwnAccount;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\PriceDropNotification;
use App\Notifications\TargetPriceNotification;
use App\Notifications\UnitPriceTargetNotification;
use App\PriceAdapters\BundleOffer;
use App\Support\BundlePriceLabel;
use App\Support\MoneyFormatter;
use App\Support\Numeric;
use App\Support\UnitWord;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The numbers behind the alerts, off the dashboard.
 *
 * The dashboard answers "what is happening now". A twelve-month chart answers
 * a question nobody asks on arrival, so it lives here instead.
 */
final class StatsController extends Controller
{
    use ReadsOwnAccount;

    public function __invoke(Request $request): Response
    {
        $user = $this->user($request);

        return Inertia::render('stats', [
            'title' => __('Stats'),
            'savings' => static function () use ($user): ?array {
                $savings = new SavingsByMonthSeries($user);

                return $savings->hasData() ? $savings->chart() : null;
            },
            'recentAlerts' => fn (): array => $this->recentAlerts($user),
        ]);
    }

    /**
     * The last alerts this account was sent, whether or not they are still
     * unread. The bell clears itself on open, so without this a drop that
     * already happened is unreachable.
     *
     * @return list<array<string, mixed>>
     */
    private function recentAlerts(User $user): array
    {
        return array_values($user->notifications()
            // Price alerts only. A billing incident and a test notification
            // also land in this table, and neither carries a product: listed
            // here they would render as an empty row under "Recent alerts".
            ->whereIn('type', [
                PriceDropNotification::class,
                TargetPriceNotification::class,
                UnitPriceTargetNotification::class,
            ])
            ->latest()
            ->limit(10)
            ->get()
            ->map($this->alert(...))
            ->all());
    }

    /**
     * @return array{id: string, title: string, productId: ?string, percent: ?string, amount: ?string, bundle: ?string, sentAt: ?string}
     */
    private function alert(DatabaseNotification $notification): array
    {
        /** @var array<string, mixed> $data */
        $data = $notification->data;
        $text = static fn (string $key): ?string => is_string($data[$key] ?? null) ? $data[$key] : null;
        $currency = $text('currency') ?? 'EUR';
        $percent = Numeric::percent($data['drop_percent'] ?? null);
        $amount = $data['drop_absolute'] ?? null;

        // Read through the same gate the bell uses, so one stored row cannot
        // claim a bundle on this page and be refused on that one. `stored()`
        // drops an offer that is not cheaper per item than the single price
        // beside it. The short condition, not the full label: this row is one
        // inline clause.
        $offer = BundleOffer::stored($data['bundle_quantity'] ?? null, $data['bundle_total_price'] ?? null, $text('single_item_price'));

        return [
            'id' => $notification->id,
            'title' => Str::limit($text('title') ?? '—', 60),
            'productId' => $text('product_id'),
            // Both bases named. The percentage was measured per kilo, litre or
            // piece whenever the product has a comparison unit, and the money
            // is off the pack — and is absent when the two packs differed,
            // because then there is none.
            'percent' => $percent === null ? null : trim($percent . ' ' . (UnitWord::forCode($text('comparison_unit')) ?? '')),
            'amount' => is_numeric($amount) ? MoneyFormatter::format((string) $amount, $currency) : null,
            'bundle' => $offer === null ? null : BundlePriceLabel::condition($offer, $currency),
            'sentAt' => $notification->created_at?->diffForHumans(),
        ];
    }
}
