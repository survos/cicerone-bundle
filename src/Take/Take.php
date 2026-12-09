<?php

declare(strict_types=1);

namespace Survos\CiceroneBundle\Take;

use Survos\CiceroneBundle\Check\CheckResult;

/**
 * A recorded line: where its MP3 is, how long it runs, what it says and whether Whisper heard it right.
 */
final readonly class Take
{
    public function __construct(
        public string $lineId,
        public string $language,
        public string $key,
        /** Absolute path of the MP3. */
        public string $path,
        /** The MP3's public URL, or null when the store has no public prefix. */
        public ?string $url,
        public float $seconds,
        public string $text,
        public string $voice,
        public string $engine,
        public ?CheckResult $check = null,
        /** Seconds VoiceStudio took to speak it; null for a take found in the cache. */
        public ?float $generationSeconds = null,
    ) {
    }

    public function cached(): bool
    {
        return null === $this->generationSeconds;
    }

    /** @return array<string, mixed> the sidecar JSON */
    public function toArray(): array
    {
        return [
            'line' => $this->lineId,
            'language' => $this->language,
            'key' => $this->key,
            'file' => basename($this->path),
            'seconds' => $this->seconds,
            'text' => $this->text,
            'voice' => $this->voice,
            'engine' => $this->engine,
            'check' => $this->check?->toArray(),
        ];
    }
}
