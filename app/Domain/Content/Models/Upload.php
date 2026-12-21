<?php

namespace App\Domain\Content\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Envoi par morceaux en cours : la liste des morceaux reçus permet de reprendre après une coupure (B2).
 *
 * @property string $id
 * @property string $name
 * @property string $mime
 * @property int $size
 * @property int $chunk_size
 * @property int $chunks
 * @property list<int> $received
 * @property int|null $media_id
 */
#[Unguarded]
class Upload extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return ['received' => 'array'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Media, $this> */
    public function media(): BelongsTo
    {
        return $this->belongsTo(Media::class);
    }
}
