{{--
    Free and Pro side by side, row by row, with what Pro adds on each row.
    The rows come from App\Billing\PlanComparison, which the app's own plan
    pages read too. The page decides where each button goes: the pricing page
    sends a visitor to sign up.
--}}
@props([
    /** @var array{href: string, label: string}|null */
    'freeCta' => null,
    /** @var array{href: string, label: string, short: string, post?: bool}|null */
    'proCta' => null,
    /** @var array{href: string, label: string, post?: bool}|null */
    'yearlyCta' => null,
    'note' => null,
    'isPro' => false,
    /** Whether checkout starts a free trial for whoever reads this; a former subscriber gets none. */
    'offersTrial' => \App\Billing\ProPrice::trialDays() > 0,
    'stickyTop' => 'top-16',
])

@php
    $price = \App\Billing\ProPrice::label();
    $trialDays = \App\Billing\ProPrice::trialDays();
    $onSale = \App\Billing\BillingGate::isOpen();
    $symbol = \App\Support\MoneyFormatter::symbol(\App\Billing\ProPrice::currency());
    $tick = '<svg viewBox="0 0 16 16" class="size-5 fill-savings-strong" aria-hidden="true"><path fill-rule="evenodd" d="M12.416 3.376a.75.75 0 0 1 .208 1.04l-5 7.5a.75.75 0 0 1-1.154.114l-3-3a.75.75 0 0 1 1.06-1.06l2.353 2.353 4.493-6.74a.75.75 0 0 1 1.04-.207Z" clip-rule="evenodd" /></svg>';
    $dash = '<svg viewBox="0 0 16 16" class="size-5 fill-zinc-300 dark:fill-zinc-600" aria-hidden="true"><path d="M3.75 7.25a.75.75 0 0 0 0 1.5h8.5a.75.75 0 0 0 0-1.5h-8.5Z" /></svg>';
    $cell = fn (string|bool $value, bool $strong): string => match (true) {
        $value === true => $tick . '<span class="sr-only">' . e(__('Included')) . '</span>',
        $value === false => $dash . '<span class="sr-only">' . e(__('Not included')) . '</span>',
        default => '<span class="tabular-nums ' . ($strong ? 'font-semibold text-ink' : 'font-medium text-zinc-700 dark:text-zinc-300') . '">' . e($value) . '</span>',
    };
    $freeButton = 'inline-flex w-full items-center justify-center rounded-full bg-paper px-2 py-2 text-sm whitespace-nowrap sm:px-3 font-medium text-ink ring-1 ring-line hover:bg-canvas focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand';
    $proButton = 'inline-flex w-full items-center justify-center rounded-full bg-ink px-2 py-2 text-sm whitespace-nowrap sm:px-3 font-medium text-paper hover:bg-ink/85 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand';
@endphp
{{-- Sticky plan header, and each Pro cell says how much more you
     get, so the value of the upgrade reads row by row. --}}

<div {{ $attributes->class('mx-auto max-w-3xl') }}>
    <table class="w-full table-fixed border-separate border-spacing-0 text-left">
        <caption class="sr-only">{{ __('Free and Pro compared') }}</caption>
        <colgroup>
            <col class="w-[36%] sm:w-[40%]">
            <col class="w-[24%] sm:w-[25%]">
            <col class="w-[40%] sm:w-[35%]">
        </colgroup>
        <thead @class(['sticky z-10', $stickyTop])>
            <tr>
                <td class="border-b border-ink/10 bg-canvas/90 align-bottom backdrop-blur-sm dark:border-white/10">
                    @unless ($isPro)
                        <p class="pb-4 text-sm text-zinc-500 max-sm:hidden dark:text-zinc-400">{{ $note }}</p>
                    @endunless
                </td>
                <th scope="col" class="border-b border-ink/10 bg-canvas/90 px-3 py-4 align-top backdrop-blur-sm sm:px-6 dark:border-white/10">
                    <p class="text-base font-semibold">{{ __('Free') }}</p>
                    <p class="mt-1 text-2xl font-semibold tracking-tight tabular-nums">{{ $symbol }}0</p>
                    @if ($freeCta !== null)
                        <a href="{{ $freeCta['href'] }}" class="{{ $freeButton }} mt-3 max-sm:hidden">{{ $freeCta['label'] }}</a>
                    @endif
                </th>
                <th scope="col" class="rounded-t-2xl border-b border-ink/10 bg-soft-yellow/90 px-3 py-4 dark:bg-zinc-900/90 align-top backdrop-blur-sm sm:px-6 dark:border-white/10">
                    <p class="flex flex-wrap items-center gap-2 text-base font-semibold">
                        {{ __('Pro') }}
                        @if ($onSale && $offersTrial && ! $isPro)
                            <span class="rounded-full bg-savings/15 px-2 py-0.5 text-xs font-medium whitespace-nowrap text-savings-strong">{{ __(':days days free', ['days' => $trialDays]) }}</span>
                        @endif
                    </p>
                    <p class="mt-1 flex flex-wrap items-baseline gap-x-1"><span class="text-2xl font-semibold tracking-tight text-brand tabular-nums">{{ $price }}</span><span class="text-sm font-normal text-zinc-600 dark:text-zinc-400">/ {{ __('month') }}</span></p>
                    @if (\App\Billing\ProPrice::hasYearly())
                        <p class="text-sm font-normal text-zinc-600 dark:text-zinc-400">{{ __('or :price a year', ['price' => \App\Billing\ProPrice::yearlyLabel()]) }}</p>
                    @endif
                    @if ($onSale && $proCta !== null)
                        <x-plans.cta :cta="$proCta" @class([$proButton, 'mt-3', 'max-sm:hidden' => $isPro])>
                            <span class="sm:hidden">{{ $proCta['short'] }}</span><span class="max-sm:hidden">{{ $proCta['label'] }}</span>
                        </x-plans.cta>
                    @endif
                </th>
            </tr>
        </thead>
        @foreach (\App\Billing\PlanComparison::sections() as $section)
            <tbody>
                <tr>
                    <th scope="colgroup" class="pt-8 pb-3 text-sm font-medium whitespace-nowrap text-brand">{{ $section['title'] }}</th>
                    <td></td>
                    <td class="bg-soft-yellow/60 dark:bg-zinc-900"></td>
                </tr>
                @foreach ($section['rows'] as $row)
                    <tr>
                        <th scope="row" class="border-b border-ink/5 py-4 pr-4 text-base font-normal dark:border-white/10">
                            <span class="font-medium text-ink">{{ $row['label'] }}</span>
                            <span class="mt-0.5 block text-sm text-zinc-500 max-sm:hidden dark:text-zinc-400">{{ $row['hint'] }}</span>
                        </th>
                        <td class="border-b border-ink/5 px-3 py-4 text-base sm:px-6 sm:text-lg dark:border-white/10">{!! $cell($row['free'], false) !!}</td>
                        <td class="border-b border-ink/5 bg-soft-yellow/60 px-3 dark:bg-zinc-900 py-4 text-base sm:px-6 sm:text-lg dark:border-white/10">
                            <span class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                {!! $cell($row['pro'], true) !!}
                                @if ($row['gain'] !== null)
                                    <span class="rounded-full bg-savings/15 px-2 py-0.5 text-xs font-medium whitespace-nowrap text-savings-strong">{{ $row['gain'] }}</span>
                                @endif
                            </span>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        @endforeach
        <tfoot>
            <tr>
                <td class="pt-6 pr-4 align-top text-sm text-zinc-500 dark:text-zinc-400">{{ __('VAT included.') }}</td>
                <td class="px-3 pt-6 align-top sm:px-6">@if ($freeCta !== null)<a href="{{ $freeCta['href'] }}" class="{{ $freeButton }} max-sm:hidden">{{ $freeCta['label'] }}</a>@endif</td>
                <td class="rounded-b-2xl bg-soft-yellow/60 px-3 dark:bg-zinc-900 pt-6 pb-6 align-top sm:px-6">
                    {{-- On a phone the buttons sit full width under the table. --}}
                    @if ($onSale && $proCta !== null)
                        <x-plans.cta :cta="$proCta" class="{{ $proButton }} max-sm:hidden">{{ $proCta['label'] }}</x-plans.cta>
                        @if ($yearlyCta !== null)
                            <x-plans.cta :cta="$yearlyCta" class="mt-3 block w-full text-center text-sm max-sm:hidden font-medium text-ink underline decoration-line underline-offset-4 hover:text-brand">{{ $yearlyCta['label'] }}</x-plans.cta>
                        @endif
                    @else
                        <p class="rounded-full bg-ink/5 px-3 py-2 text-center text-sm font-medium text-zinc-500">{{ __('Coming soon') }}</p>
                    @endif
                </td>
            </tr>
        </tfoot>
    </table>

    <div class="mt-6 flex flex-col gap-3 sm:hidden">
        @if ($onSale && $proCta !== null)
            <x-plans.cta :cta="$proCta" class="flex w-full items-center justify-center rounded-full bg-ink px-4 py-2.5 text-base font-medium text-paper hover:bg-ink/85 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand">{{ $proCta['label'] }}</x-plans.cta>
            @if ($yearlyCta !== null)
                <x-plans.cta :cta="$yearlyCta" class="block w-full text-center text-base font-medium text-ink underline decoration-line underline-offset-4 hover:text-brand">{{ $yearlyCta['label'] }}</x-plans.cta>
            @endif
        @endif
        @if ($freeCta !== null)
            <a href="{{ $freeCta['href'] }}" class="flex w-full items-center justify-center rounded-full bg-paper px-4 py-2.5 text-base font-medium text-ink ring-1 ring-line hover:bg-canvas focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand">{{ $freeCta['label'] }}</a>
        @endif
    </div>
</div>

