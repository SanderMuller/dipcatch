<?php declare(strict_types=1);

it('lets the app open the links of this website, for both certificates', function (): void {
    config()->set('android.package_name', 'eu.dipcatch.app');
    config()->set('android.certificate_fingerprints', ['AA:BB:CC', 'DD:EE:FF']);

    $response = $this->get('/.well-known/assetlinks.json')->assertOk()->assertExactJson([[
        'relation' => ['delegate_permission/common.handle_all_urls'],
        'target' => [
            'namespace' => 'android_app',
            'package_name' => 'eu.dipcatch.app',
            'sha256_cert_fingerprints' => ['AA:BB:CC', 'DD:EE:FF'],
        ],
    ]]);

    expect($response->headers->get('Content-Type'))->toBe('application/json')
        ->and($response->headers->getCookies())
        ->toBeEmpty();
});

it('answers 404 until the app is configured', function (string $packageName, array $fingerprints): void {
    config()->set('android.package_name', $packageName);
    config()->set('android.certificate_fingerprints', $fingerprints);

    $this->get('/.well-known/assetlinks.json')->assertNotFound();
})->with([
    'no package name' => ['', ['AA:BB:CC']],
    'no certificate' => ['eu.dipcatch.app', []],
]);
