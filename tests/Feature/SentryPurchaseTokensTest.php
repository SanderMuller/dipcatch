<?php declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Sentry\Breadcrumb;
use Sentry\Event;
use Sentry\ExceptionDataBag;
use Sentry\Frame;
use Sentry\Stacktrace;
use Sentry\Tracing\SpanContext;
use Sentry\Tracing\TransactionContext;

use function Sentry\startTransaction;

/** Sentry records the URL of every outgoing request, and Google's hold the purchase token. */
test('a purchase token does not reach Sentry, and other addresses stay as they are', function (string $url, string $sent): void {
    $onBreadcrumb = config('sentry.before_breadcrumb');
    $onTransaction = config('sentry.before_send_transaction');
    assert(is_callable($onBreadcrumb) && is_callable($onTransaction));

    $breadcrumb = $onBreadcrumb(new Breadcrumb(Breadcrumb::LEVEL_ERROR, Breadcrumb::TYPE_HTTP, 'http', metadata: ['url' => $url, 'http.response.status_code' => 503]));
    assert($breadcrumb instanceof Breadcrumb);

    expect($breadcrumb->getMetadata())->toBe(['url' => $sent, 'http.response.status_code' => 503]);

    $span = startTransaction(new TransactionContext('test'))->startChild(SpanContext::make()->setDescription("GET {$url}")->setData(['url' => $url, 'url.full' => $url]));
    $event = Event::createTransaction();
    $event->setSpans([$span]);
    $onTransaction($event);

    expect($span->getDescription())->toBe("GET {$sent}")
        ->and($span->getData())->toBe(['url' => $sent, 'url.full' => $sent]);
})->with([
    'a purchase' => [fn (): string => playPurchasesUrl('subscriptionsv2/tokens/secret.AO-J1_x'), fn (): string => playPurchasesUrl('subscriptionsv2/tokens/[token]')],
    'an acknowledgement' => [fn (): string => playPurchasesUrl('subscriptions/pro/tokens/secret%2F1:acknowledge'), fn (): string => playPurchasesUrl('subscriptions/pro/tokens/[token]:acknowledge')],
    'a shop' => ['https://shop.example/tokens/abc', 'https://shop.example/tokens/abc'],
]);

test('the values of a failed query do not reach Sentry', function (): void {
    $onError = config('sentry.before_send');
    assert(is_callable($onError));
    $failure = null;

    try {
        DB::table('no_such_table')->where('push_token', 'secret-token')->first();
    } catch (QueryException $exception) {
        $failure = $exception;
    }

    assert($failure instanceof QueryException);
    $frame = new Frame('select', 'Connection.php', 1, vars: ['bindings' => ['secret-token']]);
    $event = Event::createEvent();
    $event->setExceptions([
        new ExceptionDataBag($failure, new Stacktrace([$frame])),
        new ExceptionDataBag(new RuntimeException('Failed for ' . playPurchasesUrl('subscriptionsv2/tokens/secret-token'))),
    ]);

    $sent = $onError($event);
    assert($sent instanceof Event);

    expect($sent->getExceptions()[0]->getValue())->toContain('push_token')->not->toContain('secret-token')
        ->and($sent->getExceptions()[1]->getValue())->toContain('[token]')->not->toContain('secret-token')
        ->and($frame->getVars())
        ->toBeEmpty();
});
