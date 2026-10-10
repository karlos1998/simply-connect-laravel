<?php

namespace SimplyConnect\Laravel\Data;

use DateTimeImmutable;

/** One IVR step a call reached, with the callee's answer at that step. */
final readonly class CallPathStep
{
    public function __construct(
        public string $step,
        public int $attempt,
        public string $label,
        public DateTimeImmutable $at,
        /** KEYPAD, SPEECH, NO_INPUT, INVALID or null when the step did not wait for an answer */
        public ?string $inputType,
        /** Pressed key or recognized speech */
        public ?string $inputValue,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            step: Values::string($data, 'step'),
            attempt: Values::integer($data, 'attempt'),
            label: Values::string($data, 'label'),
            at: Values::date($data, 'at'),
            inputType: Values::nullableString($data, 'inputType'),
            inputValue: Values::nullableString($data, 'inputValue'),
        );
    }
}
