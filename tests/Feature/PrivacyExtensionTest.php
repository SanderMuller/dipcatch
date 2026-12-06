<?php declare(strict_types=1);

it('tells readers what the browser extension sends, and how to stop it', function (): void {
    $this->get(route('privacy'))
        ->assertOk()
        ->assertSee('The browser extension')
        ->assertSee('it sends only the shop’s address', false)
        ->assertSee('We do not store those addresses.')
        ->assertSee('disconnect it on Connections');
});
