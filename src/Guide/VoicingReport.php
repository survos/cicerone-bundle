<?php

declare(strict_types=1);

namespace Survos\CiceroneBundle\Guide;

use Survos\CiceroneBundle\Take\Take;

/**
 * What voicing a set in one language did: the takes in line order, lines that could not be voiced yet
 * (no translation), and how long it all took.
 */
final readonly class VoicingReport
{
    /**
     * @param array<string, Take>   $takes   lineId => take, in line order
     * @param array<string, string> $missing lineId => why
     */
    public function __construct(
        public string $set,
        public string $language,
        public array $takes,
        public array $missing,
        public float $seconds,
    ) {
    }

    /** @return list<Take> */
    public function generated(): array
    {
        return array_values(array_filter($this->takes, static fn (Take $t): bool => !$t->cached()));
    }

    /** @return list<Take> takes Whisper did not pass */
    public function failed(): array
    {
        return array_values(array_filter($this->takes, static fn (Take $t): bool => false === $t->check?->passed));
    }

    public function audioSeconds(): float
    {
        return round(array_sum(array_map(static fn (Take $t): float => $t->seconds, $this->takes)), 2);
    }

    public function complete(): bool
    {
        return [] === $this->missing && [] === $this->failed();
    }
}
