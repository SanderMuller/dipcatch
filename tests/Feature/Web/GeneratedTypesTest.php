<?php declare(strict_types=1);

use Spatie\TypeScriptTransformer\TypeScriptTransformer;
use Spatie\TypeScriptTransformer\TypeScriptTransformerConfig;

test('the types React uses are the ones the data classes give: run `php artisan typescript:transform` when this fails', function (): void {
    $transformer = TypeScriptTransformer::create(resolve(TypeScriptTransformerConfig::class));
    [$types] = $transformer->resolveState();
    $files = $transformer->resolveFilesAction->execute($types);

    expect($files)->toHaveCount(1)
        ->and($files[0]->contents)->toBe(file_get_contents(resource_path('js/types/generated.ts')));
});

test('the generator understood every type', function (): void {
    expect(file_get_contents(resource_path('js/types/generated.ts')))->not->toMatch('/\b(unknown|any|undefined)\b(?!\')/');
});
