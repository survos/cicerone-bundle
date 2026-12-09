<?php

declare(strict_types=1);

namespace Survos\CiceroneBundle\Guide;

use Survos\CiceroneBundle\Voice\Voice;

/**
 * One line of a guide as it is spoken in the source language: an id stable across edits (a slugline id=,
 * a record field), the words to say (numbers written out, citations and footnotes left out) and who says
 * them. What is displayed beside it is the app's business: a historical quote is shown in its original
 * words with its attribution, even when the line is voiced in translation.
 */
final readonly class Line
{
    public function __construct(
        public string $id,
        public string $spoken,
        public Voice $voice,
    ) {
    }
}
