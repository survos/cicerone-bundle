<?php

declare(strict_types=1);

namespace Survos\CiceroneBundle\VoiceStudio;

/**
 * What Whisper heard: the text, and when each segment and word was said (seconds).
 */
final readonly class Transcript
{
    /**
     * @param list<array{start: float, end: float, text: string}> $segments
     * @param list<array{start: float, end: float, word: string}> $words
     */
    public function __construct(
        public string $text,
        public ?string $language = null,
        public ?float $duration = null,
        public array $segments = [],
        public array $words = [],
    ) {
    }

    /** @param array<string, mixed> $json VoiceStudio's (OpenAI's) verbose_json */
    public static function fromVerboseJson(array $json): self
    {
        $segments = [];
        foreach ($json['segments'] ?? [] as $s) {
            $segments[] = ['start' => (float) $s['start'], 'end' => (float) $s['end'], 'text' => trim((string) $s['text'])];
        }
        $words = [];
        foreach ($json['words'] ?? [] as $w) {
            $words[] = ['start' => (float) $w['start'], 'end' => (float) $w['end'], 'word' => trim((string) $w['word'])];
        }

        return new self(trim((string) ($json['text'] ?? '')), $json['language'] ?? null, isset($json['duration']) ? (float) $json['duration'] : null, $segments, $words);
    }
}
