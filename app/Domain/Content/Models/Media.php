<?php

namespace App\Domain\Content\Models;

use App\Models\User;
use App\Support\Tenancy\BelongsToInstitution;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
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
 * @property bool $is_protected
 * @property string|null $captions Sous-titres au format WebVTT.
 */
#[Unguarded]
class Media extends Model
{
    use BelongsToInstitution;

    protected $table = 'media';

    protected static function booted(): void
    {
        static::deleted(fn (self $media) => Storage::disk($media->disk)->delete($media->path));
    }

    protected function casts(): array
    {
        return ['is_protected' => 'boolean'];
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return HasMany<VideoChapter, $this> */
    public function chapters(): HasMany
    {
        return $this->hasMany(VideoChapter::class)->orderBy('at_seconds');
    }

    /** URL signée à durée limitée, propre à l'utilisateur qui la reçoit (§9). */
    public function signedUrl(User $for, int $minutes = 180): string
    {
        return URL::temporarySignedRoute('media.show', now()->addMinutes($minutes), [
            'media' => $this->id,
            'user' => $for->id,
        ]);
    }
}
