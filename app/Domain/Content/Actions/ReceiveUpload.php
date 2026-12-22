<?php

namespace App\Domain\Content\Actions;

use App\Domain\Content\Jobs\PrepareStreaming;
use App\Domain\Content\Models\Media;
use App\Domain\Content\Models\Upload;
use App\Domain\Content\Services\Workspace;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Envoi d'une grosse vidéo par morceaux d'un mégaoctet (B2).
 *
 * Le serveur retient les morceaux reçus. Après une coupure, le navigateur redemande cette liste et
 * n'envoie que ce qui manque. Aucun réglage de PHP n'est à changer : chaque morceau est petit.
 */
final class ReceiveUpload
{
    private const TYPES = ['video/mp4' => 'mp4', 'video/webm' => 'webm', 'application/pdf' => 'pdf'];

    public function start(User $user, string $fingerprint, string $name, string $mime, int $size): Upload
    {
        $chunkSize = (int) config('eduflow.upload_chunk_bytes');

        // Même fichier, même personne : l'envoi reprend là où il s'était arrêté.
        return Upload::firstOrCreate(
            ['user_id' => $user->id, 'fingerprint' => $fingerprint, 'media_id' => null],
            [
                'name' => $name,
                'mime' => $mime,
                'size' => $size,
                'chunk_size' => $chunkSize,
                'chunks' => (int) max(1, ceil($size / $chunkSize)),
                'received' => [],
            ],
        );
    }

    public function chunk(Upload $upload, int $index, string $contents): Upload
    {
        $isLast = $index === $upload->chunks - 1;
        $expected = $isLast ? $upload->size - $upload->chunk_size * $index : $upload->chunk_size;

        // Un morceau tronqué par une coupure n'est pas gardé.
        if ($index < 0 || $index >= $upload->chunks || strlen($contents) !== $expected) {
            throw ValidationException::withMessages(['chunk' => __('Morceau incomplet.')]);
        }

        Storage::put("{$this->folder($upload)}/{$index}", $contents);

        return DB::transaction(function () use ($upload, $index): Upload {
            $upload = Upload::whereKey($upload->id)->lockForUpdate()->firstOrFail();
            $received = array_values(array_unique([...$upload->received, $index]));
            sort($received);
            $upload->update(['received' => $received]);

            return $upload;
        });
    }

    /** Recolle les morceaux, puis vérifie que le fichier est bien du type annoncé. */
    public function finish(Upload $upload, ?int $duration): Media
    {
        if (count($upload->received) !== $upload->chunks) {
            throw ValidationException::withMessages(['file' => __('L\'envoi n\'est pas terminé.')]);
        }

        // Une vidéo de deux gigaoctets se recolle en plusieurs dizaines de secondes sur un disque lent.
        set_time_limit(0);
        $workspace = new Workspace;

        try {
            for ($i = 0; $i < $upload->chunks; $i++) {
                $workspace->append('file', Storage::getDefaultDriver(), "{$this->folder($upload)}/{$i}");
            }

            // Le type vient du contenu du fichier, pas de son nom.
            $mime = (string) File::mimeType($workspace->path('file'));
            $extension = self::TYPES[$mime] ?? null;

            if ($extension === null) {
                Storage::deleteDirectory($this->folder($upload));
                $upload->delete();

                throw ValidationException::withMessages(['file' => __('Format refusé. Envoyez une vidéo MP4 ou WebM, ou un PDF.')]);
            }

            $path = "media/{$upload->id}.{$extension}";
            $workspace->store('file', Storage::getDefaultDriver(), $path);
            Storage::deleteDirectory($this->folder($upload));
        } finally {
            $workspace->clear();
        }

        $media = DB::transaction(function () use ($upload, $path, $extension, $mime, $duration): Media {
            $media = Media::create([
                'institution_id' => $upload->user->institution_id,
                'owner_id' => $upload->user_id,
                'kind' => $extension === 'pdf' ? 'document' : 'video',
                'title' => pathinfo($upload->name, PATHINFO_FILENAME),
                'path' => $path,
                'mime' => $mime,
                'size' => $upload->size,
                'duration_s' => $duration,
            ]);
            $upload->update(['media_id' => $media->id]);

            return $media;
        });
        PrepareStreaming::start($media);

        return $media;
    }

    private function folder(Upload $upload): string
    {
        return "uploads/{$upload->id}";
    }
}
