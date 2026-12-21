<?php

namespace App\Http\Controllers\Learner;

use App\Domain\Content\Models\Media;
use App\Domain\Content\Models\VideoNote;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Notes personnelles prises à un instant précis d'une vidéo (B4). */
class VideoNoteController extends Controller
{
    public function store(Request $request, Media $media): RedirectResponse
    {
        $data = $request->validate([
            'at_seconds' => ['required', 'integer', 'min:0'],
            'body' => ['required', 'string', 'max:1000'],
        ]);

        VideoNote::create([...$data, 'media_id' => $media->id, 'user_id' => $request->user()->id]);

        return back();
    }

    public function destroy(Request $request, VideoNote $note): RedirectResponse
    {
        abort_unless($note->user_id === $request->user()->id, 403);
        $note->delete();

        return back();
    }
}
