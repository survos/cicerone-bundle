<?php

declare(strict_types=1);

namespace Survos\CiceroneBundle\Audio;

use Symfony\Component\Process\Process;

/**
 * Turns VoiceStudio's WAV into the web MP3: loudness-normalised (two-pass, linear) to -16 LUFS, the
 * spoken-word streaming level, so every line and every language plays at the same level. Needs ffmpeg.
 */
final class Mp3Publisher
{
    public function __construct(
        private readonly int $loudness = -16,
        private readonly string $ffmpeg = 'ffmpeg',
        private readonly string $ffprobe = 'ffprobe',
    ) {
    }

    public function publish(string $wav, string $mp3): void
    {
        $measure = new Process([$this->ffmpeg, '-hide_banner', '-i', $wav, '-af', \sprintf('loudnorm=I=%d:TP=-1.5:LRA=11:print_format=json', $this->loudness), '-f', 'null', '-']);
        $measure->mustRun();
        preg_match('/\{[^{}]*"input_i"[^{}]*\}/s', $measure->getErrorOutput(), $m);
        $in = json_decode($m[0] ?? '{}', true) ?: [];
        $filter = isset($in['input_i']) && is_numeric($in['input_i'])
            ? \sprintf('loudnorm=I=%d:TP=-1.5:LRA=11:measured_I=%s:measured_TP=%s:measured_LRA=%s:measured_thresh=%s:offset=%s:linear=true', $this->loudness, $in['input_i'], $in['input_tp'], $in['input_lra'], $in['input_thresh'], $in['target_offset'])
            : \sprintf('loudnorm=I=%d:TP=-1.5:LRA=11', $this->loudness);
        (new Process([$this->ffmpeg, '-y', '-v', 'error', '-i', $wav, '-af', $filter.',aresample=44100', '-codec:a', 'libmp3lame', '-q:a', '2', $mp3]))->mustRun();
    }

    public function seconds(string $path): float
    {
        $probe = new Process([$this->ffprobe, '-v', 'error', '-show_entries', 'format=duration', '-of', 'csv=p=0', $path]);
        $probe->mustRun();

        return round((float) trim($probe->getOutput()), 2);
    }
}
