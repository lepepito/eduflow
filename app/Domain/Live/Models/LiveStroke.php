<?php

namespace App\Domain\Live\Models;

use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;

/**
 * Un trait de craie ou un texte du tableau partagé. L'identifiant est choisi par le navigateur :
 * un même trait envoyé deux fois n'est gardé qu'une fois.
 *
 * @property string $id
 * @property int $user_id
 * @property int $room
 * @property array<string, mixed> $shape
 */
#[Unguarded]
class LiveStroke extends Model
{
    public const UPDATED_AT = null;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected function casts(): array
    {
        return ['shape' => 'array'];
    }
}
