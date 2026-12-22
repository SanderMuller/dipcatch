<?php declare(strict_types=1);

use SanderMuller\PhpstanPreset\Preset;

return Preset::app()
    ->withBootstrapFiles(['phpstan-bootstrap.php'])
    ->withPaths([
        '.config',
        'app',
        'bootstrap',
        'config',
        'database/factories',
        'database/migrations',
        'database/seeders',
        'routes',
        'tests/Feature',
        'tests/Unit',
    ])
    ->withParameters([
        'scanFiles' => ['tests/Pest.php'],
    ])
    ->withParameters([
        'checkConfigTypes' => false,
        'cognitive_complexity' => ['class' => 40],
        'noModelMake' => false,
        'projectType' => 'closed',
        'reportMaybesInPropertyPhpDocTypes' => false,
        'reportUnmatchedIgnoredErrors' => false,
        'strictRules' => ['allRules' => false],
        'type_perfect' => [
            'narrow_param' => false,
            'narrow_return' => false,
            'no_param_type_removal' => true,
            'no_isset_on_object' => true,
            'no_empty_on_object' => true,
        ],
    ])
    // The preset turns this on. 16 @var tags in app/ and tests/ claim a type the value does not
    // have; fix them, then drop this line.
    ->withParameters([
        'reportAnyTypeWideningInVarTag' => false,
    ])
    ->withIgnoredError(identifier: 'greaterOrEqual.alwaysTrue', paths: ['config/database.php'])
    ->withIgnoredError(identifier: 'method.nonObject', paths: ['tests'])
    ->withIgnoredError(identifier: 'property.nonObject', paths: ['tests'])
    ->withIgnoredError(identifier: 'typeCoverage.paramTypeCoverage', paths: ['tests'])
    ->withIgnoredError(identifier: 'disallowed.function', paths: ['tests/Feature/Auth/EmailVerificationTest.php'])
    ->withIgnoredError(message: '#Call to an undefined method [a-zA-Z0-9\\\\_\\<\\>]+::[a-zA-Z]+\\(\\)#')
    ->withIgnoredError(message: '#Call to an undefined static method [a-zA-Z0-9\\\\_]+::[a-zA-Z]+\\(\\)#')
    ->withIgnoredError(message: '#Call to method [a-zA-Z0-9\\\\_]+\\(\\) on an unknown class (static|self)#')
    ->withIgnoredError(message: '#Call to private method trashed\\(\\) of parent class Database\\\\Factories\\\\[a-zA-Z0-9\\\\_]+#')
    ->withIgnoredError(message: '#Call to an undefined method .*Illuminate\\\\Database\\\\Eloquent\\\\Relations\\\\.*::withTrashed\\(\\)#')
    ->withIgnoredError(message: '#Access to an undefined property (Illuminate\\\\Database\\\\Eloquent\\\\Model|App\\\\Models\\\\[a-zA-Z\\\\]+)::\\$[a-zA-Z0-9_]+#')
    ->withIgnoredError(message: '#Access to an undefined property (.*|Illuminate\\\\Database\\\\Eloquent\\\\Collection\\<int, .*\\>)::#')
    ->withIgnoredError(message: '#Call to an undefined method (.*|Illuminate\\\\Database\\\\Eloquent\\\\Collection\\<int, .*\\>)::#')
    ->withIgnoredError(message: '#Method [a-zA-Z0-9\\\\_]+::make\\(\\) should return [a-zA-Z0-9\\\\_]+ but returns Illuminate\\\\(Database\\\\Eloquent|Support)\\\\Collection<[^>]+\\>+#')
    ->withIgnoredError(message: '#Offset \\d does not exist on Illuminate\\\\Database\\\\Eloquent\\\\Model+#')
    ->withIgnoredError(message: '#Offset \\d does not exist on App\\\\Models\\\\+#')
    ->withIgnoredError(message: '#Property App\\\\Models\\\\[a-zA-Z\\\\]+::\\$[a-zA-Z0-9_]+ \\(Carbon\\\\(CarbonInterval|CarbonInterface)(\\|null)?\\) does not accept (float|int)+#')
    ->withIgnoredError(message: '#Call to an undefined method Carbon\\\\CarbonInterval::toIso8601\\(\\)#')
    ->withIgnoredError(message: '#Call to an undefined method Staudenmeir\\\\LaravelAdjacencyList\\\\Eloquent\\\\Relations\\\\Descendants<[^>]+\\>::withTrashed\\(\\)#')
    ->withIgnoredError(message: '#Method App\\\\Livewire\\\\[a-zA-Z\\\\]+::[a-zA-Z0-9\\\\_]+\\(\\) never returns Livewire\\\\Features\\\\SupportRedirects\\\\Redirector so it can be removed from the return type+#')
    ->withIgnoredError(message: '#Property App\\\\Models\\\\Subtitle::\\$type \\(App\\\\Enums\\\\SubtitleType\\|null\\) does not accept string+#')
    ->withIgnoredError(message: '#Property App\\\\Models\\\\Subtitle::\\$source \\(App\\\\Enums\\\\SubtitleSource\\|null\\) does not accept string+#')
    ->withIgnoredError(message: '#Property App\\\\Models\\\\[a-zA-Z\\\\]*Video::\\$status \\(App\\\\Enums\\\\Video\\\\VideoStatus\\) does not accept int+#')
    ->withIgnoredError(message: '#Property App\\\\Models\\\\[a-zA-Z\\\\]*Video::\\$end_video_metadata \\(stdClass\\|null\\) does not accept array+#')
    ->withIgnoredError(message: '#Property App\\\\Models\\\\[a-zA-Z\\\\]*Video::\\$type \\(App\\\\Enums\\\\Video\\\\VideoType\\|null\\) does not accept int+#')
    ->withIgnoredError(message: '#Property App\\\\Models\\\\Interaction::\\$attributes \\(object\\|null\\) does not accept#')
    ->withIgnoredError(message: '#Property App\\\\Models\\\\[a-zA-Z\\\\]*Video::\\$end_video_action \\(App\\\\Enums\\\\Video\\\\EndVideoAction\\|null\\) does not accept int+#')
    ->withIgnoredError(message: '#Property App\\\\Models\\\\[a-zA-Z\\\\]+::\\$action \\((App\\\\DataObjects\\\\Video\\\\Action\\\\[a-zA-Z\\\\]+)(\\|null)?\\) does not accept (array|App\\\\DataObjects\\\\Video\\\\Action\\\\[a-zA-Z\\\\]+)+#')
    ->withIgnoredError(message: '#Method App\\\\Models(\\\\[a-zA-Z]+)+::[a-zA-Z]+\\(\\) return type with generic class Illuminate\\\\Database\\\\Eloquent\\\\Relations\\\\.* is not subtype of native type Illuminate\\\\Database\\\\Eloquent\\\\Relations\\\\#')
    ->withIgnoredError(message: '#Parameter (\\#\\d )?\\$locale of function \\_\\_ expects string(\\|null)?, App\\\\Enums\\\\Locale#')
    ->withIgnoredError(message: '#Parameter (\\#\\d )?\\$replace of function \\_\\_ expects array\\<string, bool\\|float\\|int\\|string\\>, array\\<string, Illuminate\\\\Contracts\\\\Support\\\\Htmlable(\\|string)?(\\|null)?\\> given#')
    ->withIgnoredError(message: '#Parameter \\#2 \\$callback of method Illuminate\\\\Database\\\\Eloquent\\\\Relations\\\\HasMany<App\\\\Models\\\\[a-zA-Z\\\\]+>::when\\(\\) expects#')
    ->withIgnoredError(message: '#Parameter \\#2 \\$callback of method Illuminate\\\\(Database\\\\Eloquent|Support)\\\\Collection<[^>]+\\>::when\\(\\) expects#')
    ->withIgnoredError(message: '#Parameter \\#2 \\$callback of method Illuminate\\\\Database\\\\Eloquent\\\\Builder#')
    ->withIgnoredError(message: '#Parameter \\#1 \\$rules of method Laravel\\\\Nova\\\\Fields\\\\Field\\:\\:rules\\(\\) expects#')
    ->withIgnoredError(message: '#Parameter \\#1 \\$[a-zA-Z]+ of method Database\\\\Factories\\\\.*::[a-zA-Z]+\\(\\) expects App\\\\Models\\\\#')
    ->withIgnoredError(message: '#Parameter \\#1 \\$callback of method Illuminate\\\\Support\\\\Collection\\<.*\\>::transform\\(\\) expects callable\\(.*\\): .*, Closure\\(.*\\): .* given.#')
    ->withIgnoredError(message: '#Parameter \\#1 \\$column of method Illuminate\\\\Database\\\\Eloquent\\\\Builder\\<.*\\>::[a-zA-Z]+\\(\\) expects#')
    ->withIgnoredError(message: '#Parameter \\$callback of method Illuminate\\\\Database\\\\Eloquent\\\\Builder#')
    ->withIgnoredError(message: '#Unable to resolve the template type (TKey|TValue) in call to function collect#')
    ->withIgnoredError(message: '#Unsafe usage of new static\\(\\) in#')
    ->withIgnoredError(message: '#Provide more specific return type \\"Illuminate\\\\View\\\\View\\" over abstract one#')
    ->withIgnoredError(identifier: 'method.childParameterType')
    ->withIgnoredError(identifier: 'method.childReturnType')
    ->withIgnoredError(identifier: 'offsetAccess.nonOffsetAccessible')
    ->withIgnoredError(identifier: 'missingType.iterableValue')
    ->withIgnoredError(identifier: 'missingType.generics', paths: ['tests'])
    ->withIgnoredError(identifier: 'property.private', paths: ['tests'])
    ->withIgnoredError(identifier: 'method.protected', paths: ['tests'])
    ->withIgnoredError(identifier: 'complexity.classLike', paths: ['tests'])
    ->withIgnoredError(identifier: 'complexity.classLike', paths: ['app/Policies'])
    ->withIgnoredError(identifier: 'complexity.classLike', paths: ['app/Models'])
    // Vendor-published migrations (spatie/laravel-health, webpush, passport).
    // They read their table and connection names from config, which PHPStan
    // resolves as mixed. The path stays analysed so SlowMigrationDdlRule
    // still reads their DDL; rewriting
    // a published migration would change which connection it targets.
    ->withIgnoredError(identifier: 'argument.type', paths: ['database/migrations/2026_04_26_171404_create_health_tables.php', 'database/migrations/2026_04_27_083838_create_push_subscriptions_table.php'])
    ->withIgnoredError(identifier: 'return.type', paths: ['database/migrations/2026_09_06_2229*_create_oauth_*_table.php'])
    // BladeRenderer is marked @internal by sandermuller/project-boost-laravel,
    // but registering it is the documented way to render the `.blade.php`
    // vendor skills (laravel/mcp, passport, socialite). Without it they are
    // skipped silently.
    ->withIgnoredError(identifier: 'new.internalClass', paths: ['.config/boost.php'])
    ->build();
