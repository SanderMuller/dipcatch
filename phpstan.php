<?php declare(strict_types=1);

use SanderMuller\PhpstanPreset\Preset;

return Preset::app()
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
    ->withScanFiles([
        'tests/Pest.php',
    ])
    ->withParameters([
        'checkConfigTypes' => false,
        'cognitive_complexity' => ['class' => 40],
        'noModelMake' => false,
        'reportMaybesInPropertyPhpDocTypes' => false,
        'reportUnmatchedIgnoredErrors' => false,
        'strictRules' => ['allRules' => false],
        'type_perfect' => [
            'narrow_param' => false,
            'narrow_return' => false,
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
    ->withIgnoredError(message: '#Access to an undefined property (.*|Illuminate\\\\Database\\\\Eloquent\\\\Collection\\<int, .*\\>)::#')
    ->withIgnoredError(message: '#Call to an undefined method (.*|Illuminate\\\\Database\\\\Eloquent\\\\Collection\\<int, .*\\>)::#')
    ->withIgnoredError(message: '#Parameter \\#1 \\$column of method Illuminate\\\\Database\\\\Eloquent\\\\Builder\\<.*\\>::[a-zA-Z]+\\(\\) expects#')
    ->withIgnoredError(identifier: 'method.childParameterType')
    ->withIgnoredError(identifier: 'method.childReturnType')
    ->withIgnoredError(identifier: 'offsetAccess.nonOffsetAccessible')
    ->withIgnoredError(identifier: 'missingType.iterableValue')
    ->withIgnoredError(identifier: 'missingType.generics', paths: ['tests'])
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
