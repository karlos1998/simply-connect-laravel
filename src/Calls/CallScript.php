<?php

namespace SimplyConnect\Laravel\Calls;

use SimplyConnect\Laravel\Exceptions\ValidationException;

/**
 * A one-off IVR conversation. Simply Connect turns it into a hidden flow pinned to one call and reports the
 * reached steps afterwards (see CallDetails::reached()).
 *
 * Steps may only move forward; use onKeyRepeat() to replay the current step.
 */
final class CallScript
{
    private const STEP_KEY = '/^[A-Za-z0-9_-]{1,40}$/';

    private ?string $start = null;

    /** @var array<string, CallStep> */
    private array $steps = [];

    private function __construct(private string $language) {}

    /** @param  'pl'|'en'  $language  speech synthesis and recognition language */
    public static function make(string $language = 'pl'): self
    {
        return new self($language);
    }

    public function language(string $language): self
    {
        $this->language = $language;

        return $this;
    }

    /** Sets the first step; defaults to the first step that was defined. */
    public function start(string $step): self
    {
        $this->start = $step;

        return $this;
    }

    /**
     * Defines a step.
     *
     * @param  callable(CallStep): mixed  $define
     */
    public function step(string $key, callable $define): self
    {
        if (preg_match(self::STEP_KEY, $key) !== 1) {
            throw new ValidationException("Call script step key [{$key}] must use 1-40 letters, digits, _ or -.");
        }

        if (array_key_exists($key, $this->steps)) {
            throw new ValidationException("Call script step [{$key}] is defined more than once.");
        }

        $step = new CallStep($key);
        $define($step);
        $this->steps[$key] = $step;
        $this->start ??= $key;

        return $this;
    }

    /** Shorthand for a step that only speaks, then continues to $then or hangs up. */
    public function say(string $key, string $text, ?string $then = null): self
    {
        return $this->step($key, static function (CallStep $step) use ($text, $then): void {
            $step->say($text);

            if ($then !== null) {
                $step->then($then);
            }
        });
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        if ($this->steps === [] || $this->start === null) {
            throw new ValidationException('A call script needs at least one step.');
        }

        if (! array_key_exists($this->start, $this->steps)) {
            throw new ValidationException("Call script start step [{$this->start}] is not defined.");
        }

        foreach ($this->steps as $step) {
            foreach ($step->targets() as $target) {
                if (! array_key_exists($target, $this->steps)) {
                    throw new ValidationException("Call script step [{$step->key}] continues to undefined step [{$target}].");
                }
            }
        }

        return [
            'language' => $this->language,
            'start' => $this->start,
            'steps' => array_map(static fn (CallStep $step): array => $step->toArray(), $this->steps),
        ];
    }
}
