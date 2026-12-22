<?php

namespace App\Http\Controllers\Manager;

use App\Domain\Identity\Models\ActivityLog;
use App\Domain\Identity\Services\DisplayFormats;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Réglages de l'établissement : affichage des dates et des notes, durées de conservation (§8). */
class SettingsController extends Controller
{
    public function edit(Request $request): Response
    {
        return Inertia::render('manage/Settings', ['settings' => $request->user()->institution->allSettings()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'date_format' => ['required', Rule::in(DisplayFormats::DATES)],
            'grade_scale' => ['required', 'integer', Rule::in(DisplayFormats::SCALES)],
            'incident_retention_months' => ['required', 'integer', 'between:3,60'],
            'live_retention_months' => ['required', 'integer', 'between:1,60'],
            'notice_retention_months' => ['required', 'integer', 'between:1,24'],
        ]);

        $institution = $request->user()->institution;
        $institution->update(['settings' => $data]);
        ActivityLog::record('institution.updated', $institution);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Réglages enregistrés.')]);

        return back();
    }
}
