<?php

declare(strict_types=1);

namespace Survos\CiceroneBundle\Tests;

use PHPUnit\Framework\TestCase;
use Survos\CiceroneBundle\Check\WhisperCheck;
use Survos\CiceroneBundle\Take\TakeStore;
use Survos\CiceroneBundle\Translation\TranslationBook;
use Survos\CiceroneBundle\Translation\Translator;
use Survos\CiceroneBundle\Voice\Engine;
use Survos\CiceroneBundle\Voice\Utterance;
use Survos\CiceroneBundle\Voice\Voice;
use Survos\CiceroneBundle\VoiceStudio\VoiceStudioClient;

final class CiceroneTest extends TestCase
{
    private function voice(string $engine = Engine::OMNIVOICE_SUBPROCESS): Voice
    {
        return new Voice('narrator', 'profile', 'digest', $engine, 2101, 0.92);
    }

    public function testSubprocessEngineSharesTheTake(): void
    {
        $a = new Utterance('Hola.', $this->voice(Engine::OMNIVOICE), 'es');
        $b = new Utterance('Hola.', $this->voice(Engine::OMNIVOICE_SUBPROCESS), 'es');
        self::assertSame($a->key(), $b->key());
    }

    public function testLanguageAndReferenceChangeTheKey(): void
    {
        $es = new Utterance('Hola.', $this->voice(), 'es');
        self::assertNotSame($es->key(), (new Utterance('Hola.', $this->voice(), 'pt'))->key());
        self::assertNotSame($es->key(), (new Utterance('Hola.', new Voice('narrator', 'profile', 'other', seed: 2101, speed: 0.92), 'es'))->key());
    }

    public function testLanguageName(): void
    {
        self::assertSame('Spanish', VoiceStudioClient::languageName('es'));
        self::assertSame('English', VoiceStudioClient::languageName('en'));
    }

    public function testWhisperDigitsMatchSpelledYears(): void
    {
        $check = new WhisperCheck(new VoiceStudioClient(new \Symfony\Component\HttpClient\MockHttpClient()));
        self::assertTrue($check->compare('In December of eighteen fifty, the Courier complained.', 'In December of 1850, the Courier complained.', 'en')->passed);
        self::assertTrue($check->compare('En diciembre de mil ochocientos cincuenta, el periódico se quejó.', 'En diciembre de 1850, el periodico se quejo.', 'es')->passed);
        self::assertFalse($check->compare('The Capitol has five domes and a golden one.', 'The capital has five.', 'en')->passed);
    }

    public function testBookKeepsEditsUntilTheSourceChanges(): void
    {
        $dir = sys_get_temp_dir().'/cicerone-test-'.bin2hex(random_bytes(4));
        $book = new TranslationBook($dir);
        $translator = new class implements Translator {
            public int $calls = 0;

            public function translate(array $texts, string $from, string $to): array
            {
                ++$this->calls;

                return array_map(static fn (string $t): string => "[$to] $t", $texts);
            }

            public function engine(): string
            {
                return 'fake';
            }
        };
        $r = $book->update('stop', 'en', 'es', ['01' => 'One.', '02' => 'Two.'], $translator);
        self::assertSame(['01', '02'], $r['translated']);

        // A person edits line 02; running again changes nothing.
        $data = $book->read('stop', 'es');
        $data['02']['text'] = 'Dos.';
        $data['02']['status'] = TranslationBook::EDITED;
        file_put_contents($book->file('stop', 'es'), json_encode($data));
        $r = $book->update('stop', 'en', 'es', ['01' => 'One.', '02' => 'Two.'], $translator);
        self::assertSame([], $r['translated']);
        self::assertSame('Dos.', $book->get('stop', 'es', '02', 'Two.'));

        // The source changes: translated again, the edit kept as previous.
        $book->update('stop', 'en', 'es', ['01' => 'One.', '02' => 'Two!'], $translator);
        self::assertSame('Dos.', $book->read('stop', 'es')['02']['previous']);
        self::assertNull($book->get('stop', 'es', '02', 'Two.'));
    }

    public function testTakePathAndUrl(): void
    {
        $store = new TakeStore('/srv/public/guide', '/guide');
        $path = $store->path('desmoines-iowa-state-capitol', '06c', new Utterance('Hola.', $this->voice(), 'es'));
        self::assertMatchesRegularExpression('#^/srv/public/guide/desmoines-iowa-state-capitol/es/06c-[0-9a-f]{12}\.mp3$#', $path);
        self::assertStringStartsWith('/guide/desmoines-iowa-state-capitol/es/06c-', (string) $store->url($path));
        $this->expectException(\InvalidArgumentException::class);
        $store->path('../etc', '06c', new Utterance('Hola.', $this->voice(), 'es'));
    }
}
