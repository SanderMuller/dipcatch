<?php declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Http\Controllers\App\Concerns\ReadsOwnAccount;
use App\Http\Controllers\Controller;
use App\Models\OAuthClient;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder as EloquentQueryBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Uri;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Passport\Token;

/**
 * What the user has connected to their account, and how to disconnect it.
 *
 * Without this an authorisation can only ever be granted, never withdrawn,
 * which is not a reasonable thing to ask someone to live with.
 */
final class ConnectionController extends Controller
{
    use ReadsOwnAccount;

    public function index(Request $request): Response
    {
        return Inertia::render('connections', [
            'title' => __('Connections'),
            'endpoint' => url('/mcp'),
            'claudeUrl' => Config::string('dipcatch.claude_listing_url'),
            'chatgptUrl' => self::chatgptPluginUrl(),
            'connections' => fn (): array => array_values($this->tokens($this->user($request))->get()->map($this->connection(...))->all()),
        ]);
    }

    /** One that is gone already, disconnected in another tab, needs no message: the page that follows no longer lists it. */
    public function destroy(Request $request, string $token): RedirectResponse
    {
        $user = $this->user($request);
        $connection = $this->tokens($user)->whereKey($token)->first();

        if ($connection instanceof Token) {
            // Revoking the access token alone leaves its refresh token able to
            // mint a fresh one, so the connection would come straight back.
            $connection->refreshToken?->revoke();
            $connection->revoke();

            // A token does not name its phone. One that is still signed in
            // registers again the next time the app starts.
            if ($connection->client instanceof OAuthClient && $connection->client->isMobileApp()) {
                $user->mobileDevices()->delete();
            }
        }

        return back();
    }

    /**
     * @return array{id: string, name: string, granted: ?string, expires: ?string}
     */
    private function connection(Token $token): array
    {
        $created = $token->created_at;
        $expires = $token->expires_at;

        return [
            'id' => is_scalar($token->getKey()) ? (string) $token->getKey() : '',
            'name' => is_string($token->client?->name) ? $token->client->name : __('An application'),
            'granted' => $created instanceof CarbonInterface ? $created->toFormattedDayDateString() : null,
            'expires' => $expires instanceof CarbonInterface ? $expires->toFormattedDayDateString() : null,
        ];
    }

    /**
     * @return EloquentQueryBuilder<Token>
     */
    private function tokens(User $user): EloquentQueryBuilder
    {
        return Token::query()
            ->with('client')
            ->where('user_id', $user->getKey())
            ->where('revoked', false)
            ->latest('created_at');
    }

    /** Only a page of ChatGPT itself: a mistyped setting must not send people elsewhere. */
    private static function chatgptPluginUrl(): ?string
    {
        $value = Config::get('dipcatch.chatgpt_plugin_url');

        if (! is_string($value) || filter_var($value, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        $url = Uri::of($value);
        $host = strtolower((string) $url->host());

        return $url->scheme() === 'https' && ($host === 'chatgpt.com' || str_ends_with($host, '.chatgpt.com')) ? $value : null;
    }
}
