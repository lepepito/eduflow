<?php

namespace App\Http\Controllers\Manager;

use App\Domain\Analytics\Services\InstitutionDashboard;
use App\Domain\Assessment\Enums\EvaluationKind;
use App\Domain\Assessment\Enums\EvaluationStatus;
use App\Domain\Assessment\Models\Evaluation;
use App\Domain\Grades\Enums\AppealStatus;
use App\Domain\Grades\Enums\GradeStatus;
use App\Domain\Grades\Models\Appeal;
use App\Domain\Grades\Models\Grade;
use App\Domain\Identity\Services\DisplayFormats;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DashboardController extends Controller
{
    public function __invoke(InstitutionDashboard $dashboard): Response
    {
        $exams = Evaluation::where('kind', EvaluationKind::Exam)->where('status', EvaluationStatus::Ready);

        return Inertia::render('manage/Dashboard', [
            'figures' => $dashboard->figures(),
            'weeks' => $dashboard->enrollmentsPerWeek(),
            'courses' => $dashboard->courses(),
            // Ce qui attend une décision du responsable.
            'todo' => [
                'to_schedule' => (clone $exams)->whereNull('opens_at')->count(),
                'to_validate' => Grade::where('status', GradeStatus::Draft)->count(),
                'to_publish' => Grade::where('status', GradeStatus::Validated)->count(),
                'appeals' => Appeal::where('status', AppealStatus::Open)->whereHas('grade')->count(),
            ],
            'exams' => (clone $exams)->where('closes_at', '>', now())->with('course:id,title,cover', 'rooms:id,evaluation_id,name')->orderBy('opens_at')->limit(4)->get()
                ->map(fn (Evaluation $e) => [
                    ...$e->only('id', 'title', 'opens_at', 'closes_at'),
                    'course' => $e->course->only('title', 'cover'),
                    'rooms' => $e->rooms->map->only('id', 'name'),
                    'is_open' => $e->window() === 'open',
                ]),
        ]);
    }

    /** Tableau par cours, au format CSV lu par Excel en français (E4). */
    public function export(Request $request, InstitutionDashboard $dashboard): StreamedResponse
    {
        $formats = DisplayFormats::of($request->user()->institution);

        return response()->streamDownload(function () use ($dashboard, $formats): void {
            $file = fopen('php://output', 'w');
            fwrite($file, "\xEF\xBB\xBF");
            fputcsv($file, ['Cours', 'Formateur', 'Inscrits', 'Progression (%)', "Moyenne sur {$formats->scale}", 'Réussite (%)', 'Risque d\'abandon'], ';', '"', '');

            foreach ($dashboard->courses() as $row) {
                fputcsv($file, [$row['title'], $row['owner'], $row['learners'], $row['progress'], $row['mean'] === null ? '' : $formats->score($row['mean']), $row['pass_rate'], $row['silent']], ';', '"', '');
            }

            fclose($file);
        }, 'pilotage-'.now()->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
