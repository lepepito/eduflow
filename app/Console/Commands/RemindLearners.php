<?php

namespace App\Console\Commands;

use App\Domain\Assessment\Enums\EvaluationKind;
use App\Domain\Assessment\Enums\EvaluationStatus;
use App\Domain\Assessment\Models\Evaluation;
use App\Domain\Catalog\Enums\EnrollmentStatus;
use App\Domain\Catalog\Models\Enrollment;
use App\Domain\Identity\Notifications\AppNotice;
use App\Domain\Learning\Services\CourseOutline;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

/** Deux rappels, chaque matin : l'examen du lendemain, et le cours laissé de côté depuis une semaine (§2). */
#[Signature('eduflow:remind-learners')]
#[Description('Rappelle les examens du lendemain et les cours laissés de côté')]
class RemindLearners extends Command
{
    private const SILENT_DAYS = 7;

    public function handle(): int
    {
        $this->tomorrowsExams();
        $this->silentLearners();

        return self::SUCCESS;
    }

    private function tomorrowsExams(): void
    {
        $tomorrow = now(config()->string('eduflow.timezone'))->addDay();
        $inDatabaseTime = fn ($date) => $date->setTimezone(config()->string('app.timezone'));

        Evaluation::where('kind', EvaluationKind::Exam)
            ->where('status', EvaluationStatus::Ready)
            ->whereNull('reminded_at')
            ->whereBetween('opens_at', [$inDatabaseTime($tomorrow->copy()->startOfDay()), $inDatabaseTime($tomorrow->copy()->endOfDay())])
            ->get()
            ->each(function (Evaluation $exam): void {
                $exam->update(['reminded_at' => now()]);
                $learners = User::whereIn('id', Enrollment::active()->where('course_id', $exam->course_id)->select('user_id'))->get();
                Notification::send($learners, new AppNotice(
                    title: 'Examen demain : :title',
                    body: 'Ouverture : :date. Relisez les consignes et essayez votre poste à l\'avance.',
                    url: route('learn.evaluations.show', $exam),
                    icon: 'exam',
                    params: ['title' => $exam->title, 'date' => $exam->opens_at->toIso8601String()],
                ));
            });
    }

    /** Un seul rappel par période de silence : reprendre le cours remet le compteur à zéro. */
    private function silentLearners(): void
    {
        Enrollment::active()
            ->where('status', EnrollmentStatus::Active)
            ->where('progress_percent', '<', 100)
            ->where('last_activity_at', '<', now()->subDays(self::SILENT_DAYS))
            ->where(fn ($query) => $query->whereNull('reminded_at')->orWhereColumn('reminded_at', '<', 'last_activity_at'))
            ->with('user', 'course.currentVersion')
            ->lazyById()
            ->each(function (Enrollment $enrollment): void {
                $course = $enrollment->course;
                $next = $course->currentVersion === null
                    ? null
                    : (new CourseOutline($course, $course->currentVersion, $enrollment->user))->nextLesson();

                if ($next === null) {
                    return;
                }

                $enrollment->update(['reminded_at' => now()]);
                $enrollment->user->notify(new AppNotice(
                    title: 'Reprenez « :course »',
                    body: 'Vous en êtes à :percent %. La suite : « :lesson ».',
                    url: route('learn.lessons.show', [$course, $next->key]),
                    icon: 'course',
                    params: ['course' => $course->title, 'percent' => $enrollment->progress_percent, 'lesson' => $next->title],
                ));
            });
    }
}
