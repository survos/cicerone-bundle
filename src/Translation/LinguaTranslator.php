<?php

declare(strict_types=1);

namespace Survos\CiceroneBundle\Translation;

use Survos\Lingua\Contracts\Dto\BatchRequest;
use Survos\LinguaBundle\Service\LinguaClient;

/**
 * Translation through lingua (survos/lingua-bundle's LinguaClient), with lingua's lecto engine by default.
 *
 * Lingua keeps every translation it makes, keyed by the source text, so a line translated once is not
 * paid for again, by this app or any other. The `sync` transport asks lingua to translate now rather than
 * queue; a text lingua queues anyway comes back null and is asked for again on the next run.
 */
final class LinguaTranslator implements Translator
{
    public function __construct(
        private readonly LinguaClient $lingua,
        private readonly string $linguaEngine = 'lecto',
        private readonly string $transport = 'sync',
    ) {
    }

    public function translate(array $texts, string $from, string $to): array
    {
        if ([] === $texts) {
            return [];
        }
        $raw = $this->lingua->requestBatch(new BatchRequest(
            source: $from,
            target: [$to],
            texts: array_values($texts),
            engine: $this->linguaEngine,
            insertNewStrings: true,
            transport: $this->transport,
        ));
        $response = \is_array($raw['response'] ?? null) ? $raw['response'] : $raw;
        if (isset($response['error']) || isset($raw['error'])) {
            throw new \RuntimeException(\sprintf('lingua: %s', (string) ($response['error'] ?? $raw['error'])));
        }

        // Items carry the source text; match on it, since lingua may skip or reorder duplicates.
        $byText = [];
        foreach ($response['items'] ?? [] as $item) {
            $translation = $item['translations'][$to] ?? null;
            if (\is_string($translation) && '' !== $translation && isset($item['text'])) {
                $byText[(string) $item['text']] = $translation;
            }
        }

        return array_map(static fn (string $t): ?string => $byText[$t] ?? null, array_values($texts));
    }

    public function engine(): string
    {
        return 'lingua:'.$this->linguaEngine;
    }
}
