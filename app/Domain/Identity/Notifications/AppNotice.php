<?php

namespace App\Domain\Identity\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Notification affichée dans la cloche de l'interface.
 * Le titre et le texte sont des clés de traduction : l'interface les traduit dans la langue
 * que la personne utilise quand elle ouvre la cloche, pas celle du jour de l'envoi.
 */
class AppNotice extends Notification
{
    use Queueable;

    /** @param array<string, string|int|float> $params */
    public function __construct(
        public readonly string $title,
        public readonly string $body,
        public readonly ?string $url = null,
        public readonly string $icon = 'info',
        public readonly array $params = [],
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return ['title' => $this->title, 'body' => $this->body, 'params' => $this->params, 'url' => $this->url, 'icon' => $this->icon];
    }
}
