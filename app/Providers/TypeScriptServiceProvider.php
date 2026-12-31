<?php declare(strict_types=1);

namespace App\Providers;

use Override;
use Spatie\LaravelTypeScriptTransformer\TypeScriptTransformerApplicationServiceProvider;
use Spatie\TypeScriptTransformer\PhpNodes\PhpClassNode;
use Spatie\TypeScriptTransformer\Transformers\ClassTransformer;
use Spatie\TypeScriptTransformer\Transformers\EnumTransformer;
use Spatie\TypeScriptTransformer\TypeScriptTransformerConfigFactory;
use Spatie\TypeScriptTransformer\Writers\FlatModuleWriter;

/**
 * Writes every class and enum in `app/Http/Web/Data` to
 * `resources/js/types/generated.ts`: `php artisan typescript:transform`.
 * Development only, as the package that does it is not in production.
 */
final class TypeScriptServiceProvider extends TypeScriptTransformerApplicationServiceProvider
{
    #[Override]
    protected function configure(TypeScriptTransformerConfigFactory $config): void
    {
        $config
            ->transformer(EnumTransformer::class, new class extends ClassTransformer {
                #[Override]
                protected function shouldTransform(PhpClassNode $phpClassNode): bool
                {
                    return true;
                }
            })
            ->transformDirectories(app_path('Http/Web/Data'))
            ->outputDirectory(resource_path('js/types'))
            ->writer(new FlatModuleWriter('generated.ts'))
            ->withoutManifest();
    }
}
