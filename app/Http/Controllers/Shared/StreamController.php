<?php

namespace App\Http\Controllers\Shared;

use App\Domain\Content\Enums\StreamingStatus;
use App\Domain\Content\Models\Media;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Diffusion adaptative HLS (B2). Les listes sont écrites à la demande : chaque adresse qu'elles
 * contiennent est signée pour la personne qui regarde, et pour trois heures (§9). Les images viennent
 * de ce serveur, ou directement du stockage objets.
 */
class StreamController extends Controller
{
    public function __invoke(Request $request, Media $media, string $file): Response
    {
        $user = $request->user();
        abort_unless($user->id === (int) $request->query('user'), 403);
        abort_unless($media->streaming === StreamingStatus::Ready, 404);

        if ($file === 'master') {
            return $this->playlist($this->master($media, $user));
        }

        $path = "{$media->streamFolder()}/{$file}";
        abort_unless(Storage::disk($media->disk)->exists($path), 404);

        if (str_ends_with($file, '.mp4')) {
            return response()->file(Storage::disk($media->disk)->path($path), ['Content-Type' => 'video/mp4', 'Cache-Control' => 'max-age=3600'])->setPrivate();
        }

        $video = str_replace('.m3u8', '.mp4', $file);
        $address = $media->directUrl("{$media->streamFolder()}/{$video}") ?? $media->signedStreamUrl($video, $user);

        return $this->playlist(str_replace($video, $address, (string) Storage::disk($media->disk)->get($path)));
    }

    /** La liste des qualités : le lecteur choisit selon le débit mesuré et la taille de l'image. */
    private function master(Media $media, User $user): string
    {
        $lines = ['#EXTM3U', '#EXT-X-VERSION:7', '#EXT-X-INDEPENDENT-SEGMENTS'];

        foreach ($media->renditions ?? [] as $rendition) {
            $lines[] = "#EXT-X-STREAM-INF:BANDWIDTH={$rendition['bandwidth']},AVERAGE-BANDWIDTH={$rendition['average']},RESOLUTION={$rendition['width']}x{$rendition['height']}";
            $lines[] = $media->signedStreamUrl("{$rendition['height']}p.m3u8", $user);
        }

        return implode("\n", $lines)."\n";
    }

    private function playlist(string $content): Response
    {
        return response($content, headers: ['Content-Type' => 'application/vnd.apple.mpegurl', 'Cache-Control' => 'private, max-age=3600']);
    }
}
