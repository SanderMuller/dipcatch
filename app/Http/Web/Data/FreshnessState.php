<?php declare(strict_types=1);

namespace App\Http\Web\Data;

enum FreshnessState: string
{
    case Never = 'never';
    case Failing = 'failing';
    case Fresh = 'fresh';
}
