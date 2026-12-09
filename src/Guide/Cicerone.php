<?php

declare(strict_types=1);

namespace Survos\CiceroneBundle\Guide;

use Survos\CiceroneBundle\Audio\Mp3Publisher;
use Survos\CiceroneBundle\Check\WhisperCheck;
use Survos\CiceroneBundle\Take\Take;
use Survos\CiceroneBundle\Take\TakeStore;
use Survos\CiceroneBundle\Translation\TranslationBook;
use Survos\CiceroneBundle\Translation\Translator;
use Survos\CiceroneBundle\Voice\Engine;
use Survos\CiceroneBundle\Voice\Utterance;
use Survos\CiceroneBundle\VoiceStudio\VoiceStudioClient;
use Symfony\Component\Filesystem\Filesystem;

/**
 * The guide: translates a set of lines, reviews nothing on its own (people do, in the TranslationBook), and
 * voices each line in each language as a take, in the same character's voice.
 *
 * A set is whatever a page plays: a tour stop, a catalog record. Its takes are cached by Utterance::key(), so
 * running again speaks only what changed. VoiceStudio holds one model at a time, so a set's lines are spoken
 * grouped by engine (batching): a stop with a narrator on OmniVoice and a quote on another engine loads each
 * model once, not once per line.
 */
final class Cicerone
{
    private readonly Filesystem $files;

    public function __construct(
        private readonly VoiceStudioClient $voiceStudio,
        private readonly TakeStore $takes,
        private readonly TranslationBook $translations,
        private readonly Mp3Publisher $mp3,
        private readonly ?WhisperCheck $check = null,
        private readonly ?Translator $translator = null,
    ) {
        $this->files = new Filesystem();
    }

    /**
     * Translates the lines' spoken text into $language (see TranslationBook for what is kept).
     *
     * @param list<Line> $lines
     *
     * @return array{translated: list<string>, kept: list<string>, pending: list<string>, seconds: float}
     */
    public function translate(string $set, array $lines, string $language, string $from = 'en'): array
    {
        if (null === $this->translator) {
            throw new \LogicException('No translator: install survos/lingua-bundle (cicerone uses lingua with its lecto engine) or give Cicerone a Translator.');
        }
        $sources = [];
        foreach ($lines as $line) {
            $sources[$line->id] = $line->spoken;
        }

        return $this->translations->update($set, $from, $language, $sources, $this->translator);
    }

    /**
     * Voices every line in $language: the source text in the source language, else its translation.
     *
     * @param list<Line>                  $lines
     * @param (callable(Take): void)|null $onTake called after each line, for progress
     */
    public function voice(string $set, array $lines, string $language, string $from = 'en', bool $force = false, bool $check = true, ?callable $onTake = null): VoicingReport
    {
        $started = microtime(true);
        $utterances = [];
        $missing = [];
        foreach ($lines as $line) {
            $text = $language === $from ? $line->spoken : $this->translations->get($set, $language, $line->id, $line->spoken);
            if (null === $text) {
                $missing[$line->id] = \sprintf('no %s translation of its current text', $language);
                continue;
            }
            $utterances[$line->id] = new Utterance($text, $line->voice, $language);
        }

        // Batching: one engine's lines together, in the order the engines first appear.
        $byEngine = [];
        foreach ($utterances as $id => $u) {
            $byEngine[Engine::family($u->voice->engine)][$id] = $u;
        }

        $done = [];
        foreach ($byEngine as $batch) {
            foreach ($batch as $id => $utterance) {
                $take = $force ? null : $this->takes->find($set, (string) $id, $utterance);
                if (null === $take) {
                    $take = $this->speak($set, (string) $id, $utterance);
                }
                if ($check && null !== $this->check && null === $take->check) {
                    $take = new Take($take->lineId, $take->language, $take->key, $take->path, $take->url, $take->seconds, $take->text, $take->voice, $take->engine,
                        $this->check->check($take->path, $take->text, $language), $take->generationSeconds);
                    $this->takes->save($take);
                }
                $done[$id] = $take;
                if (null !== $onTake) {
                    $onTake($take);
                }
            }
        }

        $ordered = [];
        foreach ($lines as $line) {
            if (isset($done[$line->id])) {
                $ordered[$line->id] = $done[$line->id];
            }
        }
        if ([] === $missing) {
            $this->takes->prune($set, $language, array_values($ordered));
        }

        return new VoicingReport($set, $language, $ordered, $missing, round(microtime(true) - $started, 2));
    }

    private function speak(string $set, string $lineId, Utterance $utterance): Take
    {
        $path = $this->takes->path($set, $lineId, $utterance);
        $this->files->mkdir(\dirname($path));
        $started = microtime(true);
        $wav = $this->voiceStudio->generate($utterance);
        $generation = round(microtime(true) - $started, 2);
        $base = $this->files->tempnam(sys_get_temp_dir(), 'cicerone');
        $tmp = $base.'.wav';
        try {
            $this->files->dumpFile($tmp, $wav);
            $this->mp3->publish($tmp, $path);
        } finally {
            $this->files->remove([$base, $tmp]);
        }
        $take = new Take($lineId, $utterance->language, $utterance->key(), $path, $this->takes->url($path), $this->mp3->seconds($path), $utterance->text, $utterance->voice->id, $utterance->voice->engine, null, $generation);
        $this->takes->save($take);

        return $take;
    }
}
