<?php

declare(strict_types=1);

namespace Survos\CiceroneBundle\Take;

use Survos\CiceroneBundle\Check\CheckResult;
use Survos\CiceroneBundle\Voice\Utterance;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Takes on disk, one directory per set (a stop, a record) and language:
 *
 *     {dir}/{set}/{language}/{lineId}-{key12}.mp3
 *     {dir}/{set}/{language}/{lineId}-{key12}.json   what it says, who says it, the Whisper check
 *
 * Named by the utterance's key, so a take is found again as long as the words, the voice and the language
 * are the same, and a changed line gets a new file. prune() removes takes of earlier wordings.
 */
final class TakeStore
{
    private readonly Filesystem $files;

    public function __construct(
        private readonly string $dir,
        /** Public URL of $dir, e.g. "/guide"; null when the takes are not served. */
        private readonly ?string $publicPrefix = null,
    ) {
        $this->files = new Filesystem();
    }

    public function path(string $set, string $lineId, Utterance $utterance): string
    {
        return \sprintf('%s/%s-%s.mp3', $this->languageDir($set, $utterance->language), self::safe($lineId), substr($utterance->key(), 0, 12));
    }

    public function find(string $set, string $lineId, Utterance $utterance): ?Take
    {
        $path = $this->path($set, $lineId, $utterance);
        $sidecar = substr($path, 0, -4).'.json';
        if (!is_file($path) || !is_file($sidecar)) {
            return null;
        }
        $meta = json_decode((string) file_get_contents($sidecar), true, flags: \JSON_THROW_ON_ERROR);

        return new Take(
            $lineId,
            $utterance->language,
            $utterance->key(),
            $path,
            $this->url($path),
            (float) $meta['seconds'],
            (string) $meta['text'],
            (string) $meta['voice'],
            (string) $meta['engine'],
            isset($meta['check']) ? CheckResult::fromArray($meta['check']) : null,
        );
    }

    public function save(Take $take): void
    {
        $this->files->dumpFile(substr($take->path, 0, -4).'.json', json_encode($take->toArray(), \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR)."\n");
    }

    /**
     * Removes takes in the set's language directory that are not among $keep.
     *
     * @param list<Take> $keep
     *
     * @return int how many takes were removed
     */
    public function prune(string $set, string $language, array $keep): int
    {
        $current = array_map(static fn (Take $t): string => basename($t->path, '.mp3'), $keep);
        $removed = 0;
        foreach (glob($this->languageDir($set, $language).'/*.mp3') ?: [] as $mp3) {
            if (!\in_array(basename($mp3, '.mp3'), $current, true)) {
                $this->files->remove([$mp3, substr($mp3, 0, -4).'.json']);
                ++$removed;
            }
        }

        return $removed;
    }

    public function url(string $path): ?string
    {
        if (null === $this->publicPrefix || !str_starts_with($path, rtrim($this->dir, '/').'/')) {
            return null;
        }

        return rtrim($this->publicPrefix, '/').substr($path, \strlen(rtrim($this->dir, '/')));
    }

    private function languageDir(string $set, string $language): string
    {
        return \sprintf('%s/%s/%s', rtrim($this->dir, '/'), self::safe($set), self::safe(strtolower($language)));
    }

    private static function safe(string $name): string
    {
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $name)) {
            throw new \InvalidArgumentException(\sprintf('"%s" is not a safe file name for a take.', $name));
        }

        return $name;
    }
}
