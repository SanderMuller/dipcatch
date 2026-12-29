<?php declare(strict_types=1);

use Symfony\Component\Finder\Finder;

/*
 * Pint does not format Blade, so this test enforces the rule in
 * .ai/rules/views.md. Blade also compiles `@php ($x = 1)`, hence the
 * optional whitespace in the pattern.
 */
test('blade templates use @php blocks instead of the inline directive', function (): void {
    $violations = [];

    foreach (new Finder()->files()->in(dirname(__DIR__, 3) . '/resources/views')->name('*.blade.php') as $file) {
        foreach (explode("\n", $file->getContents()) as $index => $line) {
            if (preg_match('/@php[ \t]*\(/', $line) === 1) {
                $violations[] = $file->getRelativePathname() . ':' . ($index + 1);
            }
        }
    }

    expect($violations)->toBe([], "Use a @php ... @endphp block instead of the inline @php(...) directive:\n" . implode("\n", $violations));
});
