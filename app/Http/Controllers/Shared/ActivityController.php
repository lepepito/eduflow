<?php

namespace App\Http\Controllers\Shared;

use App\Domain\Identity\Models\ActivityLog;
use App\Http\Controllers\Controller;
use App\Support\ActivityLabels;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Journal des activités (E5) : celui de l'établissement pour un responsable, tout pour l'administrateur. */
class ActivityController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'group' => ['nullable', 'in:'.implode(',', array_keys(ActivityLabels::GROUPS))]]);
        $institution = $request->user()->institution_id;

        return Inertia::render('manage/Activity', [
            'entries' => ActivityLog::with('user:id,name', 'subject')
                ->when($institution, fn ($query) => $query->where('institution_id', $institution))
                ->when($filters['q'] ?? null, fn ($query, $q) => $query->whereHas('user', fn ($u) => $u->where('name', 'like', "%{$q}%")))
                ->when($filters['group'] ?? null, fn ($query, $group) => $query->where(function ($w) use ($group): void {
                    foreach (ActivityLabels::GROUPS[$group]['prefixes'] as $prefix) {
                        $w->orWhere('action', 'like', "{$prefix}.%");
                    }
                }))
                ->latest()
                ->latest('id')
                ->paginate(40)
                ->withQueryString()
                ->through(fn (ActivityLog $entry) => [
                    ...$entry->only('id', 'created_at', 'ip_address'),
                    'label' => ActivityLabels::label($entry->action),
                    'details' => ActivityLabels::details($entry->properties, $entry->subject),
                    'user' => $entry->user->name ?? null,
                ]),
            'filters' => $filters,
            'groups' => collect(ActivityLabels::GROUPS)->map(fn (array $group, string $key) => ['value' => $key, 'label' => $group['label']])->values(),
        ]);
    }
}
