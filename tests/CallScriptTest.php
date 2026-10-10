<?php

namespace SimplyConnect\Laravel\Tests;

use Illuminate\Http\Client\Request;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Http;
use SimplyConnect\Laravel\Calls\CallScript;
use SimplyConnect\Laravel\Calls\CallStep;
use SimplyConnect\Laravel\Data\CallDetails;
use SimplyConnect\Laravel\Data\CallQueueItem;
use SimplyConnect\Laravel\Data\OutgoingCall;
use SimplyConnect\Laravel\Exceptions\ValidationException;
use SimplyConnect\Laravel\Facades\SimplyConnect;
use SimplyConnect\Laravel\Notifications\CallMessage;
use SimplyConnect\Laravel\Notifications\SimplyConnectChannel;

final class CallScriptTest extends TestCase
{
    public function test_it_builds_the_external_api_script_format(): void
    {
        $script = $this->invoiceScript()->toArray();

        self::assertSame('pl', $script['language']);
        self::assertSame('intro', $script['start']);
        self::assertSame([
            'say' => 'Masz nieopłaconą fakturę. Naciśnij 1 lub 2.',
            'input' => [
                'options' => [
                    ['key' => '1', 'phrases' => ['rozumiem'], 'next' => 'thanks'],
                    ['key' => '2', 'phrases' => ['faktur', 'numer'], 'next' => 'invoices'],
                ],
                'timeoutSeconds' => 8,
            ],
        ], $script['steps']['intro']);
        self::assertSame(['key' => '2', 'repeat' => true], $script['steps']['invoices']['input']['options'][0]);
        self::assertEquals((object) [], $script['steps']['invoices']['input']['onNoInput']);
        self::assertSame(['say' => 'Dziękuję, do usłyszenia.'], $script['steps']['thanks']);
    }

    public function test_it_rejects_undefined_targets_duplicate_keys_and_missing_text(): void
    {
        $this->assertInvalid(fn () => CallScript::make()->step('a', fn (CallStep $step) => $step->say('A')->onKey('1', 'missing'))->toArray());
        $this->assertInvalid(fn () => CallScript::make()->step('a', fn (CallStep $step) => $step->say('A')->onKey('1', 'a')->onKeyRepeat('1')));
        $this->assertInvalid(fn () => CallScript::make()->step('a', fn (CallStep $step) => $step->onKeyHangUp('1'))->toArray());
        $this->assertInvalid(fn () => CallScript::make()->step('bad key', fn (CallStep $step) => $step->say('A')));
        $this->assertInvalid(fn () => new OutgoingCall('endpoint', null, '+48500100200', 'request'));
    }

    public function test_it_queues_a_scripted_call_through_the_external_api(): void
    {
        $this->app?->make('config')->set('simply-connect.connections.default.default_call_endpoint', 'voice');
        $this->app?->make('config')->set('simply-connect.connections.default.endpoints.voice', 'voice-endpoint-id');
        Http::fake(['*/api/v1/external/call-queue' => Http::response($this->queueItem(), 202)]);

        $created = SimplyConnect::call()
            ->to('+48500100200')
            ->script($this->invoiceScript())
            ->at(new \DateTimeImmutable('2026-10-12 08:00:00', new \DateTimeZone('UTC')), 'Europe/Warsaw')
            ->interval(45)
            ->withRequestId('invoice-1842-reminder')
            ->queue();

        self::assertSame('queue-item-id', $created->id);
        Http::assertSent(function (Request $request): bool {
            $body = json_decode($request->body(), true);

            return $request->url() === 'https://api.simply-connect.test/api/v1/external/call-queue'
                && $body['endpointId'] === 'voice-endpoint-id'
                && $body['destination'] === '+48500100200'
                && $body['scheduledFor'] === '2026-10-12T10:00:00'
                && $body['timeZone'] === 'Europe/Warsaw'
                && $body['intervalSeconds'] === 45
                && preg_match('/^[0-9a-f-]{36}$/', $body['requestId']) === 1
                && ! array_key_exists('flowVersionId', $body)
                && $body['script']['steps']['invoices']['input']['onNoInput'] === []
                && str_contains($request->body(), '"onNoInput":{}');
        });

        $first = $this->recordedRequestId();
        SimplyConnect::call()->to('+48500100200')->script($this->invoiceScript())->withRequestId('invoice-1842-reminder')->queue();
        self::assertSame($first, $this->recordedRequestId(1));
    }

    public function test_it_reads_the_reached_steps_of_a_call(): void
    {
        Http::fake(['*/api/v1/external/calls/call-id' => Http::response([
            'call' => [
                'id' => 'call-id', 'state' => 'ENDED', 'callerAddress' => '+48500100200',
                'startedAt' => '2026-10-12T08:00:00Z', 'answeredAt' => '2026-10-12T08:00:05Z',
                'endedAt' => '2026-10-12T08:01:00Z', 'durationSeconds' => 55,
            ],
            'routingFlowName' => 'API: Faktury · 9b088870',
            'timeline' => [],
            'path' => [
                ['step' => 'intro', 'attempt' => 1, 'label' => 'intro', 'at' => '2026-10-12T08:00:10Z', 'inputType' => 'KEYPAD', 'inputValue' => '2'],
                ['step' => 'invoices', 'attempt' => 1, 'label' => 'invoices', 'at' => '2026-10-12T08:00:20Z', 'inputType' => 'KEYPAD', 'inputValue' => '1'],
                ['step' => 'thanks', 'attempt' => 1, 'label' => 'thanks', 'at' => '2026-10-12T08:00:30Z', 'inputType' => null, 'inputValue' => null],
            ],
        ])]);

        $call = SimplyConnect::callDetails('call-id');

        self::assertTrue($call->wasAnswered());
        self::assertTrue($call->reached('thanks'));
        self::assertFalse($call->reached('payment'));
        self::assertSame('2', $call->answerAt('intro'));
        self::assertSame(['intro', 'invoices', 'thanks'], $call->steps());
    }

    public function test_notifications_can_queue_calls_and_fakes_record_them(): void
    {
        $fake = SimplyConnect::fake();
        $notifiable = new class
        {
            public function routeNotificationFor(string $driver, ?Notification $notification = null): string
            {
                return '+48500100200';
            }
        };
        $script = $this->invoiceScript();
        $notification = new class($script) extends Notification
        {
            public function __construct(private readonly CallScript $script) {}

            public function toSimplyConnect(object $notifiable): CallMessage
            {
                return CallMessage::script($this->script)->withRequestId('invoice-1842');
            }
        };

        $created = $this->app?->make(SimplyConnectChannel::class)->send($notifiable, $notification);

        self::assertInstanceOf(CallQueueItem::class, $created);
        self::assertSame('API: fake script', $created->flowName);
        SimplyConnect::assertCallQueuedTo('+48500100200', fn (OutgoingCall $call): bool => $call->script === $script);
        $fake->withCall(CallDetails::fromArray([
            'call' => ['id' => 'call-id', 'state' => 'ENDED', 'startedAt' => '2026-10-12T08:00:00Z', 'durationSeconds' => 0],
            'path' => [],
        ]));
        self::assertFalse(SimplyConnect::callDetails('call-id')->reached('thanks'));
    }

    private function invoiceScript(): CallScript
    {
        return CallScript::make()
            ->step('intro', fn (CallStep $step) => $step
                ->say('Masz nieopłaconą fakturę. Naciśnij 1 lub 2.')
                ->onKey('1', 'thanks', ['rozumiem'])
                ->onKey('2', 'invoices', ['faktur', 'numer'])
                ->waitSeconds(8))
            ->step('invoices', fn (CallStep $step) => $step
                ->say('Numer faktury to jeden przez osiem.')
                ->onKeyRepeat('2')
                ->onKey('1', 'thanks')
                ->onNoInputHangUp())
            ->say('thanks', 'Dziękuję, do usłyszenia.');
    }

    private function recordedRequestId(int $index = 0): string
    {
        $recorded = Http::recorded()->values()->get($index);
        self::assertIsArray($recorded);
        $request = $recorded[0];
        self::assertInstanceOf(Request::class, $request);
        $body = json_decode($request->body(), true);
        self::assertIsArray($body);
        self::assertIsString($body['requestId'] ?? null);

        return $body['requestId'];
    }

    private function assertInvalid(callable $callback): void
    {
        try {
            $callback();
        } catch (ValidationException) {
            $this->addToAssertionCount(1);

            return;
        }

        self::fail('Expected a ValidationException.');
    }

    /** @return array<string, mixed> */
    private function queueItem(): array
    {
        return [
            'id' => 'queue-item-id', 'endpointId' => 'voice-endpoint-id', 'flowVersionId' => 'hidden-version',
            'flowName' => 'API: Faktury · 9b088870', 'flowVersion' => 1, 'destination' => '+48500100200',
            'source' => 'EXTERNAL_API', 'status' => 'PENDING', 'notBefore' => '2026-10-12T08:00:00Z',
            'timeZone' => 'Europe/Warsaw', 'intervalSeconds' => 45, 'createdAt' => '2026-10-11T22:00:00Z',
            'updatedAt' => '2026-10-11T22:00:00Z', 'callId' => null, 'reason' => null,
        ];
    }
}
