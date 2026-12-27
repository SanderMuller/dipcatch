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

    // Pro through Google Play. `enabled` opens the sale in the app to everyone;
    // purchases that exist are confirmed and synced without it.
    'play_billing' => [
        'enabled' => filter_var(env('PLAY_BILLING_ENABLED', false), FILTER_VALIDATE_BOOLEAN),

        // Base64 of a service account JSON key. Secret, as above.
        'service_account' => env('GOOGLE_PLAY_SERVICE_ACCOUNT', ''),

        // User ids that may buy while the sale is closed, comma separated.
        'tester_ids' => array_values(array_filter(array_map(trim(...), explode(',', (string) env('PLAY_BILLING_TESTER_IDS', ''))))),

        // The subscription in Play Console and its two base plans.
        'product' => env('PLAY_PRODUCT_PRO', 'pro'),
        'base_plans' => ['monthly' => 'monthly', 'yearly' => 'yearly'],

        // Google's notifications arrive with a token for this audience, on
        // behalf of this service account. Empty refuses every notification.
        'rtdn_audience' => env('PLAY_RTDN_AUDIENCE', ''),
        'rtdn_service_account' => env('PLAY_RTDN_SERVICE_ACCOUNT', ''),
    ],

];
