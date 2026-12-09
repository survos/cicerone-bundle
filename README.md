# survos/cicerone-bundle

Multilingual audio guides. Any tour stop or catalog record gets a **Listen** button in the visitor's
language: the text is translated through [lingua](../lingua-bundle) (its `lecto` engine), reviewed in a
JSON file, then voiced by the same character on VoiceStudio. Every take is checked with Whisper.

A *cicerone* is a guide who shows visitors the sights and tells them what they are looking at.

## What it does

| Piece | Class |
|---|---|
| VoiceStudio client: `POST /generate` (profile, engine, language, seed, speed, emo_vector), `POST /v1/audio/transcriptions` (Whisper, word and segment timings); Bearer key; waits while VoiceStudio answers 429 | `VoiceStudio\VoiceStudioClient` |
| A character's frozen voice: VoiceStudio profile, reference digest, engine, seed, speed | `Voice\Voice` |
| What to say: text + voice + language; `key()` names the take | `Voice\Utterance` |
| Take cache on disk, `{dir}/{set}/{lang}/{line}-{key12}.mp3` + `.json` sidecar | `Take\TakeStore` |
| Translations to review before voicing, `{dir}/{set}/{lang}/translations.json` | `Translation\TranslationBook` |
| Translation through lingua with lecto | `Translation\LinguaTranslator` |
| Whisper check: word error rate after spelling out numbers in the take's language | `Check\WhisperCheck` |
| The guide: translate a set, voice it (batched by engine), report timings | `Guide\Cicerone` |
| Language picker + Listen + per-line play | Stimulus `listen`, `@SurvosCicerone/listen.html.twig` |

### The take key

A take is the same take when these are the same: the text, the voice (character id and the digest of its
reference recording), seed, speed, emotion vector, the engine *family* and the language.
`omnivoice-subprocess` is OmniVoice in its own process, so it shares takes with `omnivoice`
(`Voice\Engine::family()`).

### Translation

```php
$cicerone->translate('desmoines-iowa-state-capitol', $lines, 'es');
```

Only lines whose source text changed are sent to lingua. Lingua keeps every translation, so a text it has
seen before costs nothing, and `transport: sync` returns the translation in the same call.

The book is meant to be read and corrected before voicing. A line is `machine`, `reviewed` or `edited`.
Edits stay while the source is the same. When the source changes, the line is translated again and the
edit is kept as `previous`.

What gets translated is the line as spoken (`spoken=` in slugline, numbers written out). Citations and
footnotes are never in it. A historical quote is voiced in translation, but the page should keep showing
the original words and their attribution.

### Voicing

```php
$report = $cicerone->voice('desmoines-iowa-state-capitol', $lines, 'es');
$report->takes;      // lineId => Take (path, url, seconds, check)
$report->missing;    // lines with no translation of their current text
$report->failed();   // takes Whisper did not pass
```

- Cached takes are reused. New ones are spoken, loudness-normalised to -16 LUFS (ffmpeg), Whisper-checked
  and saved with a sidecar.
- Lines are spoken grouped by engine, so VoiceStudio loads each model once per set.
- Takes of earlier wordings are pruned once a set is complete.

### Voices

Voices are characters with a frozen reference recording, cloned with OmniVoice. OmniVoice clones across
languages, so the narrator's English reference speaks Spanish in the same voice.

Never design a voice from scratch for a real person. A real person speaks only in a clone of a recording of
them; otherwise the narrator reads their words ("Stone himself put it this way: …").

## Configuration

```yaml
survos_cicerone:
    voicestudio_url: '%env(VOICESTUDIO_URL)%'          # e.g. http://127.0.0.1:3921 (the Omen's GPU broker, tunnelled)
    voicestudio_api_key: '%env(default::VOICESTUDIO_API_KEY)%'  # .env.local only
    takes_dir: '%kernel.project_dir%/public/guide'
    public_prefix: /guide
    lingua_engine: lecto
    whisper_threshold: 0.15
```

Translation needs `survos/lingua-bundle`. Without it, Cicerone voices the source language and any
translation already in the book. Voicing needs `ffmpeg` and `ffprobe`.

## Listen button

```twig
{% include '@SurvosCicerone/listen.html.twig' with {
    tracks: {en: [{line: '01b', src: take.url, seconds: take.seconds}, …], es: […]},
    labels: {en: 'English', es: 'Español'},
} %}
```

The picker remembers the visitor's choice and otherwise starts in the browser's language.

- Elements with `data-cicerone-lang="es"` show only in that language.
- A line's own button, `data-action="…#playLine" data-…-line-param="06c"`, plays that line.

## Timings (Iowa State Capitol, Omen RTX 2070, omnivoice-subprocess)

See `docs/timings.md`.
