<?php

namespace App\Http\Controllers\Trainer;

use App\Domain\Catalog\Models\Course;
use App\Domain\Catalog\Models\Group;
use App\Domain\Identity\Models\ActivityLog;
use App\Domain\Identity\Notifications\AppNotice;
use App\Domain\Live\Models\LiveSession;
use App\Domain\Live\Services\AttendanceSheet;
use App\Http\Controllers\Controller;
use App\Http\Presenters\LivePresenter;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Planification des classes en direct et feuilles de présence (D2, D3). */
class LiveController extends Controller
{
    public function index(Request $request, Course $course): Response
    {
        $user = $request->user();

        return Inertia::render('teach/Live', [
            'course' => CourseController::header($course),
            'groups' => $this->groups($user, $course)->map->only('id', 'name'),
            'sessions' => LiveSession::where('course_id', $course->id)
                // L'auteur du cours voit toutes les classes, un collègue seulement les siennes.
                ->when($course->owner_id !== $user->id, fn ($q) => $q->where('host_id', $user->id))
                ->with('group:id,name', 'host:id,name', 'course:id,title,slug,cover')
                ->withCount('attendances')
                ->latest('starts_at')
                ->get()
                ->map(fn (LiveSession $session) => [
                    ...LivePresenter::summary($session),
                    'description' => $session->description,
                    'group_id' => $session->group_id,
                    'attendances' => $session->attendances_count,
                    'is_mine' => $session->host_id === $user->id,
                ]),
        ]);
    }

    public function store(Request $request, Course $course): RedirectResponse
    {
        $session = LiveSession::create([
            ...$this->validated($request, $course),
            'course_id' => $course->id,
            'host_id' => $request->user()->id,
        ]);
        $this->announce($session, 'Nouvelle classe en direct : :title');
        ActivityLog::record('live.scheduled', $session->course, ['title' => $session->title]);
        $this->toast(__('Classe planifiée. Les apprenants sont prévenus.'));

        return back();
    }

    public function update(Request $request, LiveSession $session): RedirectResponse
    {
        abort_unless($session->state() === 'scheduled', 409);
        $before = $session->starts_at;
        $session->update([...$this->validated($request, $session->course), 'reminded_at' => null]);

        if (! $session->starts_at->equalTo($before)) {
            $this->announce($session, 'La classe « :title » change d\'heure');
        }

        $this->toast(__('Classe modifiée.'));

        return back();
    }

    public function destroy(LiveSession $session): RedirectResponse
    {
        abort_if($session->opened_at !== null, 409);
        $this->announce($session, 'La classe « :title » est annulée');
        $session->delete();

        return back();
    }

    public function attendance(LiveSession $session, AttendanceSheet $sheet): Response
    {
        return Inertia::render('teach/Attendance', [
            'session' => LivePresenter::summary($session->load('group:id,name', 'host:id,name', 'course:id,title,slug,cover')),
            'minutes' => (int) round($sheet->length($session) / 60),
            'threshold' => (int) (AttendanceSheet::PRESENT_FROM * 100),
            'rows' => $sheet->rows($session),
        ]);
    }

    /** Feuille de présence au format CSV, lisible par Excel. */
    public function export(LiveSession $session, AttendanceSheet $sheet): StreamedResponse
    {
        $labels = ['present' => 'Présent', 'partial' => 'Présence partielle', 'absent' => 'Absent'];

        return response()->streamDownload(function () use ($session, $sheet, $labels): void {
            $file = fopen('php://output', 'w');
            fwrite($file, "\xEF\xBB\xBF");
            fputcsv($file, ['Matricule', 'Nom', 'Minutes en classe', 'Part de la classe (%)', 'Présence'], ';', '"', '');

            foreach ($sheet->rows($session) as $row) {
                fputcsv($file, [$row['registration_number'], $row['name'], $row['minutes'], $row['percent'], $labels[$row['status']]], ';', '"', '');
            }

            fclose($file);
        }, Str::slug("présence {$session->title}").'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, Course $course): array
    {
        $isOwner = $course->owner_id === $request->user()->id;
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:2000'],
            'starts_at' => ['required', 'date', 'after:-5 minutes'],
            'duration_min' => ['required', 'integer', 'between:5,480'],
            // Un formateur invité ne convoque que ses propres groupes.
            'group_id' => [$isOwner ? 'nullable' : 'required', Rule::in($this->groups($request->user(), $course)->pluck('id'))],
            'is_recorded' => ['required', 'boolean'],
        ]);
        $data['starts_at'] = CarbonImmutable::parse($data['starts_at'])->utc();
        $end = $data['starts_at']->addMinutes((int) $data['duration_min']);

        $clash = LiveSession::where('host_id', $request->user()->id)
            ->whereNull('closed_at')
            ->whereKeyNot($request->route('session')?->id)
            ->get()
            ->first(fn (LiveSession $s) => $s->starts_at->lessThan($end) && $s->starts_at->addMinutes($s->duration_min)->greaterThan($data['starts_at']));

        if ($clash !== null) {
            throw ValidationException::withMessages(['starts_at' => __('Vous animez déjà « :title » à cette heure.', ['title' => $clash->title])]);
        }

        return $data;
    }

    /** @return Collection<int, Group> */
    private function groups(User $user, Course $course): Collection
    {
        return $course->groups()
            ->when($course->owner_id !== $user->id, fn ($q) => $q->where('trainer_id', $user->id))
            ->orderBy('name')
            ->get();
    }

    private function announce(LiveSession $session, string $title): void
    {
        Notification::send($session->expected()->get(), new AppNotice(
            title: $title,
            body: 'Le :date, dans « :course ».',
            url: route('live.show', $session),
            icon: 'live',
            params: ['title' => $session->title, 'date' => $session->starts_at->toIso8601String(), 'course' => $session->course->title],
        ));
    }

    private function toast(string $message): void
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);
    }
}
