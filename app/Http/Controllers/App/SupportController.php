<?php declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Enums\SupportRequestType;
use App\Http\Controllers\App\Concerns\ReadsOwnAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\SendSupportRequest;
use App\Http\Requests\App\SupportPageRequest;
use App\Http\Web\Toast;
use App\Mail\SupportRequestMail;
use App\Support\UrlNormalizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Throwable;

final class SupportController extends Controller
{
    use ReadsOwnAccount;

    public function show(SupportPageRequest $request): Response
    {
        return Inertia::render('support', [
            'title' => __('Support'),
            'types' => array_map(static fn (SupportRequestType $case): array => [
                'value' => $case->value,
                'label' => $case->label(),
                'description' => $case->description(),
                'needsShopUrl' => $case->requiresShopUrl(),
            ], SupportRequestType::cases()),
            'prefill' => [
                'type' => $request->type(),
                'shopUrl' => $request->shopUrl(),
            ],
        ]);
    }

    /**
     * @throws ValidationException
     */
    public function store(SendSupportRequest $request): RedirectResponse
    {
        $user = $this->user($request);
        $input = $request->safe();
        $requestType = SupportRequestType::from($input->string('requestType')->toString());
        $rateLimitKey = 'support-request:user:' . $user->id;

        if (RateLimiter::increment($rateLimitKey, 3600) > 5) {
            throw ValidationException::withMessages(['form' => __('You have sent several messages recently. Please wait before sending another.')]);
        }

        try {
            Mail::to($this->recipient())->send(new SupportRequestMail(
                user: $user,
                requestType: $requestType,
                message: trim($input->string('message')->toString()),
                shopUrl: $requestType->requiresShopUrl() ? UrlNormalizer::normalize(trim($input->string('shopUrl')->toString())) : null,
            ));
        } catch (Throwable $exception) {
            RateLimiter::decrement($rateLimitKey, 3600);
            report($exception);

            throw ValidationException::withMessages(['form' => __('We could not send your message. Please try again in a moment.')]);
        }

        Toast::success(__('Message sent.'));

        return back();
    }

    private function recipient(): string
    {
        foreach ([Config::get('site.contact_email'), Config::get('dipcatch.admin.email')] as $email) {
            if (is_string($email) && filter_var(trim($email), FILTER_VALIDATE_EMAIL) !== false) {
                return trim($email);
            }
        }

        throw new RuntimeException('No support email recipient is configured.');
    }
}
