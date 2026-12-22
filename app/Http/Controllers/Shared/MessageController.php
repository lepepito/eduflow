<?php

namespace App\Http\Controllers\Shared;

use App\Domain\Community\Actions\SendPrivateMessage;
use App\Domain\Community\Models\Conversation;
use App\Domain\Community\Models\PrivateMessage;
use App\Domain\Community\Services\Contacts;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** Messagerie privée (D5). */
class MessageController extends Controller
{
    private const PAGE = 60;

    public function index(Request $request, Contacts $contacts): Response|RedirectResponse
    {
        $user = $request->user();

        // « Écrire à » depuis une autre page : on ouvre la conversation si elle existe, sinon une feuille blanche.
        $recipient = $request->integer('to') ? $contacts->of($user)->findOrFail($request->integer('to')) : null;
        $known = $recipient === null ? null : Conversation::of($user)->of($recipient)->first();

        return $known === null ? $this->page($user, null, $recipient) : redirect()->route('messages.show', $known);
    }

    public function show(Request $request, Conversation $conversation): Response
    {
        $user = $this->participant($request, $conversation);
        $conversation->markReadBy($user);

        return $this->page($user, $conversation, null);
    }

    /** Premier message à une personne. */
    public function store(Request $request, Contacts $contacts, SendPrivateMessage $send): RedirectResponse
    {
        $data = $request->validate(['to' => ['required', 'integer'], 'body' => ['required', 'string', 'max:5000']]);
        $recipient = User::findOrFail($data['to']);
        abort_unless($contacts->canWrite($request->user(), $recipient), 403);
        $conversation = Conversation::between($request->user(), $recipient);
        $send($conversation, $request->user(), $data['body']);

        return redirect()->route('messages.show', $conversation);
    }

    public function reply(Request $request, Conversation $conversation, SendPrivateMessage $send): JsonResponse
    {
        $user = $this->participant($request, $conversation);
        // Un compte supprimé ne lit plus ses messages.
        abort_unless($conversation->otherThan($user)->is_active, 409, __('Cette personne n\'utilise plus EduFlow.'));

        return response()->json($this->message($send($conversation, $user, $request->validate(['body' => ['required', 'string', 'max:5000']])['body'])), 201);
    }

    /** La conversation est à l'écran : ce qui arrive est lu. Sert aussi de secours sans WebSocket. */
    public function read(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $this->participant($request, $conversation);
        $after = $request->integer('after');
        $conversation->markReadBy($user);

        return response()->json($conversation->messages()->where('id', '>', $after)->oldest('id')->limit(self::PAGE)->get()->map($this->message(...)));
    }

    public function contacts(Request $request, Contacts $contacts): JsonResponse
    {
        $words = $request->validate(['q' => ['nullable', 'string', 'max:100']])['q'] ?? '';

        return response()->json($contacts->of($request->user())
            ->when($words !== '', fn ($q) => $q->where('name', 'like', '%'.addcslashes($words, '%_\\').'%'))
            ->with('roles')
            ->orderBy('name')
            ->limit(20)
            ->get()
            ->map($this->person(...)));
    }

    private function page(User $user, ?Conversation $open, ?User $recipient): Response
    {
        return Inertia::render('messages/Index', [
            'conversations' => $this->conversations($user),
            'open' => $open === null ? null : [
                'id' => $open->id,
                'person' => $this->person($open->otherThan($user)),
                'can_reply' => $open->otherThan($user)->is_active,
                'messages' => $open->messages()->latest('id')->limit(self::PAGE)->get()->reverse()->values()->map($this->message(...)),
            ],
            'recipient' => $recipient === null ? null : $this->person($recipient),
        ]);
    }

    /** @return Collection<int, array<string, mixed>> */
    private function conversations(User $user): Collection
    {
        return Conversation::of($user)->whereNotNull('last_message_at')
            ->with('first.roles', 'second.roles', 'lastMessage')
            ->latest('last_message_at')
            ->limit(100)
            ->get()
            ->map(function (Conversation $c) use ($user): array {
                $last = $c->lastMessage;

                return [
                    'id' => $c->id,
                    'person' => $this->person($c->otherThan($user)),
                    'excerpt' => $last === null ? '' : Str::limit(Str::squish($last->body), 80),
                    'is_mine' => $last?->user_id === $user->id,
                    'at' => $c->last_message_at,
                    'is_unread' => $last !== null && $last->user_id !== $user->id && $last->id > $c->lastReadBy($user),
                ];
            });
    }

    private function participant(Request $request, Conversation $conversation): User
    {
        abort_unless($conversation->includes($request->user()), 404);

        return $request->user();
    }

    /** @return array{id: int, name: string, role: string} */
    private function person(User $user): array
    {
        return ['id' => $user->id, 'name' => $user->name, 'role' => $user->mainRole()->label()];
    }

    /** @return array<string, mixed> */
    private function message(PrivateMessage $message): array
    {
        return $message->only('id', 'conversation_id', 'user_id', 'body', 'created_at');
    }
}
