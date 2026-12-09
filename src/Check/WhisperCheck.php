<?php

declare(strict_types=1);

namespace Survos\CiceroneBundle\Check;

use Survos\CiceroneBundle\VoiceStudio\VoiceStudioClient;

/**
 * Listens to a take with Whisper and compares what it heard with what was meant.
 *
 * Whisper writes numbers as digits ("1850") where the script spells them out ("eighteen fifty", "mil
 * ochocientos cincuenta"), so before comparing, digits are spelled out in the take's language (and, in
 * English, four-digit years the way they are said). What is left is word error rate: substitutions,
 * insertions and deletions over the words meant. A cloned voice that skips, repeats or garbles a phrase
 * shows up as a high rate; a take passes at or below the threshold.
 */
final class WhisperCheck
{
    public function __construct(
        private readonly VoiceStudioClient $voiceStudio,
        private readonly float $threshold = 0.15,
        private readonly string $model = 'whisper-1',
    ) {
    }

    public function check(string $path, string $expected, string $language): CheckResult
    {
        $heard = $this->voiceStudio->transcribe($path, $language, $this->model)->text;

        return $this->compare($expected, $heard, $language);
    }

    public function compare(string $expected, string $heard, string $language): CheckResult
    {
        $wer = self::wordErrorRate(self::words($expected, $language), self::words($heard, $language));

        return new CheckResult($wer <= $this->threshold, $wer, $heard, $this->threshold, $this->model);
    }

    /** @return list<string> */
    public static function words(string $text, string $language): array
    {
        $text = preg_replace_callback('/\d+(?:[.,]\d+)*/u', static fn (array $m): string => ' '.self::spell($m[0], $language).' ', $text) ?? $text;
        $text = mb_strtolower($text);
        // Accents off, so "comision" and "comisión" are one word; Whisper and the script do not always agree.
        $text = \Transliterator::create('NFD; [:Nonspacing Mark:] Remove; NFC')?->transliterate($text) ?? $text;
        $text = preg_replace('/[^\p{L}\p{N}\']+/u', ' ', str_replace(['-', '’'], [' ', '\''], $text)) ?? $text;

        return array_values(array_filter(explode(' ', $text), static fn (string $w): bool => '' !== $w && '\'' !== $w));
    }

    private static function spell(string $digits, string $language): string
    {
        $plain = str_replace([',', '.'], '', $digits);
        if (!ctype_digit($plain)) {
            return $digits;
        }
        $n = (int) $plain;
        $base = strtolower(substr($language, 0, 2));
        // English says most years in pairs: 1850 "eighteen fifty", 1905 "nineteen oh five".
        if ('en' === $base && 4 === \strlen($plain) && $n >= 1100 && $n <= 1999 && 0 !== $n % 1000) {
            $f = new \NumberFormatter('en', \NumberFormatter::SPELLOUT);
            $hi = intdiv($n, 100);
            $lo = $n % 100;

            return $f->format($hi).' '.(0 === $lo ? 'hundred' : ($lo < 10 ? 'oh '.$f->format($lo) : $f->format($lo)));
        }
        $spelled = (new \NumberFormatter($base, \NumberFormatter::SPELLOUT))->format($n);

        return false === $spelled ? $digits : $spelled;
    }

    /**
     * Levenshtein distance over words, divided by the number of words meant.
     *
     * @param list<string> $ref
     * @param list<string> $hyp
     */
    public static function wordErrorRate(array $ref, array $hyp): float
    {
        $n = \count($ref);
        $m = \count($hyp);
        if (0 === $n) {
            return 0 === $m ? 0.0 : 1.0;
        }
        $prev = range(0, $m);
        for ($i = 1; $i <= $n; ++$i) {
            $cur = [$i];
            for ($j = 1; $j <= $m; ++$j) {
                $cur[$j] = min($prev[$j] + 1, $cur[$j - 1] + 1, $prev[$j - 1] + ($ref[$i - 1] === $hyp[$j - 1] ? 0 : 1));
            }
            $prev = $cur;
        }

        return $prev[$m] / $n;
    }
}
