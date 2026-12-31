<?php declare(strict_types=1);

return [
    /*
     * The signed-in app and the sign-in pages render in the browser only.
     * Search engines read the marketing pages, which are Blade.
     */
    'ssr' => [
        'enabled' => false,
    ],

    /*
     * The browser keeps the props of every page in its history. Signing out
     * throws the key away, so "Back" then shows nobody the account's pages.
     * It needs `crypto.subtle`, which a browser has on https and on localhost
     * only: on any other plain http address no page opens until this is off.
     */
    'history' => [
        'encrypt' => (bool) env('INERTIA_ENCRYPT_HISTORY', true),
    ],

    /*
     * A page opened in the background counts as the last page visited, so
     * `back()` finds it from a browser that sends no `Referer`.
     */
    'store_previous_url' => true,

    'pages' => [
        'ensure_pages_exist' => false,
        'paths' => [
            resource_path('js/pages'),
        ],
        'extensions' => ['tsx'],
    ],

    'testing' => [
        'ensure_pages_exist' => true,
    ],
];
