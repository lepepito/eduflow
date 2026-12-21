<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Identity\Models\ActivityLog;
use App\Domain\Identity\Models\Institution;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;

class InstitutionController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $institution = Institution::create([...$data, 'slug' => Str::slug($data['name']).'-'.Str::lower(Str::random(4))]);
        ActivityLog::record('institution.created', $institution, ['name' => $institution->name]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Établissement ajouté. Ses données sont isolées des autres.')]);

        return back();
    }

    public function update(Request $request, Institution $institution): RedirectResponse
    {
        $institution->update($this->validated($request));

        return back();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate(['name' => ['required', 'string', 'max:150'], 'city' => ['required', 'string', 'max:100']]);
    }
}
