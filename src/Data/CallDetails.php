<?php

namespace SimplyConnect\Laravel\Data;

use DateTimeImmutable;

/** A call with the IVR steps it reached. */
final readonly class CallDetails
{
    /** @param list<CallPathStep> $path */
    public function __construct(
        public string $id,
        public string $state,
        public ?string $callerAddress,
        public DateTimeImmutable $startedAt,
        public ?DateTimeImmutable $answeredAt,
        public ?DateTimeImmutable $endedAt,
        public int $durationSeconds,
        public ?string $flowName,
        public array $path,
    ) {}

    /** Whether the callee reached a script step, e.g. reached('thanks'). */
    public function reached(string $step): bool
    {
        return $this->firstVisit($step) !== null;
    }

    /** The callee's answer at the last visit of a step, e.g. answerAt('intro') === '1'. */
    public function answerAt(string $step): ?string
    {
        $answer = null;

        foreach ($this->path as $visit) {
            if ($visit->step === $step && $visit->inputValue !== null) {
                $answer = $visit->inputValue;
            }
        }

        return $answer;
    }

    /** @return list<string> step keys in the order they were reached, including repeats */
    public function steps(): array
    {
        return array_map(static fn (CallPathStep $visit): string => $visit->step, $this->path);
    }

    public function wasAnswered(): bool
    {
        return $this->answeredAt !== null;
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $call = $data['call'] ?? null;

        if (! is_array($call)) {
            throw new \UnexpectedValueException('Simply Connect response is missing a valid call.');
        }

        /** @var array<string, mixed> $call */
        return new self(
            id: Values::string($call, 'id'),
            state: Values::string($call, 'state'),
            callerAddress: Values::nullableString($call, 'callerAddress'),
            startedAt: Values::date($call, 'startedAt'),
            answeredAt: self::nullableDate($call, 'answeredAt'),
            endedAt: self::nullableDate($call, 'endedAt'),
            durationSeconds: Values::integer($call, 'durationSeconds'),
            flowName: Values::nullableString($data, 'routingFlowName'),
            path: array_values(array_map(static function (mixed $visit): CallPathStep {
                if (! is_array($visit)) {
                    throw new \UnexpectedValueException('Simply Connect returned an invalid call path step.');
                }

                /** @var array<string, mixed> $visit */
                return CallPathStep::fromArray($visit);
            }, is_array($data['path'] ?? null) ? $data['path'] : [])),
        );
    }

    private function firstVisit(string $step): ?CallPathStep
    {
        foreach ($this->path as $visit) {
            if ($visit->step === $step) {
                return $visit;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $data */
    private static function nullableDate(array $data, string $key): ?DateTimeImmutable
    {
        $value = Values::nullableString($data, $key);

        return $value === null ? null : new DateTimeImmutable($value);
    }
}
