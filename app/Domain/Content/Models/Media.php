<?php

namespace App\Domain\Content\Models;

use App\Domain\Catalog\Models\Lesson;
use App\Domain\Content\Enums\License;
use App\Domain\Content\Enums\StreamingStatus;
use App\Domain\Content\Services\Workspace;
use App\Models\User;
use App\Support\Tenancy\BelongsToInstitution;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/**
 * Fichier téléversé : vidéo, document, image ou dépôt d'un candidat.
 *
 * @property int $id
 * @property int $owner_id
 * @property string $kind
 * @property string $title
 * @property string $disk
 * @property string $path
 * @property string $mime
 * @property int $size
 * @property int|null $duration_s
 * @property bool $is_protected Lecture en ligne seulement, sans téléchargement (B3).
 * @property StreamingStatus|null $streaming
 * @property int $streaming_percent
 * @property list<array{height: int, width: int, bandwidth: int, average: int}>|null $renditions
 * @property License $license
 * @property string|null $credit
 * @property bool $is_shared Proposé aux autres formateurs de l'établissement (B5).
 * @property string|null $captions Sous-titres au format WebVTT.
 */
#[Unguarded]
class Media extends Model
{
    use BelongsToInstitution;

    protected $table = 'media';

    protected static function booted(): void
    {
        // Chaque fichier retient son disque : on peut passer au stockage objets sans déplacer les anciens.
        static::creating(fn (self $media) => $media->disk ??= Storage::getDefaultDriver());

        static::deleted(function (self $media): void {
            Storage::disk($media->disk)->delete($media->path);
            Storage::disk($media->disk)->deleteDirectory($media->streamFolder());
        });
    }

    protected function casts(): array
    {
        return [
            'is_protected' => 'boolean',
            'is_shared' => 'boolean',
            'streaming' => StreamingStatus::class,
            'renditions' => 'array',
            'license' => License::class,
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return HasMany<Lesson, $this> */
    public function lessons(): HasMany
    {
        return $this->hasMany(Lesson::class);
    }

    /** Ressources qu'un formateur peut mettre dans ses leçons : les siennes et celles que ses collègues partagent (B5). */
    #[Scope]
    protected function usableBy(Builder $query, User $trainer): void
    {
        $query->whereIn('kind', ['video', 'document'])
            ->where(fn (Builder $q) => $q->where('owner_id', $trainer->id)->orWhere('is_shared', true));
    }

    /** @return HasMany<VideoChapter, $this> */
    public function chapters(): HasMany
    {
        return $this->hasMany(VideoChapter::class)->orderBy('at_seconds');
    }

    /** URL signée à durée limitée, propre à l'utilisateur qui la reçoit (§9). */
    public function signedUrl(User $for, int $minutes = 180, bool $download = false): string
    {
        return URL::temporarySignedRoute('media.show', now()->addMinutes($minutes), [
            'media' => $this->id,
            'user' => $for->id,
            ...($download ? ['download' => 1] : []),
        ]);
    }

    /**
     * Adresse directe chez le stockage objets, signée par lui et valable trois heures (§9).
     * Null si le fichier est sur ce serveur : c'est alors l'application qui le sert.
     */
    public function directUrl(?string $path = null, ?string $downloadAs = null): ?string
    {
        if (Workspace::isLocal($this->disk)) {
            return null;
        }

        return Storage::disk($this->disk)->temporaryUrl($path ?? $this->path, now()->addMinutes(180), [
            'ResponseContentType' => $path === null ? $this->mime : 'video/mp4',
            ...($downloadAs === null ? [] : ['ResponseContentDisposition' => "attachment; filename=\"{$downloadAs}\""]),
        ]);
    }

    /** Un document protégé se lit en ligne, avec le nom de la personne en filigrane (B3). */
    public function isReadOnline(): bool
    {
        return $this->kind === 'document' && $this->is_protected;
    }

    /** @return list<string>|null Lignes du filigrane, propres à chaque lecteur. */
    public function watermark(User $for): ?array
    {
        return $this->isReadOnline() ? [$for->name, $for->registration_number ?? $for->email] : null;
    }

    /** Adresse de la liste des qualités, signée elle aussi, ou null tant qu'elles ne sont pas prêtes (B2). */
    public function streamUrl(User $for): ?string
    {
        return $this->streaming === StreamingStatus::Ready ? $this->signedStreamUrl('master', $for) : null;
    }

    /** @param string $file « master », une liste « 360p.m3u8 » ou une vidéo « 360p.mp4 » */
    public function signedStreamUrl(string $file, User $for): string
    {
        return URL::temporarySignedRoute('media.stream', now()->addMinutes(180), [
            'media' => $this->id,
            'file' => $file,
            'user' => $for->id,
        ]);
    }

    public function streamFolder(): string
    {
        return "streams/{$this->id}";
    }
}
