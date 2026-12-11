<?php

declare(strict_types=1);

namespace Survos\CiceroneBundle\VoiceStudio;

use Survos\CiceroneBundle\Voice\Utterance;
use Symfony\Component\Mime\Part\DataPart;
use Symfony\Component\Mime\Part\Multipart\FormDataPart;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * VoiceStudio's HTTP API: POST /generate (text to a WAV) and POST /v1/audio/transcriptions (Whisper,
 * OpenAI-compatible).
 *
 * VoiceStudio speaks one line at a time for everyone who shares it and answers 429 while busy; the Omen's GPU
 * broker (:3921) also answers 429 while another app's batch has its turn. generate() and transcribe() wait
 * those out by Retry-After, for at most $maxBusySeconds in all. A 503 with a reason (the GPU is claimed for other
 * work, its memory is held by another workload, VoiceStudio is down) is not waited for: it throws
 * VoiceStudioBusyException at once, with who holds the GPU and when to come back. health() reads the broker's
 * state before a batch. The key, when the host asks for one, is sent as a Bearer token and never logged.
 */
final class VoiceStudioClient
{
    public function __construct(
        private readonly HttpClientInterface $http,
        private readonly string $baseUrl = 'http://127.0.0.1:3921',
        private readonly ?string $apiKey = null,
        private readonly float $timeout = 300,
        /** How long to wait between tries while VoiceStudio is busy (429), and how many tries. */
        private readonly int $busyWaitSeconds = 15,
        private readonly int $busyTries = 40,
        /** The most a call waits in all for its turn (429) before giving up with the reason. */
        private readonly int $maxBusySeconds = 1800,
    ) {
    }

    /**
     * Speaks the utterance in its voice; answers the WAV bytes.
     */
    public function generate(Utterance $utterance): string
    {
        $voice = $utterance->voice;
        $fields = array_filter([
            'text' => $utterance->text,
            'profile_id' => $voice->profileId,
            'engine' => $voice->engine,
            'language' => self::languageName($utterance->language),
            'seed' => (string) $voice->seed,
            'speed' => (string) $voice->speed,
            'emo_vector' => null === $voice->emotion ? null : json_encode($voice->emotion, \JSON_THROW_ON_ERROR),
        ], static fn (?string $v): bool => null !== $v);

        return $this->post('/generate', $fields, retryWhileBusy: true);
    }

    /**
     * Transcribes a recording with Whisper, with segment and word timings.
     */
    public function transcribe(string $path, ?string $language = null, string $model = 'whisper-1'): Transcript
    {
        $fields = array_filter([
            'file' => DataPart::fromPath($path),
            'model' => $model,
            'language' => $language,
            'response_format' => 'verbose_json',
        ], static fn (mixed $v): bool => null !== $v);
        $fields[] = ['timestamp_granularities[]' => 'segment'];
        $fields[] = ['timestamp_granularities[]' => 'word'];

        return Transcript::fromVerboseJson(json_decode($this->post('/v1/audio/transcriptions', $fields, retryWhileBusy: true), true, flags: \JSON_THROW_ON_ERROR));
    }

    /**
     * The broker's state, from GET /broker/health: {state: ready|paused|gpu|down, busy: {busy, holder, since,
     * retry_after}|null, lease, ...}. Null when VoiceStudio is reached directly (no broker) or not at all.
     *
     * @return array<string, mixed>|null
     */
    public function health(): ?array
    {
        try {
            $response = $this->http->request('GET', rtrim($this->baseUrl, '/').'/broker/health', ['timeout' => 15]);

            return 200 === $response->getStatusCode() ? $response->toArray(false) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * OmniVoice takes the language by its English name ("Spanish"); apps speak ISO 639-1 ("es").
     */
    public static function languageName(string $code): string
    {
        $name = \Locale::getDisplayLanguage($code, 'en');

        return '' === $name || $name === $code ? $code : $name;
    }

    /** @param array<int|string, mixed> $fields */
    private function post(string $path, array $fields, bool $retryWhileBusy = false): string
    {
        $url = rtrim($this->baseUrl, '/').$path;
        $waited = 0;
        for ($try = 1;; ++$try) {
            // A form body is a one-shot iterable: build it again for every try.
            $form = new FormDataPart($fields);
            $response = $this->http->request('POST', $url, [
                'auth_bearer' => $this->apiKey ?: null,
                'headers' => [...$form->getPreparedHeaders()->toArray(), 'X-Broker-Client: cicerone', 'X-Broker-Wait: 60'],
                'body' => $form->bodyToIterable(),
                'timeout' => $this->timeout,
            ]);
            $status = $response->getStatusCode();
            if (!\in_array($status, [429, 503], true)) {
                break;
            }
            $retryAfter = (int) ($response->getHeaders(false)['retry-after'][0] ?? $this->busyWaitSeconds);
            $body = json_decode($response->getContent(false), true);
            if (503 === $status && \is_array($body) && isset($body['busy'])) {
                throw VoiceStudioBusyException::fromBody($status, $body, $retryAfter);
            }
            $sleep = max(1, min(60, $retryAfter));
            if (!$retryWhileBusy || $try >= $this->busyTries || $waited + $sleep > $this->maxBusySeconds) {
                if (\is_array($body) && isset($body['busy'])) {
                    throw VoiceStudioBusyException::fromBody($status, $body, $retryAfter);
                }
                break;
            }
            sleep($sleep);
            $waited += $sleep;
        }
        if (200 !== $status) {
            throw new VoiceStudioException(\sprintf('VoiceStudio %s answered %d: %s', $path, $status, mb_substr($response->getContent(false), 0, 300)), $status);
        }

        return $response->getContent();
    }
}
