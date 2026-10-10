<?php

namespace SimplyConnect\Laravel\Calls;

use SimplyConnect\Laravel\Exceptions\ValidationException;

/**
 * One step of a call script: text spoken to the callee and, optionally, the answers it accepts.
 *
 * A step without answers continues with then() or hangs up after speaking.
 */
final class CallStep
{
    private ?string $text = null;

    private ?string $next = null;

    /** @var list<array{key: ?string, phrases: list<string>, next: ?string, repeat: bool}> */
    private array $options = [];

    private ?int $timeoutSeconds = null;

    private ?int $speechSeconds = null;

    private ?int $maxRepeats = null;

    /** @var array{next?: string, repeat?: bool}|null */
    private ?array $onNoInput = null;

    /** @var array{next?: string, repeat?: bool}|null */
    private ?array $onInvalid = null;

    public function __construct(public readonly string $key) {}

    /** Text synthesized during the call. Write numbers, amounts and dates the way they should be spoken. */
    public function say(string $text): self
    {
        $this->text = $text;

        return $this;
    }

    /** Continues with another step after speaking. Only for steps that do not wait for an answer. */
    public function then(string $step): self
    {
        $this->next = $step;

        return $this;
    }

    /**
     * Goes to $step when the callee presses $key or says one of $phrases.
     *
     * @param  list<string>  $phrases  word fragments such as "faktur"; case, Polish diacritics and punctuation are ignored
     */
    public function onKey(string $key, string $step, array $phrases = []): self
    {
        return $this->option($key, $phrases, $step, false);
    }

    /** @param  list<string>  $phrases */
    public function onKeyRepeat(string $key, array $phrases = []): self
    {
        return $this->option($key, $phrases, null, true);
    }

    /** @param  list<string>  $phrases */
    public function onKeyHangUp(string $key, array $phrases = []): self
    {
        return $this->option($key, $phrases, null, false);
    }

    /**
     * Goes to $step when the callee says one of $phrases, without a keypad key.
     *
     * @param  string|list<string>  $phrases
     */
    public function onPhrase(string|array $phrases, string $step): self
    {
        return $this->option(null, is_array($phrases) ? $phrases : [$phrases], $step, false);
    }

    /** Seconds to wait for a keypad key (1-60, default 10). */
    public function waitSeconds(int $seconds): self
    {
        $this->timeoutSeconds = $seconds;

        return $this;
    }

    /** Seconds of speech recorded when the step accepts phrases (1-15, default 5). */
    public function listenSeconds(int $seconds): self
    {
        $this->speechSeconds = $seconds;

        return $this;
    }

    /** How many times the step may be replayed before the call hangs up (0-5, default 2). */
    public function maxRepeats(int $times): self
    {
        $this->maxRepeats = $times;

        return $this;
    }

    public function onNoInputGoTo(string $step): self
    {
        $this->onNoInput = ['next' => $step];

        return $this;
    }

    public function onNoInputRepeat(): self
    {
        $this->onNoInput = ['repeat' => true];

        return $this;
    }

    public function onNoInputHangUp(): self
    {
        $this->onNoInput = [];

        return $this;
    }

    public function onInvalidGoTo(string $step): self
    {
        $this->onInvalid = ['next' => $step];

        return $this;
    }

    public function onInvalidRepeat(): self
    {
        $this->onInvalid = ['repeat' => true];

        return $this;
    }

    public function onInvalidHangUp(): self
    {
        $this->onInvalid = [];

        return $this;
    }

    /** @return list<string> step keys this step can continue to */
    public function targets(): array
    {
        $targets = $this->next === null ? [] : [$this->next];

        foreach ($this->options as $option) {
            if ($option['next'] !== null) {
                $targets[] = $option['next'];
            }
        }

        foreach ([$this->onNoInput, $this->onInvalid] as $fallback) {
            if (isset($fallback['next'])) {
                $targets[] = $fallback['next'];
            }
        }

        return $targets;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        if ($this->text === null || trim($this->text) === '') {
            throw new ValidationException("Call script step [{$this->key}] needs say().");
        }

        $step = ['say' => $this->text];

        if ($this->options === []) {
            if ($this->next !== null) {
                $step['next'] = $this->next;
            }

            return $step;
        }

        if ($this->next !== null) {
            throw new ValidationException("Call script step [{$this->key}] cannot combine answers with then().");
        }

        $input = ['options' => array_map(static function (array $option): array {
            $data = [];

            if ($option['key'] !== null) {
                $data['key'] = $option['key'];
            }

            if ($option['phrases'] !== []) {
                $data['phrases'] = $option['phrases'];
            }

            if ($option['next'] !== null) {
                $data['next'] = $option['next'];
            }

            if ($option['repeat']) {
                $data['repeat'] = true;
            }

            return $data;
        }, $this->options)];

        foreach ([
            'timeoutSeconds' => $this->timeoutSeconds,
            'speechSeconds' => $this->speechSeconds,
            'maxRepeats' => $this->maxRepeats,
        ] as $name => $value) {
            if ($value !== null) {
                $input[$name] = $value;
            }
        }

        if ($this->onNoInput !== null) {
            $input['onNoInput'] = (object) $this->onNoInput;
        }

        if ($this->onInvalid !== null) {
            $input['onInvalid'] = (object) $this->onInvalid;
        }

        $step['input'] = $input;

        return $step;
    }

    /** @param  array<array-key, string>  $phrases */
    private function option(?string $key, array $phrases, ?string $next, bool $repeat): self
    {
        if ($key !== null && preg_match('/^[0-9*#]$/', $key) !== 1) {
            throw new ValidationException("Call script step [{$this->key}] keys must be a single 0-9, * or # character.");
        }

        if ($key === null && $phrases === []) {
            throw new ValidationException("Call script step [{$this->key}] answers need a key or phrases.");
        }

        foreach ($this->options as $option) {
            if ($key !== null && $option['key'] === $key) {
                throw new ValidationException("Call script step [{$this->key}] uses key [{$key}] more than once.");
            }
        }

        $this->options[] = ['key' => $key, 'phrases' => array_values($phrases), 'next' => $next, 'repeat' => $repeat];

        return $this;
    }
}
