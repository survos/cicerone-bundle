<?php

declare(strict_types=1);

namespace Survos\CiceroneBundle\Voice;

/**
 * One thing to say: the words, who says them and in which language. Its key() names the take, so the same
 * words in the same voice and language are spoken once, whichever app or page asks.
 */
final readonly class Utterance
{
    public function __construct(
        public string $text,
        public Voice $voice,
        /** ISO 639-1, e.g. "en", "es". */
        public string $language = 'en',
    ) {
    }

    /**
     * The take's cache key: text, voice (its id and frozen reference), seed, speed, engine family and language.
     * omnivoice and omnivoice-subprocess give the same key (Engine::family()).
     */
    public function key(): string
    {
        return hash('sha256', json_encode([
            'text' => $this->text,
            'voice' => $this->voice->id,
            'reference' => $this->voice->digest,
            'seed' => $this->voice->seed,
            'speed' => round($this->voice->speed, 3),
            'emotion' => $this->voice->emotion,
            'engine' => Engine::family($this->voice->engine),
            'language' => strtolower($this->language),
        ], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE));
    }
}
