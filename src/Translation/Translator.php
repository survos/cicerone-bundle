<?php

declare(strict_types=1);

namespace Survos\CiceroneBundle\Translation;

interface Translator
{
    /**
     * Translates each text; answers the translations in the same order, null for any not ready yet (a
     * translator that queues work answers later).
     *
     * @param list<string> $texts
     *
     * @return list<?string>
     */
    public function translate(array $texts, string $from, string $to): array;

    /** The engine that translated, recorded beside every translation, e.g. "lingua:lecto". */
    public function engine(): string;
}
