<?php

namespace App\Domain\Content\Enums;

/** Préparation d'une vidéo en plusieurs qualités (B2). */
enum StreamingStatus: string
{
    case Pending = 'pending';
    case Ready = 'ready';
    case Failed = 'failed';
}
