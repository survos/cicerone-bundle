<?php

declare(strict_types=1);

namespace Survos\CiceroneBundle\VoiceStudio;

/**
 * The Omen's GPU broker said "busy, come back later": 503 with a reason (the GPU is claimed for other work, its
 * memory is held by another workload, or VoiceStudio is down), or a batch waited its turn longer than allowed.
 * $busy is the broker's kind (paused, gpu, down, turn), $holder who has the GPU, $retryAfter when to come back.
 */
final class VoiceStudioBusyException extends VoiceStudioException
{
    public function __construct(
        string $message,
        public readonly string $busy,
        public readonly ?string $holder = null,
        public readonly int $retryAfter = 60,
        int $status = 503,
    ) {
        parent::__construct($message, $status);
    }

    /** @param array<string, mixed> $body the broker's refusal: {busy, detail, holder, retry_after} */
    public static function fromBody(int $status, array $body, ?int $retryAfter = null): self
    {
        return new self(
            (string) ($body['detail'] ?? \sprintf('VoiceStudio is busy (%s).', $body['busy'] ?? $status)),
            (string) ($body['busy'] ?? 'busy'),
            isset($body['holder']) ? (string) $body['holder'] : null,
            $retryAfter ?? (int) ($body['retry_after'] ?? 60),
            $status,
        );
    }
}
