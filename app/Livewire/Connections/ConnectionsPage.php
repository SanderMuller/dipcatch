<?php declare(strict_types=1);

namespace App\Livewire\Connections;

use App\Models\OAuthClient;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder as EloquentQueryBuilder;
use Laravel\Passport\Token;
use Livewire\Component;

/**
 * What the user has connected to their account, and how to disconnect it.
 *
 * Without this an authorisation can only ever be granted, never withdrawn,
 * which is not a reasonable thing to ask someone to live with.
 */
final class ConnectionsPage extends Component
{
    public function user(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }

    /**
     * @return list<array{id: string, name: string, granted: string|null, expires: string|null}>
     */
    public function connections(): array
    {
        $rows = [];

        foreach ($this->tokens()->get() as $token) {
            $created = $token->created_at;
            $expires = $token->expires_at;

            $rows[] = [
                'id' => is_scalar($token->getKey()) ? (string) $token->getKey() : '',
                'name' => is_string($token->client?->name) ? $token->client->name : 'An application',
                'granted' => $created instanceof CarbonInterface ? $created->toFormattedDayDateString() : null,
                'expires' => $expires instanceof CarbonInterface ? $expires->toFormattedDayDateString() : null,
            ];
        }

        return $rows;
    }

    public function endpoint(): string
    {
        return url('/mcp');
    }

    public function claudeInstallUrl(): string
    {
        return 'https://claude.ai/customize/connectors?modal=add-custom-connector&connectorName=DipCatch&connectorUrl=' . rawurlencode($this->endpoint());
    }

    public function chatgptPluginUrl(): ?string
    {
        $value = config('dipcatch.chatgpt_plugin_url');

        if (! is_string($value) || $value === '' || filter_var($value, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        $parts = parse_url($value);

        if (! is_array($parts)) {
            return null;
        }

        $scheme = $parts['scheme'] ?? null;
        $host = $parts['host'] ?? null;

        if ($scheme !== 'https' || ! is_string($host) || $host === '') {
            return null;
        }

        $host = strtolower($host);

        if ($host !== 'chatgpt.com' && ! str_ends_with($host, '.chatgpt.com')) {
            return null;
        }

        return $value;
    }

    public function revoke(string $tokenId): void
    {
        $token = $this->tokens()->whereKey($tokenId)->first();

        if (! $token instanceof Token) {
            return;
        }

        // Revoking the access token alone leaves its refresh token able to
        // mint a fresh one, so the connection would come straight back.
        $token->refreshToken?->revoke();
        $token->revoke();

        // A token does not name its phone. One that is still signed in
        // registers again the next time the app starts.
        if ($token->client instanceof OAuthClient && $token->client->isMobileApp()) {
            $this->user()->mobileDevices()->delete();
        }

        $this->dispatch('disconnected');
    }

    public function render(): View
    {
        return view('livewire.connections.connections-page', [
            'connections' => $this->connections(),
            'endpoint' => $this->endpoint(),
            'claudeInstallUrl' => $this->claudeInstallUrl(),
            'chatgptPluginUrl' => $this->chatgptPluginUrl(),
        ]);
    }

    /**
     * @return EloquentQueryBuilder<Token>
     */
    private function tokens(): EloquentQueryBuilder
    {
        return Token::query()
            ->with('client')
            ->where('user_id', $this->user()->getKey())
            ->where('revoked', false)
            ->latest('created_at');
    }
}
