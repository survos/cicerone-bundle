<?php

declare(strict_types=1);

namespace Survos\CiceroneBundle\Voice;

/**
 * A character's voice, frozen: the same reference recording, seed and speed every time, so the narrator
 * sounds the same in every line, every stop and every language. OmniVoice clones across languages, so one
 * English reference speaks Spanish in the same voice.
 *
 * $digest identifies the reference (a hash of the recording, its transcript and the settings) and is what
 * makes a take belong to this voice: change the reference and every take is spoken again. Never design a
 * voice from scratch for a real person; a real person's voice is cloned only from a recording of them.
 */
final readonly class Voice
{
    /**
     * @param list<float>|null $emotion OmniVoice emo_vector, when the character has one
     */
    public function __construct(
        /** The character's id, e.g. "narrator". */
        public string $id,
        /** The VoiceStudio profile that holds the reference recording on the host that speaks. */
        public string $profileId,
        public string $digest,
        public string $engine = Engine::OMNIVOICE_SUBPROCESS,
        public int $seed = 0,
        public float $speed = 1.0,
        public ?array $emotion = null,
    ) {
    }
}
