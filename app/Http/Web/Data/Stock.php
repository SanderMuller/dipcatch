<?php declare(strict_types=1);

namespace App\Http\Web\Data;

enum Stock: string
{
    case In = 'in';
    case Out = 'out';
    case Unknown = 'unknown';
}
