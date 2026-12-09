<?php

declare(strict_types=1);

namespace Survos\CiceroneBundle\Translation;

use Symfony\Component\Filesystem\Filesystem;

/**
 * Translations of a set's lines, one JSON file per set and language, next to the takes:
 *
 *     {dir}/{set}/{language}/translations.json
 *
 *     { "06b": { "source": "By eighteen sixty-eight…", "text": "Para mil ochocientos sesenta y ocho…",
 *                "engine": "lingua:lecto", "status": "machine", "translated": "2026-12-09T…" } }
 *
 * A file a person can read and correct before anything is voiced. Status:
 * - machine: as the translator gave it;
 * - reviewed: a person read it and kept it;
 * - edited: a person changed the text.
 * Reviewed and edited lines are never translated over while their source is the same. When the source changes,
 * the line is translated again and the old text is kept as `previous`, so an edit is not lost silently.
 */
final class TranslationBook
{
    public const string MACHINE = 'machine';
    public const string REVIEWED = 'reviewed';
    public const string EDITED = 'edited';

    private readonly Filesystem $files;

    public function __construct(private readonly string $dir)
    {
        $this->files = new Filesystem();
    }

    /** @return array<string, array{source: string, text: string, engine: string, status: string, translated: string, previous?: string}> */
    public function read(string $set, string $language): array
    {
        $file = $this->file($set, $language);

        return is_file($file) ? json_decode((string) file_get_contents($file), true, flags: \JSON_THROW_ON_ERROR) : [];
    }

    /** The translation of a line, if there is one for its current source text. */
    public function get(string $set, string $language, string $lineId, string $source): ?string
    {
        $entry = $this->read($set, $language)[$lineId] ?? null;

        return null !== $entry && $entry['source'] === $source ? $entry['text'] : null;
    }

    /**
     * Translates the lines that have no translation of their current source; keeps the rest.
     *
     * @param array<string, string> $sources lineId => source text, in order
     *
     * @return array{translated: list<string>, kept: list<string>, pending: list<string>, seconds: float}
     */
    public function update(string $set, string $from, string $language, array $sources, Translator $translator): array
    {
        $book = $this->read($set, $language);
        $todo = [];
        $kept = [];
        foreach ($sources as $id => $source) {
            if (($book[$id]['source'] ?? null) === $source) {
                $kept[] = (string) $id;
            } else {
                $todo[(string) $id] = $source;
            }
        }
        $started = microtime(true);
        $results = [] === $todo ? [] : $translator->translate(array_values($todo), $from, $language);
        $seconds = microtime(true) - $started;
        $translated = [];
        $pending = [];
        foreach (array_keys($todo) as $n => $id) {
            if (null === $text = $results[$n] ?? null) {
                $pending[] = $id;
                continue;
            }
            $entry = ['source' => $todo[$id], 'text' => $text, 'engine' => $translator->engine(), 'status' => self::MACHINE, 'translated' => date(\DATE_ATOM)];
            if (isset($book[$id]) && self::MACHINE !== $book[$id]['status']) {
                $entry['previous'] = $book[$id]['text'];
            }
            $book[$id] = $entry;
            $translated[] = $id;
        }
        // Lines no longer in the set go; the book mirrors the script.
        $book = array_intersect_key($book, $sources);
        $ordered = [];
        foreach (array_keys($sources) as $id) {
            if (isset($book[$id])) {
                $ordered[$id] = $book[$id];
            }
        }
        $this->files->dumpFile($this->file($set, $language), json_encode($ordered, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR)."\n");

        return ['translated' => $translated, 'kept' => $kept, 'pending' => $pending, 'seconds' => round($seconds, 2)];
    }

    public function file(string $set, string $language): string
    {
        return \sprintf('%s/%s/%s/translations.json', rtrim($this->dir, '/'), $set, strtolower($language));
    }
}
