<?php

namespace App\Domain\Learning\Actions;

use App\Domain\Catalog\Models\Course;
use App\Domain\Identity\Notifications\AppNotice;
use App\Domain\Learning\Models\Badge;
use App\Domain\Learning\Services\Scoreboard;
use App\Models\User;

/** Donne à un apprenant les badges dont il vient d'atteindre le seuil (E3). */
final class AwardBadges
{
    public function __construct(private readonly Scoreboard $scoreboard) {}

    public function __invoke(User $learner, Course $course): void
    {
        if ($course->points === null || ! $learner->isEnrolledIn($course)) {
            return;
        }

        $missing = $course->badges()->whereDoesntHave('holders', fn ($q) => $q->whereKey($learner->id))->get();

        if ($missing->isEmpty()) {
            return;
        }

        $counts = $this->scoreboard->counts($learner, $course);
        $counts['points'] = $this->scoreboard->total($course, $counts);

        $missing->filter(fn (Badge $badge) => $counts[$badge->criterion] >= $badge->threshold)
            ->each(function (Badge $badge) use ($learner, $course): void {
                $gained = $badge->holders()->syncWithoutDetaching([$learner->id => ['awarded_at' => now()]]);

                if ($gained['attached'] !== []) {
                    $learner->notify(new AppNotice(
                        title: 'Badge obtenu : :badge',
                        body: 'Dans « :course ».',
                        url: route('learn.courses.show', $course),
                        icon: 'badge',
                        params: ['badge' => $badge->title, 'course' => $course->title],
                    ));
                }
            });
    }
}
