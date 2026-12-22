<?php

namespace App\Http\Controllers\Manager;

use App\Domain\Assessment\Enums\EvaluationKind;
use App\Domain\Assessment\Enums\EvaluationStatus;
use App\Domain\Assessment\Models\Evaluation;
use App\Domain\Assessment\Models\ExamRoom;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Models\ActivityLog;
use App\Domain\Identity\Notifications\AppNotice;
use App\Http\Controllers\Controller;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Planification des examens : fenêtre de temps, salles et surveillants (C3, C6). */
class ExamController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('manage/Exams', [
            'exams' => Evaluation::where('kind', EvaluationKind::Exam)
                ->where('status', EvaluationStatus::Ready)
                ->with(['course' => fn ($q) => $q->withCount(['enrollments' => fn ($e) => $e->active()]), 'rooms.proctor:id,name'])
                ->withCount('attempts')
                ->orderByRaw('opens_at is not null, opens_at desc')
                ->get()
                ->map(fn (Evaluation $e) => [
                    ...$e->only('id', 'title', 'opens_at', 'closes_at', 'duration_min', 'secure_mode', 'attempts_count'),
                    'window' => $e->opens_at === null ? 'unscheduled' : $e->window(),
                    'course' => $e->course->only('title', 'cover'),
                    'learners' => $e->course->enrollments_count,
                    'rooms' => $e->rooms->map(fn (ExamRoom $room) => [...$room->only('id', 'name', 'capacity', 'proctor_id'), 'proctor' => $room->proctor?->name]),
                ]),
            'proctors' => $this->staff()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function schedule(Request $request, Evaluation $evaluation): RedirectResponse
    {
        abort_unless($evaluation->isExam(), 404);
        $staff = $this->staff()->pluck('id');

        $data = $request->validate([
            'opens_at' => ['required', 'date'],
            'closes_at' => ['required', 'date', 'after:opens_at'],
            'rooms' => ['required', 'array', 'min:1', 'max:30'],
            'rooms.*.id' => ['nullable', 'integer'],
            'rooms.*.name' => ['required', 'string', 'max:100', 'distinct'],
            'rooms.*.capacity' => ['required', 'integer', 'min:1', 'max:1000'],
            'rooms.*.proctor_id' => ['required', Rule::in($staff)],
        ]);
        [$opensAt, $closesAt] = [CarbonImmutable::parse($data['opens_at'])->utc(), CarbonImmutable::parse($data['closes_at'])->utc()];

        // La fenêtre d'une épreuve commencée ne se raccourcit pas : les échéances des copies sont déjà fixées.
        if ($evaluation->attempts()->exists()) {
            throw ValidationException::withMessages(['opens_at' => __('Des candidats composent déjà. Utilisez le temps additionnel de la salle.')]);
        }

        $this->assertProctorsAreFree($evaluation, collect($data['rooms'])->pluck('proctor_id'), $opensAt, $closesAt);

        DB::transaction(function () use ($evaluation, $data, $opensAt, $closesAt): void {
            $evaluation->update(['opens_at' => $opensAt, 'closes_at' => $closesAt]);
            $kept = collect($data['rooms'])->map(fn (array $room) => $evaluation->rooms()->updateOrCreate(
                ['id' => $room['id'] ?? null],
                ['name' => $room['name'], 'capacity' => $room['capacity'], 'proctor_id' => $room['proctor_id']],
            )->id);
            $evaluation->rooms()->whereNotIn('id', $kept)->delete();
            ActivityLog::record('exam.scheduled', $evaluation, ['opens_at' => $opensAt->toIso8601String(), 'rooms' => $kept->count()]);
        });

        $this->notifyLearners($evaluation, $opensAt);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Épreuve planifiée. Les inscrits et les surveillants la voient déjà.')]);

        return back();
    }

    /**
     * Ceux qui peuvent surveiller : les surveillants et les formateurs de l'établissement.
     *
     * @return Builder<User>
     */
    private function staff(): Builder
    {
        return User::role([Role::Proctor, Role::Trainer])
            ->where('institution_id', auth()->user()->institution_id)
            ->where('is_active', true);
    }

    /**
     * Un surveillant ne peut pas être dans deux épreuves en même temps.
     *
     * @param  Collection<int, int>  $proctors
     */
    private function assertProctorsAreFree(Evaluation $evaluation, Collection $proctors, CarbonImmutable $opensAt, CarbonImmutable $closesAt): void
    {
        $busy = ExamRoom::whereIn('proctor_id', $proctors)
            ->where('evaluation_id', '!=', $evaluation->id)
            ->whereHas('evaluation', fn ($q) => $q->where('opens_at', '<', $closesAt)->where('closes_at', '>', $opensAt))
            ->with('proctor:id,name', 'evaluation:id,title,course_id')
            ->first();

        if ($busy !== null) {
            throw ValidationException::withMessages(['rooms' => __(':name surveille déjà « :exam » à cette heure.', ['name' => $busy->proctor->name, 'exam' => $busy->evaluation->title])]);
        }
    }

    private function notifyLearners(Evaluation $evaluation, CarbonImmutable $opensAt): void
    {
        $learners = User::whereIn('id', $evaluation->course->enrollments()->active()->pluck('user_id'))->get();

        Notification::send($learners, new AppNotice(
            title: 'Examen planifié : :title',
            body: 'Ouverture : :date.',
            url: route('learn.evaluations.show', $evaluation),
            icon: 'exam',
            params: ['title' => $evaluation->title, 'date' => $opensAt->toIso8601String()],
        ));
    }
}
