<?php

namespace App\Http\Controllers\Learner;

use App\Domain\Catalog\Actions\CancelEnrollment;
use App\Domain\Catalog\Actions\EnrollLearner;
use App\Domain\Catalog\Actions\RedeemAccessCode;
use App\Domain\Catalog\Enums\EnrollmentStatus;
use App\Domain\Catalog\Models\Course;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class EnrollmentController extends Controller
{
    public function store(Request $request, Course $course, EnrollLearner $enroll): RedirectResponse
    {
        abort_unless($course->current_version_id !== null, 404);

        if (! $course->isFree()) {
            return redirect()->route('checkout.course', $course);
        }

        return $this->welcome($enroll($request->user(), $course)->load('course'));
    }

    public function redeem(Request $request, RedeemAccessCode $redeem): RedirectResponse
    {
        $code = $request->validate(['code' => ['required', 'string', 'max:20']])['code'];

        return $this->welcome($redeem($request->user(), $code)->load('course'));
    }

    public function destroy(Request $request, Course $course, CancelEnrollment $cancel): RedirectResponse
    {
        $cancel($request->user()->enrollments()->where('course_id', $course->id)->firstOrFail());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Vous êtes désinscrit de ce cours.')]);

        return redirect()->route('learn.courses.index');
    }

    private function welcome(mixed $enrollment): RedirectResponse
    {
        if ($enrollment->status === EnrollmentStatus::Waitlisted) {
            Inertia::flash('toast', ['type' => 'info', 'message' => __('Le cours est complet. Vous êtes en liste d\'attente, à la place :position.', ['position' => $enrollment->waitlist_position])]);

            return redirect()->route('learn.courses.index');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Vous êtes inscrit. Bon travail !')]);

        return redirect()->route('learn.courses.show', $enrollment->course);
    }
}
