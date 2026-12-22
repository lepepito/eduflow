<?php

namespace App\Http\Controllers\Shared;

use App\Domain\Content\Models\Media;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

class MediaController extends Controller
{
    private const SLICE_BYTES = 2 * 1024 * 1024;

    /**
     * Sert un fichier par une URL signée à durée limitée, réservée à l'utilisateur qui l'a reçue.
     * La réponse accepte les requêtes partielles : le lecteur vidéo démarre et se déplace sans tout charger.
     * Un fichier du stockage objets n'est pas servi d'ici : le navigateur est envoyé à son adresse directe.
     */
    public function show(Request $request, Media $media): Response
    {
        abort_unless($request->user()->id === (int) $request->query('user'), 403);

        if ($media->isReadOnline()) {
            // Un document protégé n'est donné qu'au lecteur de la page. Son adresse, ouverte dans un onglet, est refusée.
            abort_unless($request->header('Sec-Fetch-Dest', 'empty') === 'empty', 403);

            // Même au stockage objets, il passe par l'application : une adresse directe se copierait.
            return $media->directUrl() === null
                ? $this->file($media, 'no-store')
                : Storage::disk($media->disk)->response($media->path, headers: ['Content-Type' => $media->mime, 'Cache-Control' => 'private, no-store']);
        }

        $name = Str::slug($media->title).'.'.pathinfo($media->path, PATHINFO_EXTENSION);
        $isDownload = $request->boolean('download');

        if ($url = $media->directUrl(downloadAs: $isDownload ? $name : null)) {
            return redirect()->away($url);
        }

        if ($isDownload) {
            return response()->download(Storage::disk($media->disk)->path($media->path), $name);
        }

        $this->shortenRange($request);

        return $this->file($media, 'max-age=3600');
    }

    /** Laravel marque ses fichiers « public » : ceux-ci ne doivent être gardés que par le navigateur de la personne. */
    private function file(Media $media, string $cache): BinaryFileResponse
    {
        return response()->file(Storage::disk($media->disk)->path($media->path), ['Content-Type' => $media->mime, 'Cache-Control' => $cache])->setPrivate();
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
    public function image(Media $media): Response
    {
        abort_unless($media->kind === 'image', 404);
        $url = $media->directUrl();

        return $url === null ? $this->file($media, 'max-age=86400') : redirect()->away($url);
    }
}
