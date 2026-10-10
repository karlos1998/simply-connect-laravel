<?php

namespace SimplyConnect\Laravel;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Illuminate\Support\Str;
use SimplyConnect\Laravel\Calls\CallScript;
use SimplyConnect\Laravel\Contracts\HasSmsNumber;
use SimplyConnect\Laravel\Contracts\SimplyConnectClient;
use SimplyConnect\Laravel\Data\CallQueueItem;
use SimplyConnect\Laravel\Data\OutgoingCall;
use SimplyConnect\Laravel\Exceptions\ValidationException;

/**
 * Fluent builder for one outgoing IVR call:
 *
 *     SimplyConnect::call()->to('+48500100200')->script($script)->at(now()->addDay()->setTime(10, 0))->queue();
 */
final class PendingCall
{
    private ?string $to = null;

    private ?string $endpoint = null;

    private ?string $flowVersionId = null;

    private ?CallScript $script = null;

    private ?DateTimeImmutable $scheduledFor = null;

    private string $timeZone = 'Europe/Warsaw';

    private int $intervalSeconds = 30;

    private ?string $requestId = null;

    /** @param  \Closure(?string): string  $resolveEndpoint */
    public function __construct(
        private readonly SimplyConnectClient $client,
        private readonly \Closure $resolveEndpoint,
    ) {}

    public function to(string|HasSmsNumber $destination): self
    {
        $this->to = $destination instanceof HasSmsNumber ? $destination->smsNumber() : $destination;

        return $this;
    }

    /** Calling endpoint: a configured alias or an endpoint UUID. Defaults to default_call_endpoint. */
    public function via(string $endpoint): self
    {
        $this->endpoint = $endpoint;

        return $this;
    }

    /** Uses a one-off conversation instead of a flow published in the panel. */
    public function script(CallScript $script): self
    {
        $this->script = $script;
        $this->flowVersionId = null;

        return $this;
    }

    /** Uses a flow published in the panel (its publishedVersionId). */
    public function flow(string $flowVersionId): self
    {
        $this->flowVersionId = $flowVersionId;
        $this->script = null;

        return $this;
    }

    /**
     * Calls at a local wall-clock time. The time is converted to $timeZone (default: the value's own zone, or
     * Europe/Warsaw for strings) and sent without an offset, as the API expects.
     */
    public function at(DateTimeInterface|string $when, ?string $timeZone = null): self
    {
        $zone = $timeZone ?? $this->timeZone;

        if ($timeZone === null && $when instanceof DateTimeInterface) {
            $own = $when->getTimezone()->getName();
            $zone = self::isIanaZone($own) ? $own : $this->timeZone;
        }

        if (! self::isIanaZone($zone)) {
            throw new ValidationException("Call time zone [{$zone}] must be an IANA identifier such as Europe/Warsaw.");
        }

        $value = $when instanceof DateTimeInterface
            ? DateTimeImmutable::createFromInterface($when)
            : new DateTimeImmutable($when, new DateTimeZone($zone));
        $this->scheduledFor = $value->setTimezone(new DateTimeZone($zone));
        $this->timeZone = $zone;

        return $this;
    }

    /** Pause on the endpoint after this call, in seconds (0-3600). */
    public function interval(int $seconds): self
    {
        $this->intervalSeconds = $seconds;

        return $this;
    }

    /**
     * Stable request identifier for safe retries. Reusing it with the same call returns the original entry instead
     * of queueing a second call. Any string works; it is mapped to a UUID deterministically.
     */
    public function withRequestId(string $requestId): self
    {
        if (trim($requestId) === '') {
            throw new ValidationException('The call request ID must not be empty.');
        }

        $this->requestId = Str::isUuid($requestId) ? strtolower($requestId) : self::nameBasedUuid($requestId);

        return $this;
    }

    private static function isIanaZone(string $zone): bool
    {
        return in_array($zone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true);
    }

    /** RFC 9562 version 5 UUID of $name in a package-specific namespace, so retries map to the same request. */
    private static function nameBasedUuid(string $name): string
    {
        $namespace = hex2bin('6ba7b8119dad11d180b400c04fd430c8');
        $hash = sha1(($namespace === false ? '' : $namespace).'simply-connect:'.$name);
        $hash[12] = '5';
        $hash[16] = dechex((hexdec($hash[16]) & 0x3) | 0x8);

        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($hash, 0, 8),
            substr($hash, 8, 4),
            substr($hash, 12, 4),
            substr($hash, 16, 4),
            substr($hash, 20, 12),
        );
    }

    public function queue(): CallQueueItem
    {
        $destination = $this->to;

        if ($destination === null || trim($destination) === '') {
            throw new ValidationException('A call destination is required. Call to() before queue().');
        }

        if ($this->intervalSeconds < 0 || $this->intervalSeconds > 3600) {
            throw new ValidationException('The call interval must be between 0 and 3600 seconds.');
        }

        return $this->client->queueCall(new OutgoingCall(
            endpointId: ($this->resolveEndpoint)($this->endpoint),
            flowVersionId: $this->flowVersionId,
            destination: $destination,
            requestId: $this->requestId ?? (string) Str::uuid(),
            scheduledFor: $this->scheduledFor,
            timeZone: $this->timeZone,
            intervalSeconds: $this->intervalSeconds,
            script: $this->script,
        ));
    }
}
