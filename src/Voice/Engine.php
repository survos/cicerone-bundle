<?php

declare(strict_types=1);

namespace Survos\CiceroneBundle\Voice;

/**
 * VoiceStudio engine names. Some names are the same model run another way: `omnivoice-subprocess` is
 * OmniVoice in its own process (so a crash or a stuck GPU kernel cannot take the server down), and it
 * speaks exactly what `omnivoice` speaks. A take made by one is a take of the other, so the cache keys
 * them by family().
 */
final class Engine
{
    public const string OMNIVOICE = 'omnivoice';
    public const string OMNIVOICE_SUBPROCESS = 'omnivoice-subprocess';

    /** @var array<string, string> engine => the family it belongs to */
    private const array FAMILIES = [
        self::OMNIVOICE_SUBPROCESS => self::OMNIVOICE,
    ];

    private function __construct()
    {
    }

    public static function family(string $engine): string
    {
        $engine = strtolower(trim($engine));

        return self::FAMILIES[$engine] ?? $engine;
    }
}
