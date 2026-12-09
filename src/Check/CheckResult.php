<?php

declare(strict_types=1);

namespace Survos\CiceroneBundle\Check;

/**
 * Whether Whisper heard what the take was meant to say: word error rate between the two, after both are
 * normalised (case, punctuation, accents, numbers spelled out), and whether that passes.
 */
final readonly class CheckResult
{
    public function __construct(
        public bool $passed,
        public float $wordErrorRate,
        public string $heard,
        public float $threshold,
        public ?string $model = null,
    ) {
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['passed' => $this->passed, 'wer' => round($this->wordErrorRate, 3), 'threshold' => $this->threshold, 'heard' => $this->heard, 'model' => $this->model];
    }

    /** @param array<string, mixed> $a */
    public static function fromArray(array $a): self
    {
        return new self((bool) $a['passed'], (float) $a['wer'], (string) $a['heard'], (float) $a['threshold'], $a['model'] ?? null);
    }
}
