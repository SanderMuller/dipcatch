<?php declare(strict_types=1);

namespace App\Services\Google;

use RuntimeException;

/** A Google API did not do what was asked. The code is the HTTP status, 0 when unreachable. */
final class GoogleApiFailed extends RuntimeException {}
