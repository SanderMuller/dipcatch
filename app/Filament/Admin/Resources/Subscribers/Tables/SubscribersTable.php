<?php declare(strict_types=1);

namespace App\Filament\Admin\Resources\Subscribers\Tables;

use App\Billing\Plan;
use App\Billing\PlanSource;
use App\Billing\ProPrice;
use App\Billing\ProUsers;
use App\Models\PlaySubscription;
use App\Models\User;
use App\Support\MoneyFormatter;
use App\Support\StripeDashboard;
use Carbon\CarbonInterface;
use Filament\Actions\Action;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder as EloquentQueryBuilder;

final class SubscribersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            // One query for the page: the subscription rows and the money
            // sum come along, so no column reaches back to the database or
            // to Stripe while rendering.
            ->modifyQueryUsing(fn (EloquentQueryBuilder $query): EloquentQueryBuilder => $query
                ->with(['subscriptions', 'playSubscriptions'])
                ->withSum([
                    // One currency only, matching the widget: cents of two
                    // currencies do not add up to a number that means anything.
                    'stripePayments as revenue_sum' => fn (EloquentQueryBuilder $q): EloquentQueryBuilder => $q->where('currency', ProPrice::currency()),
                ], 'amount')
                ->withCount(['stripeDisputes as open_disputes_count' => fn (EloquentQueryBuilder $q): EloquentQueryBuilder => $q->whereNull('closed_at')]))
            ->columns([
                TextColumn::make('email')
                    ->searchable()
                    ->sortable()
                    ->description(fn (User $record): string => $record->name),

                TextColumn::make('status')
                    ->label('Plan')
                    ->badge()
                    ->state(fn (User $record): string => self::status($record))
                    ->color(fn (string $state): string => match ($state) {
                        'Pro' => 'success',
                        'Trial', 'Comped' => 'info',
                        'Cancelling' => 'warning',
                        'Past due' => 'danger',
                        'Blocked' => 'danger',
                        default => 'gray',
                    }),

                TextColumn::make('period_ends_at')
                    ->label('Renews or ends')
                    ->state(fn (User $record): ?string => self::periodEnd($record))
                    ->placeholder('—'),

                TextColumn::make('revenue_sum')
                    ->label('Net revenue')
                    ->state(fn (User $record): string => MoneyFormatter::formatMinor(self::amount($record, 'revenue_sum'), ProPrice::currency()))
                    ->sortable()
                    ->alignEnd(),

                IconColumn::make('open_disputes_count')
                    ->label('Dispute')
                    ->boolean()
                    ->state(fn (User $record): bool => self::amount($record, 'open_disputes_count') > 0)
                    ->trueIcon('heroicon-o-exclamation-triangle')
                    ->falseIcon('heroicon-o-minus-small')
                    ->trueColor('danger')
                    ->falseColor('gray'),

                TextColumn::make('created_at')
                    ->label('Joined')
                    ->date()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                TernaryFilter::make('pro')
                    ->label('Pro accounts')
                    ->queries(
                        true: fn (EloquentQueryBuilder $query): EloquentQueryBuilder => $query->whereIn('users.id', ProUsers::ids()),
                        false: fn (EloquentQueryBuilder $query): EloquentQueryBuilder => $query->whereNotIn('users.id', ProUsers::ids()),
                        blank: fn (EloquentQueryBuilder $query): EloquentQueryBuilder => $query,
                    ),

                Filter::make('has_billing')
                    ->label('Has a Stripe customer')
                    ->query(fn (EloquentQueryBuilder $query): EloquentQueryBuilder => $query->whereNotNull('stripe_id')),

                Filter::make('open_dispute')
                    ->label('Open chargeback')
                    ->query(fn (EloquentQueryBuilder $query): EloquentQueryBuilder => $query->whereHas('stripeDisputes', fn (EloquentQueryBuilder $q): EloquentQueryBuilder => $q->whereNull('closed_at'))),
            ])
            ->recordActions([
                Action::make('stripe')
                    ->label('Stripe')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(fn (User $record): ?string => StripeDashboard::customerUrl($record->stripe_id))
                    ->openUrlInNewTab()
                    ->visible(fn (User $record): bool => $record->stripe_id !== null),
            ])
            ->defaultSort('created_at', 'desc');
    }

    /**
     * Aggregate columns arrive as untyped attributes from `withSum` and
     * `withCount`, so they are read, not cast.
     */
    private static function amount(User $record, string $attribute): int
    {
        $value = $record->getAttribute($attribute);

        return is_numeric($value) ? (int) $value : 0;
    }

    /**
     * The label for `User::planSource()`. Public so a test can assert it
     * against `plan()` and `ProUsers`, rather than only through a rendered
     * table.
     */
    public static function status(User $record): string
    {
        return match ($record->planSource()) {
            PlanSource::Blocked => 'Blocked',
            PlanSource::Comp => 'Comped',
            PlanSource::AccountTrial => 'Trial',
            PlanSource::None => 'Free',
            PlanSource::Subscription => self::subscriptionStatus($record),
            PlanSource::PlaySubscription => self::playStatus($record->currentPlaySubscription()),
        };
    }

    /**
     * Only reached when a subscription grants Pro, so the row read here is
     * that one — see `User::payingSubscription()`.
     */
    private static function subscriptionStatus(User $record): string
    {
        $subscription = $record->payingSubscription();

        return match (true) {
            $subscription?->onTrial() === true => 'Trial',
            $subscription?->onGracePeriod() === true => 'Cancelling',
            $subscription?->pastDue() === true => 'Past due',
            default => 'Pro',
        };
    }

    /** The words of a Stripe row, so the badge colours and the filters hold. */
    private static function playStatus(?PlaySubscription $subscription): string
    {
        return match (true) {
            $subscription?->state === PlaySubscription::STATE_IN_GRACE_PERIOD => 'Past due',
            $subscription?->auto_renewing === false => 'Cancelling',
            default => 'Pro',
        };
    }

    /**
     * The end date of the account trial, comp or Google Play purchase that grants Pro; otherwise
     * the paying row's end or trial date, if it has one. Public for the same
     * reason as `status()`.
     */
    public static function periodEnd(User $record): ?string
    {
        $date = match ($record->planSource()) {
            PlanSource::AccountTrial => $record->trial_ends_at,
            PlanSource::PlaySubscription => $record->currentPlaySubscription()?->expires_at,
            // A comp with no end date has none to show.
            PlanSource::Comp => $record->comped_until?->lessThan(Plan::COMPED_FOREVER) === true ? $record->comped_until : null,
            default => self::rowEnd($record),
        };

        return $date?->isoFormat('D MMM YYYY');
    }

    private static function rowEnd(User $record): ?CarbonInterface
    {
        $subscription = $record->payingSubscription();

        return $subscription->ends_at ?? $subscription?->trial_ends_at;
    }
}
