<?php

namespace App\Http\Controllers\Shared;

use App\Domain\Catalog\Models\Course;
use App\Domain\Community\Events\ThreadChanged;
use App\Domain\Community\Models\ForumPost;
use App\Domain\Community\Models\ForumThread;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Notifications\AppNotice;
use App\Domain\Learning\Events\ProgressMade;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Inertia;
use Inertia\Response;

/** Forum d'un cours : fils, réponses, votes, solution et modération (D4). */
class ForumController extends Controller
{
    public function index(Request $request, Course $course): Response
    {
        $this->authorizeMember($request->user(), $course);

        return Inertia::render('forum/Index', [
            'course' => $course->only('title', 'slug', 'code', 'cover'),
            'threads' => $course->threads()
                ->with('user:id,name')
                ->withCount('posts')
                ->orderByDesc('is_pinned')
                ->orderByDesc('last_post_at')
                ->get()
                ->map(fn (ForumThread $thread) => [
                    ...$thread->only('id', 'title', 'is_pinned', 'is_locked', 'last_post_at'),
                    'author' => $thread->user->name,
                    'replies' => max(0, $thread->posts_count - 1),
                    'is_solved' => $thread->solution_post_id !== null,
                ]),
            'isLearner' => $request->user()->isEnrolledIn($course),
            'isOwner' => $request->user()->can('update', $course),
        ]);
    }

    public function show(Request $request, Course $course, ForumThread $thread): Response
    {
        $user = $request->user();
        $this->authorizeMember($user, $course, $thread);
        $canModerate = $this->canModerate($user, $course);
        $voted = DB::table('forum_votes')->where('user_id', $user->id)
            ->whereIn('post_id', $thread->posts()->pluck('id'))
            ->pluck('post_id')
            ->all();

        return Inertia::render('forum/Thread', [
            'course' => $course->only('title', 'slug', 'code', 'cover'),
            'thread' => $thread->only('id', 'title', 'is_pinned', 'is_locked', 'solution_post_id'),
            'posts' => $thread->posts()->with('user:id,name', 'user.roles:id,name')->orderBy('id')->get()
                ->map(fn (ForumPost $post) => [
                    ...$post->only('id', 'votes_count', 'created_at'),
                    // Un message masqué reste à sa place, mais son texte n'est lu que par les modérateurs.
                    'body' => $post->hidden_at === null || $canModerate ? $post->body : null,
                    'is_hidden' => $post->hidden_at !== null,
                    'author' => $post->user->name,
                    'author_role' => $post->user->mainRole() === Role::Learner ? null : $post->user->mainRole()->label(),
                    'is_mine' => $post->user_id === $user->id,
                    'has_voted' => in_array($post->id, $voted, true),
                ]),
            'can' => [
                'moderate' => $canModerate,
                'solve' => $canModerate || $thread->user_id === $user->id,
            ],
        ]);
    }

    public function store(Request $request, Course $course): RedirectResponse
    {
        $this->authorizeMember($request->user(), $course);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:5000'],
        ]);

        $thread = DB::transaction(function () use ($course, $request, $data): ForumThread {
            $thread = $course->threads()->create(['user_id' => $request->user()->id, 'title' => $data['title'], 'last_post_at' => now()]);
            $post = $thread->posts()->create(['user_id' => $request->user()->id, 'body' => $data['body']]);
            $this->notifyReaders($course, $thread, $post, $request->user());

            return $thread;
        });

        return redirect()->route('forum.show', [$course, $thread]);
    }

    public function reply(Request $request, Course $course, ForumThread $thread): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeMember($user, $course, $thread);
        abort_if($thread->is_locked && ! $this->canModerate($user, $course), 403);

        $post = $thread->posts()->create([
            'user_id' => $user->id,
            ...$request->validate(['body' => ['required', 'string', 'max:5000']]),
        ]);
        $thread->update(['last_post_at' => now()]);
        $this->notifyReaders($course, $thread, $post, $user);
        ThreadChanged::dispatch($thread);

        return back();
    }

    public function vote(Request $request, Course $course, ForumThread $thread, ForumPost $post): RedirectResponse
    {
        $this->authorizeMember($request->user(), $course, $thread);
        abort_unless($post->thread_id === $thread->id && $post->user_id !== $request->user()->id, 403);

        $change = $post->voters()->toggle($request->user());
        $post->increment('votes_count', $change['attached'] === [] ? -1 : 1);
        ThreadChanged::dispatch($thread);

        return back();
    }

    public function solution(Request $request, Course $course, ForumThread $thread, ForumPost $post): RedirectResponse
    {
        abort_unless($thread->user_id === $request->user()->id || $this->canModerate($request->user(), $course), 403);
        abort_unless($thread->course_id === $course->id && $post->thread_id === $thread->id, 404);

        $thread->update(['solution_post_id' => $thread->solution_post_id === $post->id ? null : $post->id]);
        ProgressMade::dispatch($post->user, $course);
        ThreadChanged::dispatch($thread);

        return back();
    }

    public function moderate(Request $request, Course $course, ForumThread $thread): RedirectResponse
    {
        abort_unless($this->canModerate($request->user(), $course) && $thread->course_id === $course->id, 403);
        $thread->update($request->validate(['is_pinned' => ['sometimes', 'boolean'], 'is_locked' => ['sometimes', 'boolean']]));
        ThreadChanged::dispatch($thread);

        return back();
    }

    public function hide(Request $request, Course $course, ForumThread $thread, ForumPost $post): RedirectResponse
    {
        abort_unless($this->canModerate($request->user(), $course) && $thread->course_id === $course->id && $post->thread_id === $thread->id, 403);
        $post->update(['hidden_at' => $post->hidden_at === null ? now() : null]);
        ThreadChanged::dispatch($thread);

        return back();
    }

    private function authorizeMember(User $user, Course $course, ?ForumThread $thread = null): void
    {
        abort_unless($user->can('discuss', $course), 404);
        abort_if($thread !== null && $thread->course_id !== $course->id, 404);
    }

    private function canModerate(User $user, Course $course): bool
    {
        return $user->can('moderate', $course);
    }

    /** L'auteur du fil, et les membres du cours mentionnés par @Prénom Nom. */
    private function notifyReaders(Course $course, ForumThread $thread, ForumPost $post, User $author): void
    {
        $mentioned = str_contains($post->body, '@')
            ? $this->members($course)->filter(fn (User $u) => $u->id !== $author->id && str_contains($post->body, "@{$u->name}"))
            : collect();
        $notice = fn (string $title) => new AppNotice(
            title: $title,
            body: $thread->title,
            url: route('forum.show', [$course, $thread]),
            icon: 'forum',
            params: ['name' => $author->name],
        );

        Notification::send($mentioned, $notice(':name vous a mentionné dans le forum'));

        if ($thread->user_id !== $author->id && ! $mentioned->contains('id', $thread->user_id)) {
            $thread->user->notify($notice(':name a répondu dans le forum'));
        }
    }

    /** @return Collection<int, User> */
    private function members(Course $course): Collection
    {
        return User::whereIn('id', $course->enrollments()->active()->select('user_id'))
            ->orWhereIn('id', $course->groups()->select('trainer_id'))
            ->orWhere('id', $course->owner_id)
            ->get(['id', 'name']);
    }
}
