<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Analytics\Services\RevenueReport;
use App\Domain\Catalog\Models\Enrollment;
use App\Domain\Commerce\Models\Order;
use App\Domain\Content\Models\Media;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Models\Institution;
use App\Http\Controllers\Controller;
use App\Models\User;
use Inertia\Inertia;
use Inertia\Response;

/** Vue d'ensemble de la plateforme : revenus et utilisation (E4). */
class DashboardController extends Controller
{
    public function __invoke(RevenueReport $report): Response
    {
        return Inertia::render('admin/Dashboard', [
            'revenue' => $report->summary(),
            'weeks' => $report->perWeek(),
            'items' => $report->perItem(),
            'orders' => Order::with('user:id,name', 'institution:id,name')->latest()->limit(6)->get()
                ->map(fn (Order $o) => [...$o->only('reference', 'label', 'total_cents', 'status', 'created_at'), 'buyer' => $o->user->name]),
            'usage' => [
                'users' => User::where('is_active', true)->count(),
                'online' => User::where('last_seen_at', '>', now()->subMinutes(15))->count(),
                'storage' => (int) Media::sum('size'),
            ],
            'institutions' => Institution::withCount(['users', 'courses'])->orderBy('name')->get()->map(fn (Institution $i) => [
                ...$i->only('id', 'name', 'city', 'users_count', 'courses_count'),
                'enrollments' => Enrollment::active()->whereRelation('course', 'institution_id', $i->id)->count(),
            ]),
            'roles' => collect(Role::cases())->map(fn (Role $role) => ['label' => $role->label(), 'count' => User::role($role)->count()]),
        ]);
    }
}
