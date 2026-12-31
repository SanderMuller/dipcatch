{{-- Light and dark only; light until someone chooses. `marketing.ts` marks the
     current one and stores the choice. The React app has its own,
     `components/shell/AppearanceToggle.tsx`. --}}
@props(['name' => 'appearance'])

<div role="radiogroup" aria-label="{{ __('Appearance') }}" {{ $attributes->class('inline-flex h-8 rounded-lg bg-zinc-800/5 p-1 dark:bg-white/10') }}>
    @foreach (['light' => ['icon' => 'heroicon-s-sun', 'label' => __('Light')], 'dark' => ['icon' => 'heroicon-s-moon', 'label' => __('Dark')]] as $value => $option)
        <label class="flex flex-1 cursor-pointer items-center justify-center rounded-md px-2.5 text-zinc-600 hover:text-zinc-800 has-checked:bg-white has-checked:text-zinc-800 has-checked:shadow-xs has-focus-visible:outline-2 has-focus-visible:outline-offset-1 has-focus-visible:outline-brand dark:text-white/70 dark:hover:text-white dark:has-checked:bg-white/20 dark:has-checked:text-white">
            <input type="radio" name="{{ $name }}" value="{{ $value }}" class="sr-only" aria-label="{{ $option['label'] }}" data-appearance autocomplete="off">
            <x-dynamic-component :component="$option['icon']" class="size-5 shrink-0" aria-hidden="true" />
        </label>
    @endforeach
</div>
