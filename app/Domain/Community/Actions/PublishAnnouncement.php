<?php

namespace App\Domain\Community\Actions;

use App\Domain\Catalog\Models\Course;
use App\Domain\Catalog\Models\Enrollment;
use App\Domain\Catalog\Models\Group;
use App\Domain\Catalog\Models\Program;
use App\Domain\Community\Models\Announcement;
use App\Domain\Identity\Notifications\AppNotice;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/** Publie une annonce et prévient les personnes visées : un groupe, un cours, un cursus ou tout l'établissement (D5). */
final class PublishAnnouncement
{
    /** @return int nombre d'apprenants prévenus */
    public function __invoke(User $author, string $title, string $body, Program|Course|Group|null $target): int
    {
        Announcement::create([
            'author_id' => $author->id,
            'program_id' => $target instanceof Program ? $target->id : null,
            'course_id' => match (true) {
                $target instanceof Course => $target->id,
                $target instanceof Group => $target->course_id,
                default => null,
            },
            'group_id' => $target instanceof Group ? $target->id : null,
            'title' => $title,
            'body' => $body,
        ]);

        $learners = Enrollment::active()->whereHas('course')
            ->when($target instanceof Program, fn ($q) => $q->whereRelation('course.semester', 'program_id', $target->id))
            ->when($target instanceof Course, fn ($q) => $q->where('course_id', $target->id))
            ->when($target instanceof Group, fn ($q) => $q->where('group_id', $target->id))
            ->distinct()
            ->pluck('user_id');

        Notification::send(User::findMany($learners), new AppNotice(
            title: $title,
            body: Str::limit($body, 140),
            url: route('learn.dashboard'),
            icon: 'announcement',
        ));

        return $learners->count();
    }
}
