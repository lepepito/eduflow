<?php

namespace App\Http\Controllers\Shared;

use App\Domain\Content\Models\Media;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class MediaController extends Controller
{
    private const SLICE_BYTES = 2 * 1024 * 1024;

    /**
     * Sert un fichier par une URL signée à durée limitée, réservée à l'utilisateur qui l'a reçue.
     * La réponse accepte les requêtes partielles : le lecteur vidéo démarre et se déplace sans tout charger.
     */
    public function show(Request $request, Media $media): BinaryFileResponse
    {
        abort_unless($request->user()->id === (int) $request->query('user'), 403);
        $this->shortenRange($request);

        return response()->file(Storage::disk($media->disk)->path($media->path), [
            'Content-Type' => $media->mime,
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    /**
     * Envoie au plus 2 Mo à la fois : le lecteur demande la suite quand il en a besoin. Sans cela, une vidéo
     * en pause garderait la connexion ouverte, et `php artisan serve` n'a qu'un seul processus.
     */
    private function shortenRange(Request $request): void
    {
        if (preg_match('/^bytes=(\d+)-(\d*)$/', (string) $request->header('Range'), $range) === 1) {
            $last = (int) $range[1] + self::SLICE_BYTES - 1;
            $end = $range[2] === '' ? $last : min((int) $range[2], $last);
            $request->headers->set('Range', "bytes={$range[1]}-{$end}");
        }
    }

    /** Image d'une leçon : adresse stable, lisible par tout membre de l'établissement. */
    public function image(Media $media): BinaryFileResponse
    {
        abort_unless($media->kind === 'image', 404);

        return response()->file(Storage::disk($media->disk)->path($media->path), [
            'Content-Type' => $media->mime,
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }
}
