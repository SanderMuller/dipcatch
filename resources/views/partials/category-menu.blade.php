{{-- Every category as a menu, by department: a choice files the product under it. --}}
<flux:menu>
    @foreach ($categoryGroups as $departmentValue => $categories)
        <flux:menu.submenu :heading="\App\Enums\ProductDepartment::from($departmentValue)->label()">
            @foreach ($categories as $leaf)
                <flux:menu.item wire:click="choose('{{ $productId }}', '{{ $leaf->value }}')">{{ $leaf->label() }}</flux:menu.item>
            @endforeach
        </flux:menu.submenu>
    @endforeach
</flux:menu>
