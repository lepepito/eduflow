<?php

namespace App\Http\Controllers\Trainer;

use App\Domain\Content\Actions\ReceiveUpload;
use App\Domain\Content\Models\Media;
use App\Domain\Content\Models\Upload;
use App\Domain\Content\Services\ChapterList;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Vidéos, documents et images des leçons (B2, B4). */
class MediaController extends Controller
{
    /** Ouvre un envoi, ou retrouve celui qui a été interrompu. */
    public function start(Request $request, ReceiveUpload $receive): JsonResponse
    {
        $data = $request->validate([
            'fingerprint' => ['required', 'string', 'max:200'],
            'name' => ['required', 'string', 'max:200'],
            'mime' => ['required', 'in:video/mp4,video/webm,application/pdf'],
            'size' => ['required', 'integer', 'min:1', 'max:'. 2 * 1024 ** 3],
        ]);

        return $this->state($receive->start($request->user(), $data['fingerprint'], $data['name'], $data['mime'], $data['size']));
    }

    public function chunk(Request $request, Upload $upload, int $index, ReceiveUpload $receive): JsonResponse
    {
        abort_unless($upload->user_id === $request->user()->id && $upload->media_id === null, 404);

        return $this->state($receive->chunk($upload, $index, $request->getContent()));
    }

    public function finish(Request $request, Upload $upload, ReceiveUpload $receive): JsonResponse
    {
        abort_unless($upload->user_id === $request->user()->id && $upload->media_id === null, 404);
        $media = $receive->finish($upload, $request->validate(['duration_s' => ['nullable', 'integer', 'min:1']])['duration_s'] ?? null);

        return response()->json($media->only('id', 'title', 'kind'), 201);
    }

    /** Image insérée dans une leçon. */
    public function image(Request $request): JsonResponse
    {
        $file = $request->validate(['file' => ['required', 'image', 'mimes:png,jpg,jpeg,gif,webp', 'max:2048']])['file'];

        $media = Media::create([
            'owner_id' => $request->user()->id,
            'institution_id' => $request->user()->institution_id,
            'kind' => 'image',
            'title' => $file->getClientOriginalName(),
            'path' => $file->store('images', 'local'),
            'mime' => $file->getMimeType(),
            'size' => $file->getSize(),
            'is_protected' => false,
        ]);

        return response()->json(['url' => route('media.image', $media, absolute: false)], 201);
    }

    /** Titre, chapitres et sous-titres d'une vidéo. */
    public function update(Request $request, Media $media): RedirectResponse
    {
        abort_unless($media->owner_id === $request->user()->id, 403);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'chapters' => ['nullable', 'string', 'max:5000'],
            'captions' => ['nullable', 'string', 'max:200000', 'starts_with:WEBVTT'],
        ]);

        DB::transaction(function () use ($media, $data): void {
            $media->update(['title' => $data['title'], 'captions' => $data['captions'] ?? null]);
            $media->chapters()->delete();
            $media->chapters()->createMany(ChapterList::parse($data['chapters'] ?? ''));
        });

        return back();
    }

    private function state(Upload $upload): JsonResponse
    {
        return response()->json($upload->only('id', 'chunk_size', 'chunks', 'received'));
    }
}
