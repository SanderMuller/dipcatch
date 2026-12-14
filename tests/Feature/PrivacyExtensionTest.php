<?php declare(strict_types=1);

it('tells readers what the browser extension sends, and how to stop it', function (): void {
    $this->get(route('privacy'))
        ->assertOk()
        ->assertSee('The browser extension')
        ->assertSee('or on any page of a shop DipCatch supports, it sends only the shop’s address', false)
        ->assertSee('fetching it says nothing about the pages you visit')
        ->assertSee('We do not store those addresses.')
        ->assertSee('disconnect it on Connections');
});
