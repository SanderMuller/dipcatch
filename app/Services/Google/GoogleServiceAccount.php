<?php declare(strict_types=1);

namespace App\Services\Google;

use SensitiveParameter;
use UnexpectedValueException;

/** A Google service account key, as it stands base64-encoded in the environment. */
final readonly class GoogleServiceAccount
{
    private function __construct(
        public string $clientEmail,
        #[SensitiveParameter]
        public string $privateKey,
        public string $privateKeyId,
        public string $projectId,
    ) {}

    /** @param  string  $setting  The config key it came from, for an error that names no part of the key. */
    public static function fromBase64(#[SensitiveParameter] string $encoded, string $setting): self
    {
        $key = json_decode((string) base64_decode($encoded, strict: true), associative: true);
        $text = static fn (string $name): string => is_array($key) && is_string($key[$name] ?? null) && $key[$name] !== ''
            ? $key[$name]
            : throw new UnexpectedValueException("{$setting} is not a base64-encoded service account key with a {$name}.");

        return new self($text('client_email'), $text('private_key'), $text('private_key_id'), $text('project_id'));
    }
}
