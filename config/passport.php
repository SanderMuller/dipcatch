<?php declare(strict_types=1);

use App\Http\Middleware\RequireConsentForMobileApp;

// Only what differs from Passport's own config, which it merges under this.
return [

    'middleware' => [RequireConsentForMobileApp::class],

];
