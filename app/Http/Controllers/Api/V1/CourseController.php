<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Catalog\Actions\CancelEnrollment;
use App\Domain\Catalog\Actions\EnrollLearner;
use App\Domain\Catalog\Enums\EnrollmentStatus;
use App\Domain\Catalog\Models\Course;
use App\Http\Presenters\CoursePresenter;
use App\Http\ProblemDetails;
use App\Http\Resources\CourseResource;
use App\Http\Resources\EnrollmentResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** Catalogue et inscriptions. */
class CourseController extends ApiController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'filter.subject' => ['nullable', 'string', 'max:100'],
            'filter.price' => ['nullable', 'in:free,paid'],
        ]);
        $words = '%'.addcslashes($filters['search'] ?? '', '%_\\').'%';
        $query = Course::listed()->with(CoursePresenter::WITH)
            ->when($filters['search'] ?? null, fn ($q) => $q->where(fn ($w) => $w->where('title', 'like', $words)->orWhere('summary', 'like', $words)->orWhere('code', 'like', $words)))
            ->when($filters['filter']['subject'] ?? null, fn ($q, $subject) => $q->where('subject', $subject))
            ->when($filters['filter']['price'] ?? null, fn ($q, $price) => $q->where('price_cents', $price === 'free' ? '=' : '>', 0));

        return CourseResource::collection($this->page($request, $query, ['title' => 'title', 'hours' => 'hours', 'price' => 'price_cents', 'created_at' => 'created_at'], 'title'));
    }

    public function show(Course $course): CourseResource
    {
        abort_unless($course->current_version_id !== null && $course->is_listed, 404);

        return new CourseResource($course->load([...CoursePresenter::WITH, 'currentVersion.modules.lessons']));
    }

    public function enrollments(Request $request): AnonymousResourceCollection
    {
        $status = $request->validate(['filter.status' => ['nullable', Rule::enum(EnrollmentStatus::class)]])['filter']['status'] ?? null;
        $query = $request->user()->enrollments()->with(['course' => fn ($q) => $q->with(CoursePresenter::WITH), 'group:id,name'])
            ->when($status, fn ($q) => $q->where('status', $status), fn ($q) => $q->where('status', '!=', EnrollmentStatus::Cancelled));

        return EnrollmentResource::collection($this->page($request, $query, ['last_activity_at' => 'last_activity_at', 'progress' => 'progress_percent', 'created_at' => 'created_at'], '-last_activity_at'));
    }

    /** Un cours payant s'ouvre après paiement, depuis le site. */
    public function enroll(Request $request, Course $course, EnrollLearner $enroll): JsonResponse
    {
        abort_unless($course->current_version_id !== null && $course->is_listed, 404);

        if (! $course->isFree()) {
            return ProblemDetails::make(402, 'payment_required', __('Ce cours est payant. L\'inscription se fait sur le site, après paiement.'));
        }

        $enrollment = $enroll($request->user(), $course)->load(['course' => fn ($q) => $q->with(CoursePresenter::WITH), 'group:id,name']);

        return (new EnrollmentResource($enrollment))->response()->setStatusCode($enrollment->wasRecentlyCreated ? 201 : 200);
    }

    public function leave(Request $request, Course $course, CancelEnrollment $cancel): Response
    {
        $cancel($request->user()->enrollments()->where('course_id', $course->id)->where('status', '!=', EnrollmentStatus::Cancelled)->firstOrFail());

        return response()->noContent();
    }

    /** Apprenants d'un cours, pour ses formateurs : chacun ne voit que ses propres groupes (§6). */
    public function learners(Request $request, Course $course): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'filter.group' => ['nullable', 'integer'],
            'filter.status' => ['nullable', Rule::enum(EnrollmentStatus::class)],
        ]);
        $words = '%'.addcslashes($filters['search'] ?? '', '%_\\').'%';
        $query = $course->enrollments()->visibleTo($request->user())
            ->join('users', 'users.id', '=', 'enrollments.user_id')
            ->select('enrollments.*')
            ->with('user:id,name,email,registration_number', 'group:id,name')
            ->when($filters['search'] ?? null, fn ($q) => $q->where(fn ($w) => $w->where('users.name', 'like', $words)->orWhere('users.email', 'like', $words)->orWhere('users.registration_number', 'like', $words)))
            ->when($filters['filter']['group'] ?? null, fn ($q, $group) => $q->where('group_id', $group))
            ->when($filters['filter']['status'] ?? null, fn ($q, $status) => $q->where('status', $status), fn ($q) => $q->where('status', '!=', EnrollmentStatus::Cancelled));

        return EnrollmentResource::collection($this->page($request, $query, ['name' => 'users.name', 'progress' => 'progress_percent', 'last_activity_at' => 'last_activity_at'], 'name'));
    }
}
