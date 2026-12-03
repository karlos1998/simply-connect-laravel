<p align="center">
  <img src="docs/simply-connect-mark.svg" width="112" alt="Simply Connect">
</p>

<h1 align="center">Simply Connect for Laravel</h1>

[![Tests](https://github.com/karlos1998/simply-connect-laravel/actions/workflows/tests.yml/badge.svg)](https://github.com/karlos1998/simply-connect-laravel/actions/workflows/tests.yml)
[![Latest Version](https://img.shields.io/packagist/v/simply-connect/laravel.svg)](https://packagist.org/packages/simply-connect/laravel)
[![PHP](https://img.shields.io/packagist/php-v/simply-connect/laravel.svg)](https://packagist.org/packages/simply-connect/laravel)
[![License](https://img.shields.io/packagist/l/simply-connect/laravel.svg)](LICENSE.md)

The official, expressive Laravel SDK for the [Simply Connect](https://simply-connect.ovh) External API. Send SMS
messages through your Android phones and modem gateways using familiar Laravel conventions.

**English** · [Polski](README.pl.md) · [API documentation](https://api.simply-connect.ovh/api/external/docs)

```php
use SimplyConnect\Laravel\Facades\SimplyConnect;

$receipt = SimplyConnect::sms()
    ->to('+48500100200')
    ->text('Your order is ready for collection.')
    ->send();
```

## Why it feels at home in Laravel

- fluent SMS sending with sensible defaults;
- automatic package discovery and environment-based configuration;
- native Laravel notification channel and queue support;
- named connections and friendly endpoint aliases;
- typed, immutable responses and delivery-status enums;
- safe idempotency keys with explicit unknown-outcome handling;
- focused exceptions for authentication, validation, rate limits and server failures;
- a first-class fake with expressive test assertions;
- an optional Telescope-style developer panel for SMS, messages and the call queue;
- no automatic retry that could accidentally duplicate an SMS.

## Requirements

| Package | Supported versions |
| --- | --- |
| PHP | 8.2, 8.3, 8.4+ |
| Laravel | 10, 11, 12, 13 |

Your Simply Connect API key needs `SMS_SEND`. Add `MESSAGES_READ` if the application retrieves delivery status.

## Installation

Install the package through Composer:

```bash
composer require simply-connect/laravel
```

Laravel discovers the service provider and facade automatically. Add the API key and default SMS endpoint to `.env`:

```dotenv
SIMPLY_CONNECT_API_KEY=msc_live_your_secret
SIMPLY_CONNECT_SMS_ENDPOINT_ID=01994f44-755a-7d10-bb59-597ac6123d50
```

Create API keys in **Developer → API keys** in the Simply Connect panel. The secret is shown once; store it in your
secret manager and never commit it.

Publish the configuration only when you need multiple connections or named endpoints:

```bash
php artisan vendor:publish --tag=simply-connect-config
```

## Optional developer panel

The package includes an opt-in, server-rendered panel at `/simply-connect`. It shows the resources available to the
configured API key, recent messages and the outgoing call queue. It can also send a test SMS or add an IVR call to the
queue. The API key stays on the server and is never rendered into the page.

Install the configuration and application provider:

```bash
php artisan simply-connect:install
```

Then enable the panel in `.env`:

```dotenv
SIMPLY_CONNECT_PANEL_ENABLED=true
# SIMPLY_CONNECT_PANEL_PATH=simply-connect
# SIMPLY_CONNECT_PANEL_DOMAIN=
# SIMPLY_CONNECT_PANEL_CONNECTION=default
```

The authorization model deliberately follows Laravel Telescope:

- in the `local` environment, everyone can open the panel;
- in every other environment, the `viewSimplyConnect` gate in the published
  `App\Providers\SimplyConnectServiceProvider` decides who may enter;
- there is no separate panel password or login screen — production users authenticate through your application.

Edit the published provider before enabling the panel outside `local`:

```php
use App\Models\User;
use Illuminate\Support\Facades\Gate;

protected function gate(): void
{
    Gate::define('viewSimplyConnect', fn (User $user): bool => in_array(
        $user->email,
        ['developer@example.com'],
        true,
    ));
}
```

The default gate denies every production user. Keep the standard `web` middleware in the panel configuration so the
gate receives your currently authenticated Laravel user and POST actions remain protected by CSRF. The dashboard loads
each capability independently: `SMS_SEND`, `MESSAGES_READ`, `CALL_QUEUE_READ` and `CALL_QUEUE_WRITE` can be granted only
as needed.

## Sending SMS

The default endpoint comes from `SIMPLY_CONNECT_SMS_ENDPOINT_ID`:

```php
$receipt = SimplyConnect::sms()
    ->to($customer->phone_number)
    ->text("Order {$order->number} has been shipped.")
    ->send();

$receipt->messageId;
$receipt->dispatchId;
$receipt->commandId;
$receipt->status;          // MessageStatus::Queued
$receipt->idempotencyKey;  // generated for this request
$receipt->correlationId;   // useful when contacting support
```

### Named endpoints

Give gateway UUIDs stable names in `config/simply-connect.php`:

```php
'endpoints' => [
    'support' => env('SIMPLY_CONNECT_SUPPORT_ENDPOINT_ID'),
    'notifications' => env('SIMPLY_CONNECT_NOTIFICATIONS_ENDPOINT_ID'),
],
```

Then select a sender without leaking UUIDs into business code:

```php
SimplyConnect::sms()
    ->via('support')
    ->to('+48500100200')
    ->text('We will call you back within 15 minutes.')
    ->send();
```

`via()` also accepts a raw endpoint UUID. List endpoints available to the current API key with:

```php
$endpoints = SimplyConnect::endpoints();

foreach ($endpoints as $endpoint) {
    echo $endpoint->name;
    echo $endpoint->phoneNumber;
    echo $endpoint->enabled ? 'ready' : 'disabled';
}
```

### Domain objects as recipients

Implement `HasSmsNumber` to pass a domain object directly:

```php
use SimplyConnect\Laravel\Contracts\HasSmsNumber;

final class Customer implements HasSmsNumber
{
    public function smsNumber(): string
    {
        return $this->phone_number;
    }
}

SimplyConnect::sms()
    ->to($customer)
    ->text('Thank you for registering.')
    ->send();
```

## Laravel Notifications

Return an `SmsMessage` from `toSimplyConnect()`:

```php
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use SimplyConnect\Laravel\Notifications\SimplyConnectChannel;
use SimplyConnect\Laravel\Notifications\SmsMessage;

final class OrderShipped extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly string $orderNumber) {}

    public function via(object $notifiable): array
    {
        return [SimplyConnectChannel::class];
    }

    public function toSimplyConnect(object $notifiable): SmsMessage
    {
        return SmsMessage::make("Order {$this->orderNumber} has been shipped.")
            ->via('notifications')
            ->withIdempotencyKey("order-{$this->orderNumber}-shipped");
    }
}
```

Expose the route on your notifiable model:

```php
public function routeNotificationForSimplyConnect(): string
{
    return $this->phone_number;
}
```

Send it like every other Laravel notification:

```php
$customer->notify(new OrderShipped($order->number));
```

Laravel queues the notification when it implements `ShouldQueue`. Configure and run your queue worker as usual.

## Phone calls (IVR)

Simply Connect can call a customer from your gateway and run a short voice conversation: it speaks text, accepts a
keypad key or a spoken phrase, and moves between steps. Add the calling endpoint to `.env`:

```dotenv
SIMPLY_CONNECT_CALL_ENDPOINT_ID=your-voice-endpoint-uuid
```

The API key needs `CALL_QUEUE_WRITE` to queue calls, `CALLS_READ` to read how a call went and `CALL_QUEUE_READ` to
list the queue. Keypad answers require an endpoint that can receive keypad tones.

### Describe the conversation with methods

```php
use SimplyConnect\Laravel\Calls\CallScript;
use SimplyConnect\Laravel\Calls\CallStep;
use SimplyConnect\Laravel\Facades\SimplyConnect;

$script = CallScript::make('pl')
    ->step('intro', fn (CallStep $step) => $step
        ->say('Dzień dobry. Masz nieopłaconą fakturę na sto złotych. Naciśnij 1, aby potwierdzić, lub 2, aby usłyszeć jej numer.')
        ->onKey('1', 'thanks', ['rozumiem', 'jasne'])
        ->onKey('2', 'invoices', ['faktur', 'numer'])
        ->waitSeconds(8))
    ->step('invoices', fn (CallStep $step) => $step
        ->say('Numer faktury to jeden przez osiem dwa tysiące dwadzieścia sześć. Naciśnij 2, aby powtórzyć, lub 1, aby potwierdzić.')
        ->onKeyRepeat('2')
        ->onKey('1', 'thanks'))
    ->say('thanks', 'Dziękuję, do usłyszenia.');

$entry = SimplyConnect::call()
    ->to('+48500100200')
    ->script($script)
    ->at(now()->addDay()->setTime(10, 0))
    ->withRequestId("invoice-{$invoice->id}-reminder")
    ->queue();
```

- `say()` sets the spoken text. Write numbers, amounts and dates the way they should be read aloud.
- `onKey($key, $step, $phrases)` moves on after a key press or when the recognized speech contains one of the phrase
  fragments (case, Polish diacritics and punctuation are ignored). `onPhrase()` listens for speech only.
  `onKeyRepeat()` replays the step and `onKeyHangUp()` ends the call.
- Without an answer or after an unexpected one the step is repeated (at most `maxRepeats()`, default 2), then the call
  hangs up. Change it with `onNoInputGoTo()`, `onNoInputHangUp()`, `onInvalidGoTo()` and similar methods.
- A step without answers continues with `then('next-step')` or hangs up. Steps can only move forward.
- Simply Connect turns the script into an ordinary IVR flow that is hidden from the flow list and pinned to this call.
- `withRequestId()` makes retries safe: the same identifier and script never queue a second call.

To use a flow built in the panel instead, call `flow($publishedVersionId)`; `SimplyConnect::publishedCallFlows()` lists
them.

### Notifications

Return a `CallMessage` from `toSimplyConnect()` and the same channel queues a call instead of an SMS:

```php
use SimplyConnect\Laravel\Notifications\CallMessage;

public function toSimplyConnect(object $notifiable): CallMessage
{
    return CallMessage::script($this->script())
        ->at($this->invoice->due_at->addDay()->setTime(10, 0))
        ->withRequestId("invoice-{$this->invoice->id}-reminder");
}
```

`CallMessage::flow($publishedVersionId)`, `to()`, `via()` and `interval()` are available too.

### How did the call go?

The queue entry receives a `callId` once dialing starts. Read the steps the callee reached:

```php
$entry = SimplyConnect::callQueue(['search' => '+48500100200'])->items[0] ?? null;

if ($entry?->callId !== null) {
    $call = SimplyConnect::callDetails($entry->callId);

    $call->wasAnswered();        // the callee picked up
    $call->reached('thanks');    // the callee got to the "thanks" step
    $call->answerAt('intro');    // '1', '2', recognized speech or null
    $call->steps();              // ['intro', 'invoices', 'thanks']
}
```

Simply Connect never redials automatically. Decide in your application whether to call again, for example when
`reached('thanks')` is false.

## Dependency injection

The facade is optional. Inject the public contract into application services:

```php
use SimplyConnect\Laravel\Contracts\SimplyConnectClient;

final class SendVerificationCode
{
    public function __construct(private SimplyConnectClient $simplyConnect) {}

    public function handle(string $phone, string $code): void
    {
        $this->simplyConnect
            ->sms()
            ->to($phone)
            ->text("Your verification code is {$code}.")
            ->send();
    }
}
```

## Delivery status

The API key needs `MESSAGES_READ`:

```php
use SimplyConnect\Laravel\Enums\MessageStatus;

$message = SimplyConnect::message($receipt->messageId);

if ($message->status === MessageStatus::Delivered) {
    // The gateway reported successful delivery.
}

if ($message->hasFailed()) {
    // FAILED, UNKNOWN or DEAD_LETTER needs application-specific handling.
}

foreach ($message->statusHistory as $event) {
    logger()->info('SMS status evidence', [
        'status' => $event->status->value,
        'source' => $event->source,
        'error_code' => $event->errorCode,
        'occurred_at' => $event->occurredAt,
    ]);
}
```

`UNKNOWN` is intentional: the platform cannot prove whether the carrier performed the side effect. Do not turn it into
an automatic retry.

## Idempotency and network failures

The SDK generates an `Idempotency-Key` for every send. Provide a business key when the same operation can be retried by
a queue or command:

```php
SimplyConnect::sms()
    ->to($customer->phone_number)
    ->text('Your invoice is available.')
    ->withIdempotencyKey("invoice-{$invoice->id}-available")
    ->send();
```

If the connection disappears after submission, the SDK throws `UnknownOutcomeException`. Retry only with the key from
the exception and the exact same endpoint, recipient and body:

```php
use SimplyConnect\Laravel\Exceptions\UnknownOutcomeException;

try {
    $receipt = SimplyConnect::sms()
        ->to($phone)
        ->text($text)
        ->send();
} catch (UnknownOutcomeException $exception) {
    RetrySms::dispatch($phone, $text, $exception->idempotencyKey);
}
```

Reusing a key with different content throws `IdempotencyConflictException` and never queues another SMS.

## Error handling

```php
use SimplyConnect\Laravel\Exceptions\AuthenticationException;
use SimplyConnect\Laravel\Exceptions\RateLimitException;
use SimplyConnect\Laravel\Exceptions\ValidationException;

try {
    $receipt = SimplyConnect::sms()->to($phone)->text($text)->send();
} catch (AuthenticationException $exception) {
    // Invalid/expired key, missing scope or forbidden endpoint.
} catch (ValidationException $exception) {
    // Invalid recipient or request content.
} catch (RateLimitException $exception) {
    $exception->retryAfter;    // seconds, when supplied by the API
    $exception->correlationId;
}
```

All package exceptions extend `SimplyConnectException` and expose `statusCode`, `problemCode`, `correlationId` and a
sanitized `context` array.

## Testing

No HTTP request is performed after enabling the fake:

```php
use SimplyConnect\Laravel\Data\OutgoingSms;
use SimplyConnect\Laravel\Facades\SimplyConnect;

SimplyConnect::fake();

$this->post('/orders/1842/notify');

SimplyConnect::assertSmsSentTo(
    '+48500100200',
    fn (OutgoingSms $sms): bool => $sms->endpoint === 'notifications'
        && str_contains($sms->text, '1842'),
);

SimplyConnect::assertSmsSentCount(1);
```

You can also use `SimplyConnect::assertNothingSent()`.

## Multiple Simply Connect accounts

Define additional connections in the published configuration, then select one explicitly:

```php
SimplyConnect::connection('client-a')
    ->sms()
    ->to('+48500100200')
    ->text('Hello from client A.')
    ->send();
```

## Security

- Keep API keys in environment variables or a secret manager.
- Grant only the required scopes and endpoint access.
- Never log request headers, SMS bodies or complete phone numbers.
- Rotate a key immediately after suspected exposure.
- Report vulnerabilities through GitHub private vulnerability reporting; see [SECURITY.md](SECURITY.md).

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md). Run the full quality gate with:

```bash
composer check
```

## License

Simply Connect for Laravel is open-source software licensed under the [MIT license](LICENSE.md).

### External API lifecycle

Version 0.4 uses `/api/external/v1`. When the server announces deprecation, the package logs
a warning once per connection instance. The warning includes `sunset_at` when the server
provides a retirement date. Check for a newer package that supports the replacement API before
that date.
