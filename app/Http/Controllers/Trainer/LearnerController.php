<?php

namespace App\Http\Controllers\Trainer;

use App\Domain\Catalog\Actions\CancelEnrollment;
use App\Domain\Catalog\Actions\EnrollLearner;
use App\Domain\Catalog\Actions\ImportEnrollments;
use App\Domain\Catalog\Enums\EnrollmentStatus;
use App\Domain\Catalog\Models\AccessCode;
use App\Domain\Catalog\Models\Course;
use App\Domain\Catalog\Models\Enrollment;
use App\Domain\Catalog\Models\Group;
use App\Domain\Community\Models\Announcement;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Notifications\AppNotice;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Apprenants d'un cours. Un formateur ne voit et n'inscrit que dans ses propres groupes (§6). */
class LearnerController extends Controller
{
    public function index(Request $request, Course $course): Response
    {
        $user = $request->user();

        return Inertia::render('teach/Learners', [
            'course' => CourseController::header($course),
            'groups' => $course->groups()->where('trainer_id', $user->id)->withCount('enrollments')->orderBy('name')->get(['id', 'name', 'course_id']),
            'learners' => $course->enrollments()->visibleTo($user)
                ->where('status', '!=', EnrollmentStatus::Cancelled)
                ->with('user:id,name,email,registration_number', 'group:id,name')
                ->get()
                ->sortBy('user.name', SORT_NATURAL | SORT_FLAG_CASE)
                ->values()
                ->map(fn (Enrollment $e) => [
                    'id' => $e->id,
                    'user_id' => $e->user_id,
                    ...$e->user->only('name', 'email', 'registration_number'),
                    'group' => $e->group->only('id', 'name'),
                    'status' => $e->status,
                    'percent' => $e->progress_percent,
                    'last_activity_at' => $e->last_activity_at,
                ]),
            'codes' => $course->accessCodes()->with('group:id,name')
                ->whereHas('group', fn ($q) => $q->where('trainer_id', $user->id))
                ->latest()
                ->get()
                ->map(fn (AccessCode $code) => [
                    ...$code->only('id', 'code', 'quota', 'used_count', 'expires_at'),
                    'group' => $code->group->name,
                    'is_usable' => $code->isUsable(),
                ]),
            'seats_left' => $course->seatsLeft(),
            'announcements' => Announcement::where('course_id', $course->id)->where('author_id', $user->id)->with('group:id,name')->latest()->limit(5)->get()
                ->map(fn (Announcement $a) => [...$a->only('id', 'title', 'created_at'), 'group' => $a->group?->name]),
            'can_reach_all' => $user->can('update', $course),
        ]);
    }

    public function store(Request $request, Course $course, EnrollLearner $enroll): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email'], 'group_id' => ['required', 'integer']]);
        $group = $this->ownGroup($request->user(), $course, $data['group_id']);
        $learner = User::where('email', Str::lower($data['email']))->where('institution_id', $course->institution_id)->first();

        if ($learner === null || ! $learner->hasRole(Role::Learner)) {
            throw ValidationException::withMessages(['email' => __('Aucun apprenant de l\'établissement n\'a cette adresse. Pour créer des comptes, importez un fichier CSV.')]);
        }

        $enrollment = $enroll($learner, $course, group: $group);
        $this->toast($enrollment->status === EnrollmentStatus::Waitlisted
            ? __('Le cours est complet : :name est en liste d\'attente.', ['name' => $learner->name])
            : __(':name est inscrit.', ['name' => $learner->name]));

        return back();
    }

    public function import(Request $request, Course $course, ImportEnrollments $import): RedirectResponse
    {
        $data = $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:1024'], 'group_id' => ['required', 'integer']]);
        $group = $this->ownGroup($request->user(), $course, (int) $data['group_id']);
        Inertia::flash('import', $import($course, $group, (string) $request->file('file')->get()));

        return back();
    }

    public function move(Request $request, Course $course, Enrollment $enrollment): RedirectResponse
    {
        $this->ownEnrollment($request->user(), $course, $enrollment);
        $enrollment->update(['group_id' => $this->ownGroup($request->user(), $course, (int) $request->validate(['group_id' => ['required', 'integer']])['group_id'])->id]);

        return back();
    }

    public function destroy(Request $request, Course $course, Enrollment $enrollment, CancelEnrollment $cancel): RedirectResponse
    {
        $this->ownEnrollment($request->user(), $course, $enrollment);
        $cancel($enrollment);

        return back();
    }

    /** Rappel envoyé à un apprenant inactif (E4). */
    public function nudge(Request $request, Course $course, Enrollment $enrollment): RedirectResponse
    {
        $this->ownEnrollment($request->user(), $course, $enrollment);
        $enrollment->user->notify(new AppNotice(
            title: ':name vous attend dans « :course »',
            body: 'Vous en êtes à :percent %. Reprenez là où vous vous étiez arrêté.',
            url: route('learn.courses.show', $course),
            icon: 'course',
            params: ['name' => $request->user()->name, 'course' => $course->title, 'percent' => $enrollment->progress_percent],
        ));
        $this->toast(__('Rappel envoyé à :name.', ['name' => $enrollment->user->name]));

        return back();
    }

    public function storeGroup(Request $request, Course $course): RedirectResponse
    {
        $course->groups()->create([
            ...$request->validate(['name' => ['required', 'string', 'max:100', Rule::unique('groups')->where('course_id', $course->id)]]),
            'trainer_id' => $request->user()->id,
        ]);

        return back();
    }

    public function storeCode(Request $request, Course $course): RedirectResponse
    {
        $data = $request->validate([
            'group_id' => ['required', 'integer'],
            'quota' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'expires_at' => ['nullable', 'date', 'after:now'],
        ]);
        $this->ownGroup($request->user(), $course, $data['group_id']);

        // Sans 0, O, 1 ni I : un code se recopie souvent depuis un tableau.
        $code = collect(range(1, 8))->map(fn () => '23456789ABCDEFGHJKLMNPQRSTUVWXYZ'[random_int(0, 31)])->implode('');
        $course->accessCodes()->create([...$data, 'code' => $code]);

        return back();
    }

    public function destroyCode(Request $request, Course $course, AccessCode $code): RedirectResponse
    {
        abort_unless($code->course_id === $course->id && $code->group?->trainer_id === $request->user()->id, 404);
        $code->delete();

        return back();
    }

    private function ownGroup(User $trainer, Course $course, int $id): Group
    {
        return $course->groups()->where('trainer_id', $trainer->id)->findOrFail($id);
    }

    private function ownEnrollment(User $trainer, Course $course, Enrollment $enrollment): void
    {
        abort_unless($enrollment->course_id === $course->id && $enrollment->group?->trainer_id === $trainer->id, 404);
    }

    private function toast(string $message): void
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);
    }
}
