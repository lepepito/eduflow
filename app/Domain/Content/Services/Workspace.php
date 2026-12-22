<?php

namespace App\Domain\Content\Services;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Dossier de travail sur ce serveur, effacé à la fin.
 *
 * Les fichiers durables sont rangés ici ou dans un stockage objets compatible S3 (§9), selon FILESYSTEM_DISK.
 * Recoller un envoi ou lancer ffmpeg demande en revanche de vrais fichiers locaux.
 */
final class Workspace
{
    private readonly string $folder;

    public function __construct()
    {
        // Sur le même disque que les fichiers locaux : les ranger est un simple changement de nom.
        $this->folder = Storage::disk('local')->path('tmp/'.Str::uuid());
        File::ensureDirectoryExists($this->folder);
    }

    public static function isLocal(string $disk): bool
    {
        return config("filesystems.disks.{$disk}.driver") === 'local';
    }

    public function path(string $name = ''): string
    {
        return rtrim("{$this->folder}/{$name}", '/');
    }

    /** Chemin d'un fichier rangé : le sien s'il est sur ce serveur, sinon celui d'une copie. */
    public function read(string $disk, string $path): string
    {
        if (self::isLocal($disk)) {
            return Storage::disk($disk)->path($path);
        }

        $this->append('source', $disk, $path);

        return $this->path('source');
    }

    /** Ajoute un fichier rangé à la fin d'un fichier de travail. */
    public function append(string $name, string $disk, string $path): void
    {
        $source = Storage::disk($disk)->readStream($path);
        $target = fopen($this->path($name), 'ab');
        stream_copy_to_stream($source, $target);
        fclose($source);
        fclose($target);
    }

    /** Range un fichier de travail à sa place définitive. */
    public function store(string $name, string $disk, string $path): void
    {
        if (self::isLocal($disk)) {
            Storage::disk($disk)->makeDirectory(dirname($path));
            File::move($this->path($name), Storage::disk($disk)->path($path));

            return;
        }

        $source = fopen($this->path($name), 'rb');
        Storage::disk($disk)->writeStream($path, $source);

        if (is_resource($source)) {
            fclose($source);
        }
    }

    public function clear(): void
    {
        File::deleteDirectory($this->folder);
    }
}
