<?php declare(strict_types=1);

/*
| The DipCatch app for Android.
*/

return [

    // The Play package name. Empty disables asset links.
    'package_name' => env('ANDROID_PACKAGE_NAME', ''),

    // SHA-256 fingerprints of the Play App Signing certificate and the upload
    // certificate, comma separated, in the AA:BB:... form Play Console shows.
    // Public values.
    'certificate_fingerprints' => array_values(array_filter(array_map(trim(...), explode(',', (string) env('ANDROID_CERT_FINGERPRINTS', ''))))),

    // Push alerts through Firebase Cloud Messaging. Base64 of a service account
    // JSON key. Secret: set it on the server only, never print it. Empty turns
    // push to phones off.
    'fcm' => [
        'service_account' => env('FIREBASE_SERVICE_ACCOUNT', ''),
    ],

];
