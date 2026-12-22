<?php

namespace App\Domain\Content\Services;

use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Prépare une vidéo pour la diffusion adaptative (B2) : une piste HLS par qualité, en une seule passe.
 *
 * Chaque qualité tient en deux fichiers, une liste et une vidéo fMP4 : le lecteur demande les segments
 * par plages d'octets. ffmpeg est facultatif : sans lui, la vidéo d'origine est servie telle quelle.
 */
class Ffmpeg
{
    /** Hauteurs proposées, en plus de celle de la vidéo d'origine. */
    private const LADDER = [360, 720, 1080];

    private const SEGMENT_SECONDS = 6;

    public function isAvailable(): bool
    {
        return $this->binary('ffmpeg') !== null && $this->binary('ffprobe') !== null;
    }

    /**
     * Qualités à préparer. On n'agrandit jamais l'image, et on évite deux qualités trop proches.
     *
     * @return list<int>
     */
    public static function heights(int $source): array
    {
        $top = min($source, max(self::LADDER));

        return [...array_values(array_filter(self::LADDER, fn (int $height) => $height <= $top * 0.8)), $top - $top % 2];
    }

    /** @return array{width: int, height: int, duration: float, has_audio: bool} */
    public function probe(string $path): array
    {
        $process = new Process([$this->binary('ffprobe') ?? 'ffprobe', '-v', 'error', '-show_streams', '-show_format', '-of', 'json', $path], timeout: 120);
        $data = json_decode($process->mustRun()->getOutput(), true);
        $streams = collect($data['streams'] ?? []);
        $video = $streams->firstWhere('codec_type', 'video') ?? throw new RuntimeException('Ce fichier ne contient pas de vidéo.');

        return [
            'width' => (int) $video['width'],
            'height' => (int) $video['height'],
            // Un WebM enregistré par un navigateur n'annonce pas sa durée.
            'duration' => (float) ($data['format']['duration'] ?? 0),
            'has_audio' => $streams->contains('codec_type', 'audio'),
        ];
    }

    /**
     * @param  callable(int): void  $onProgress  pourcentage atteint
     * @return list<array{height: int, width: int, bandwidth: int, average: int, duration: float}>
     */
    public function toHls(string $source, string $folder, callable $onProgress): array
    {
        $info = $this->probe($source);
        $heights = self::heights($info['height']);
        $labels = array_map(fn (int $i) => "[s{$i}]", array_keys($heights));
        $scales = array_map(fn (int $i, int $height) => "[s{$i}]scale=-2:{$height}[v{$i}]", array_keys($heights), $heights);

        $command = [
            $this->binary('ffmpeg') ?? 'ffmpeg', '-hide_banner', '-loglevel', 'error', '-nostdin', '-y', '-progress', 'pipe:1',
            '-i', $source,
            '-filter_complex', '[0:v]split='.count($heights).implode('', $labels).';'.implode(';', $scales),
        ];

        foreach ($heights as $i => $height) {
            $kbps = self::kilobits($height);
            array_push($command,
                '-map', "[v{$i}]", '-map', '0:a?',
                '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '23', '-maxrate', "{$kbps}k", '-bufsize', ($kbps * 2).'k',
                // Une image clé toutes les deux secondes, aux mêmes instants partout : on change de qualité sans à-coup.
                '-pix_fmt', 'yuv420p', '-force_key_frames', 'expr:gte(t,n_forced*2)',
                '-c:a', 'aac', '-b:a', '96k', '-ac', '2',
                '-f', 'hls', '-hls_time', (string) self::SEGMENT_SECONDS, '-hls_playlist_type', 'vod',
                '-hls_segment_type', 'fmp4', '-hls_flags', 'single_file',
                '-hls_segment_filename', "{$folder}/{$height}p.mp4", "{$folder}/{$height}p.m3u8",
            );
        }

        (new Process($command, timeout: null))->mustRun(function (string $type, string $output) use ($info, $onProgress): void {
            if ($type === Process::OUT && $info['duration'] > 0 && preg_match_all('/out_time_us=(\d+)/', $output, $times)) {
                $onProgress(min(99, (int) (end($times[1]) / 10_000 / $info['duration'])));
            }
        });

        return array_map(fn (int $height) => [
            'height' => $height,
            'width' => 2 * (int) round($info['width'] * $height / $info['height'] / 2),
            ...self::bandwidth((string) file_get_contents("{$folder}/{$height}p.m3u8")),
        ], $heights);
    }

    /**
     * Débits d'une qualité, lus dans sa liste : le plus haut segment, et la moyenne.
     *
     * @return array{bandwidth: int, average: int, duration: float}
     */
    public static function bandwidth(string $playlist): array
    {
        preg_match_all('/#EXTINF:([\d.]+),\s*#EXT-X-BYTERANGE:(\d+)@/', $playlist, $segments, PREG_SET_ORDER);
        $peak = 0;
        $bits = 0;
        $seconds = 0.0;

        foreach ($segments as [, $length, $bytes]) {
            $peak = max($peak, (int) ($bytes * 8 / max(0.1, (float) $length)));
            $bits += $bytes * 8;
            $seconds += (float) $length;
        }

        return ['bandwidth' => $peak, 'average' => (int) ($bits / max(0.1, $seconds)), 'duration' => $seconds];
    }

    /** Débit maximal : 800 kbit/s en 360p, environ 2,4 Mbit/s en 720p et 4,6 en 1080p. */
    private static function kilobits(int $height): int
    {
        return (int) round(800 * ($height / 360) ** 1.6);
    }

    private function binary(string $name): ?string
    {
        $folder = config('eduflow.ffmpeg_path');

        return (new ExecutableFinder)->find($name, null, $folder ? [$folder] : []);
    }
}
