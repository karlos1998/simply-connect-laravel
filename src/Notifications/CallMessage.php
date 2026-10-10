<?php

namespace SimplyConnect\Laravel\Notifications;

use DateTimeInterface;
use SimplyConnect\Laravel\Calls\CallScript;

/**
 * An outgoing IVR call returned from a notification's toSimplyConnect() method.
 *
 *     return CallMessage::script($script)->at($invoice->due_at->addDay()->setTime(10, 0))
 *         ->withRequestId("invoice-reminder-{$invoice->id}");
 */
final class CallMessage
{
    public ?string $recipient = null;

    public ?string $endpoint = null;

    public ?DateTimeInterface $scheduledFor = null;

    public ?string $timeZone = null;

    public ?int $intervalSeconds = null;

    public ?string $requestId = null;

    public ?string $connection = null;

    private function __construct(
        public readonly ?CallScript $script,
        public readonly ?string $flowVersionId,
    ) {}

    /** Calls with a one-off conversation built with CallScript. */
    public static function script(CallScript $script): self
    {
        return new self($script, null);
    }

    /** Calls with a flow published in the panel (its publishedVersionId). */
    public static function flow(string $flowVersionId): self
    {
        return new self(null, $flowVersionId);
    }

    /** Overrides the notifiable's routed phone number. */
    public function to(string $recipient): self
    {
        $this->recipient = $recipient;

        return $this;
    }

    /** Calling endpoint alias or UUID; defaults to default_call_endpoint. */
    public function via(string $endpoint): self
    {
        $this->endpoint = $endpoint;

        return $this;
    }

    public function at(DateTimeInterface $when, ?string $timeZone = null): self
    {
        $this->scheduledFor = $when;
        $this->timeZone = $timeZone;

        return $this;
    }

    public function interval(int $seconds): self
    {
        $this->intervalSeconds = $seconds;

        return $this;
    }

    /** Stable identifier so a retried notification never queues a second call. */
    public function withRequestId(string $requestId): self
    {
        $this->requestId = $requestId;

        return $this;
    }

    public function onConnection(string $connection): self
    {
        $this->connection = $connection;

        return $this;
    }
}
