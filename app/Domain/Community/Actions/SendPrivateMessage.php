<?php

namespace App\Domain\Community\Actions;

use App\Domain\Community\Events\PrivateMessagePosted;
use App\Domain\Community\Models\Conversation;
use App\Domain\Community\Models\PrivateMessage;
use App\Models\User;

final class SendPrivateMessage
{
    public function __invoke(Conversation $conversation, User $author, string $body): PrivateMessage
    {
        $message = $conversation->messages()->create(['user_id' => $author->id, 'body' => $body]);
        $conversation->update(['last_message_at' => $message->created_at]);
        // Écrire, c'est avoir lu ce qui précède.
        $conversation->markReadBy($author);
        PrivateMessagePosted::dispatch($message, $conversation->otherThan($author)->id);

        return $message;
    }
}
