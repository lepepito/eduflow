<?php

namespace App\Domain\Analytics\Services;

use App\Domain\Catalog\Enums\EnrollmentStatus;
use App\Domain\Catalog\Models\Course;
use App\Domain\Catalog\Models\Enrollment;
use App\Domain\Certification\Enums\CertificateStatus;
use App\Domain\Certification\Models\Certificate;
use App\Domain\Grades\Models\Grade;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** Indicateurs d'un établissement (E4). Les modèles appliquent déjà le cloisonnement. */
final class InstitutionDashboard
{
    /** Sans activité depuis ce nombre de jours, un inscrit est en risque d'abandon. */
    private const SILENT_DAYS = 14;

    /** @return array<string, int|float|null> */
    public function figures(): array
    {
        $enrollments = Enrollment::whereHas('course')->whereIn('status', [EnrollmentStatus::Active, EnrollmentStatus::Completed]);
        $grades = Grade::published()->whereNotNull('evaluation_id');

        return [
            'learners' => (clone $enrollments)->distinct()->count('user_id'),
            'enrollments' => (clone $enrollments)->count(),
            'completed' => (clone $enrollments)->where('progress_percent', 100)->count(),
            'progress' => (int) round((float) (clone $enrollments)->avg('progress_percent')),
            'pass_rate' => (clone $grades)->exists()
                ? (int) round((clone $grades)->where('value', '>=', 10)->count() / (clone $grades)->count() * 100)
                : null,
            'certificates' => Certificate::where('status', CertificateStatus::Valid)->count(),
        ];
    }

    /**
     * Inscriptions des douze dernières semaines, semaines vides comprises.
     *
     * @return list<array{from: string, count: int}>
     */
    public function enrollmentsPerWeek(int $weeks = 12): array
    {
        $start = CarbonImmutable::now()->startOfWeek()->subWeeks($weeks - 1);
        $counts = Enrollment::whereHas('course')
            ->where('created_at', '>=', $start)
            ->pluck('created_at')
            ->countBy(fn ($date) => CarbonImmutable::parse($date)->startOfWeek()->toDateString());

        return array_map(function (int $week) use ($start, $counts): array {
            $from = $start->addWeeks($week)->toDateString();

            return ['from' => $from, 'count' => $counts->get($from, 0)];
        }, range(0, $weeks - 1));
    }

    /**
     * Une ligne par cours publié : inscrits, avancement, réussite et abandon.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function courses(): Collection
    {
        $silentSince = now()->subDays(self::SILENT_DAYS);

        return Course::whereNotNull('current_version_id')
            ->with('owner:id,name')
            ->withCount([
                'enrollments as learners' => fn ($q) => $q->active(),
                'enrollments as silent' => fn ($q) => $q->where('status', EnrollmentStatus::Active)
                    ->where('progress_percent', '<', 100)
                    ->where(fn ($w) => $w->where('last_activity_at', '<', $silentSince)->orWhere(fn ($n) => $n->whereNull('last_activity_at')->where('created_at', '<', $silentSince))),
            ])
            ->withAvg(['enrollments as progress' => fn ($q) => $q->active()], 'progress_percent')
            ->orderBy('title')
            ->get()
            ->map(function (Course $course): array {
                $grades = Grade::published()->where('course_id', $course->id)->whereNotNull('evaluation_id')->pluck('value');

                return [
                    ...$course->only('title', 'slug', 'cover', 'learners', 'silent'),
                    'owner' => $course->owner->name,
                    'progress' => (int) round((float) $course->progress),
                    'mean' => $grades->isEmpty() ? null : round($grades->avg(), 2),
                    'pass_rate' => $grades->isEmpty() ? null : (int) round($grades->filter(fn (float $v) => $v >= 10)->count() / $grades->count() * 100),
                ];
            });
    }
}
