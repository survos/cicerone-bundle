<?php

declare(strict_types=1);

namespace Survos\CiceroneBundle\Tests;

use PHPUnit\Framework\TestCase;
use Survos\CiceroneBundle\VoiceStudio\VoiceStudioBusyException;
use Survos\CiceroneBundle\VoiceStudio\VoiceStudioClient;
use Survos\CiceroneBundle\VoiceStudio\VoiceStudioException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class VoiceStudioBusyTest extends TestCase
{
    private const string PAUSED = '{"busy":"paused","detail":"The Omen\'s GPU is claimed for embedding-bills (since 2026-12-10T20:46:07Z); try again later.","holder":"embedding-bills","since":"2026-12-10T20:46:07Z","retry_after":300}';

    public function testAClaimedGpuThrowsAtOnceWithTheReason(): void
    {
        $calls = 0;
        $http = new MockHttpClient(function () use (&$calls) {
            ++$calls;

            return new MockResponse(self::PAUSED, ['http_code' => 503, 'response_headers' => ['retry-after' => '300']]);
        });
        try {
            (new VoiceStudioClient($http, 'http://omen:3910'))->transcribe(__FILE__);
            self::fail('expected VoiceStudioBusyException');
        } catch (VoiceStudioBusyException $e) {
            self::assertSame(1, $calls, 'no retry while the GPU is claimed');
            self::assertSame('paused', $e->busy);
            self::assertSame('embedding-bills', $e->holder);
            self::assertSame(300, $e->retryAfter);
            self::assertInstanceOf(VoiceStudioException::class, $e, 'existing catch blocks still catch it');
        }
    }

    public function testATurnIsWaitedFor(): void
    {
        $http = new MockHttpClient([
            new MockResponse('{"busy":"turn","detail":"Another batch has the GPU (asr).","holder":"asr","retry_after":1}', ['http_code' => 429, 'response_headers' => ['retry-after' => '1']]),
            new MockResponse('{"text":"hola","segments":[],"words":[]}'),
        ]);
        $transcript = (new VoiceStudioClient($http, 'http://omen:3910'))->transcribe(__FILE__);
        self::assertSame(2, $http->getRequestsCount());
        self::assertNotNull($transcript);
    }

    public function testATurnLongerThanTheLimitGivesUpWithTheReason(): void
    {
        $http = new MockHttpClient(new MockResponse('{"busy":"turn","detail":"Another batch has the GPU (asr).","holder":"asr","retry_after":5}', ['http_code' => 429, 'response_headers' => ['retry-after' => '5']]));
        $this->expectException(VoiceStudioBusyException::class);
        $this->expectExceptionMessage('Another batch has the GPU');
        (new VoiceStudioClient($http, 'http://omen:3910', maxBusySeconds: 2))->transcribe(__FILE__);
    }

    public function testHealthReadsTheBrokerAndIsNullWithoutOne(): void
    {
        $client = new VoiceStudioClient(new MockHttpClient(new MockResponse('{"ok":true,"state":"paused","busy":{"busy":"paused","holder":"embedding-bills"}}')), 'http://omen:3910');
        self::assertSame('paused', $client->health()['state']);
        $direct = new VoiceStudioClient(new MockHttpClient(new MockResponse('not found', ['http_code' => 404])), 'http://omen:3900');
        self::assertNull($direct->health());
    }
}
