<?php

namespace App\Domain\Content\Jobs;

use App\Domain\Content\Enums\StreamingStatus;
use App\Domain\Content\Models\Media;
use App\Domain\Content\Services\Ffmpeg;
use App\Domain\Content\Services\Workspace;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Transcode une vidéo en plusieurs qualités, en arrière-plan (B2).
 *
 * La vidéo d'origine reste lisible pendant ce temps. Ce travail a sa propre file, « media » : une vidéo
 * d'une heure ne retarde ni les corrections ni les notifications.
 */
#[DeleteWhenMissingModels]
class PrepareStreaming implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 7200;

    public function __construct(public readonly Media $media)
    {
        $this->onConnection('media');
    }

    public static function start(Media $media): void
    {
        if ($media->kind === 'video' && app(Ffmpeg::class)->isAvailable()) {
            $media->update(['streaming' => StreamingStatus::Pending, 'streaming_percent' => 0]);
            self::dispatch($media);
        }
    }

    public function handle(Ffmpeg $ffmpeg): void
    {
        $workspace = new Workspace;
        $last = 0;

        try {
            $source = $workspace->read($this->media->disk, $this->media->path);
            File::ensureDirectoryExists($workspace->path('hls'));
            $renditions = $ffmpeg->toHls($source, $workspace->path('hls'), function (int $percent) use (&$last): void {
                // Une écriture par pas de 2 %, pas à chaque image.
                if ($percent >= $last + 2) {
                    $last = $percent;
                    $this->media->update(['streaming_percent' => $percent]);
                }
            });

            foreach (File::files($workspace->path('hls')) as $file) {
                $workspace->store("hls/{$file->getFilename()}", $this->media->disk, "{$this->media->streamFolder()}/{$file->getFilename()}");
            }
        } finally {
            $workspace->clear();
        }

        $this->media->update([
            'streaming' => StreamingStatus::Ready,
            'streaming_percent' => 100,
            'renditions' => array_map(fn (array $r) => collect($r)->except('duration')->all(), $renditions),
            // Mesurée sur le résultat : le navigateur du formateur a pu se tromper, ou ne pas la connaître.
            'duration_s' => (int) round($renditions[0]['duration']) ?: $this->media->duration_s,
        ]);
    }

    /** La vidéo d'origine reste servie : l'échec prive seulement des autres qualités. */
    public function failed(?Throwable $exception): void
    {
        Storage::disk($this->media->disk)->deleteDirectory($this->media->streamFolder());
        $this->media->update(['streaming' => StreamingStatus::Failed]);
    }
}
