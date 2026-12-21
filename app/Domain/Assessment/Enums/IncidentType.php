<?php

namespace App\Domain\Assessment\Enums;

/** Incidents journalisés en mode sécurisé (C5). */
enum IncidentType: string
{
    case TabHidden = 'tab_hidden';
    case WindowBlur = 'window_blur';
    case FullscreenExit = 'fullscreen_exit';
    case Copy = 'copy';
    case Paste = 'paste';
    case ContextMenu = 'context_menu';
    case Offline = 'offline';
    case LateSync = 'late_sync';

    public function label(): string
    {
        return match ($this) {
            self::TabHidden => 'Onglet quitté',
            self::WindowBlur => 'Perte de focus',
            self::FullscreenExit => 'Sortie du plein écran',
            self::Copy => 'Tentative de copie',
            self::Paste => 'Tentative de collage',
            self::ContextMenu => 'Clic droit',
            self::Offline => 'Coupure réseau',
            self::LateSync => 'Réponses reçues après l\'échéance',
        };
    }
}
