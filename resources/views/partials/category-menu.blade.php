{{-- Every category as menu items, by department. The browser puts a product's id in place
     of PRODUCT_ID, so a choice files that product. --}}
@foreach ($categoryGroups as $departmentValue => $categories)
    <flux:menu.submenu :heading="\App\Enums\ProductDepartment::from($departmentValue)->label()">
        @foreach ($categories as $leaf)
            <flux:menu.item wire:click="choose('PRODUCT_ID', '{{ $leaf->value }}')">{{ $leaf->label() }}</flux:menu.item>
        @endforeach
    </flux:menu.submenu>
@endforeach
