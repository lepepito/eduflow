<?php

namespace App\Http\Controllers\Settings;

use App\Domain\Identity\Actions\EraseUser;
use App\Domain\Identity\Actions\ExportPersonalData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProfileController extends Controller
{
    public function edit(): Response
    {
        return Inertia::render('settings/Profile');
    }

    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->update($request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profil enregistré.')]);

        return to_route('profile.edit');
    }

    public function export(Request $request, ExportPersonalData $export): StreamedResponse
    {
        $data = $export($request->user());

        return response()->streamDownload(
            fn () => print json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'mes-donnees-eduflow.json',
            ['Content-Type' => 'application/json'],
        );
    }

    public function destroy(ProfileDeleteRequest $request, EraseUser $erase): RedirectResponse
    {
        $user = $request->user();

        Auth::logout();
        $erase($user);
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
