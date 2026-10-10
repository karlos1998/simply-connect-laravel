<?php

namespace SimplyConnect\Laravel\Data;

use DateTimeImmutable;
use SimplyConnect\Laravel\Calls\CallScript;
use SimplyConnect\Laravel\Exceptions\ValidationException;

final readonly class OutgoingCall
{
    /**
     * Supply exactly one of $flowVersionId (a flow published in the panel) or $script (a one-off conversation).
     */
    public function __construct(
        public string $endpointId,
        public ?string $flowVersionId,
        public string $destination,
        public string $requestId,
        public ?DateTimeImmutable $scheduledFor = null,
        public string $timeZone = 'Europe/Warsaw',
        public int $intervalSeconds = 30,
        public ?CallScript $script = null,
    ) {
        if (($flowVersionId === null) === ($script === null)) {
            throw new ValidationException('A call needs exactly one of a published flow or a script.');
        }
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $data = [
            'requestId' => $this->requestId,
            'endpointId' => $this->endpointId,
            'destination' => $this->destination,
            'scheduledFor' => $this->scheduledFor?->format('Y-m-d\\TH:i:s'),
            'timeZone' => $this->timeZone,
            'intervalSeconds' => $this->intervalSeconds,
        ];

        if ($this->script !== null) {
            $data['script'] = $this->script->toArray();
        } else {
            $data['flowVersionId'] = $this->flowVersionId;
        }

        return $data;
    }
}
