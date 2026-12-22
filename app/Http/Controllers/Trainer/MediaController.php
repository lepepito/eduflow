<?php

namespace App\Http\Controllers\Trainer;

use App\Domain\Content\Actions\ReceiveUpload;
use App\Domain\Content\Enums\License;
use App\Domain\Content\Models\Media;
use App\Domain\Content\Models\Upload;
use App\Domain\Content\Services\ChapterList;
use App\Domain\Live\Models\LiveSession;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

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

    /** Avancement de la préparation en plusieurs qualités, demandé toutes les trois secondes. */
    public function show(Media $media): JsonResponse
    {
        return response()->json(self::streaming($media));
    }

    /** @return array{streaming: string|null, percent: int, qualities: list<int>} */
    public static function streaming(Media $media): array
    {
        return ['streaming' => $media->streaming?->value, 'percent' => $media->streaming_percent, 'qualities' => array_column($media->renditions ?? [], 'height')];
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

    /** Bibliothèque : les ressources du formateur et celles que ses collègues partagent (B5). */
    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('teach/Library', [
            'resources' => Media::usableBy($user)->with('owner:id,name', 'chapters')
                ->withCount('lessons')
                ->latest()
                ->get()
                ->map(fn (Media $media) => [
                    ...$media->only('id', 'kind', 'title', 'size', 'duration_s', 'captions', 'is_protected', 'license', 'credit', 'is_shared', 'lessons_count', 'created_at'),
                    ...self::streaming($media),
                    'chapters' => ChapterList::format($media->chapters),
                    'owner' => $media->owner->name,
                    'is_mine' => $media->owner_id === $user->id,
                    'url' => $media->signedUrl($user),
                    'stream' => $media->streamUrl($user),
                    'watermark' => $media->watermark($user),
                ]),
        ]);
    }

    public function destroy(Request $request, Media $media): RedirectResponse
    {
        abort_unless($media->owner_id === $request->user()->id, 403);
        abort_if($media->lessons()->exists() || LiveSession::where('recording_id', $media->id)->exists(), 409, __('Cette ressource sert encore dans une leçon ou une rediffusion.'));
        $media->delete();

        return back();
    }

    /** Titre, chapitres, sous-titres, protection et droits d'une ressource. */
    public function update(Request $request, Media $media): RedirectResponse
    {
        abort_unless($media->owner_id === $request->user()->id, 403);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'chapters' => ['nullable', 'string', 'max:5000'],
            'captions' => ['nullable', 'string', 'max:200000', 'starts_with:WEBVTT'],
            'is_protected' => ['required', 'boolean'],
            'license' => ['required', Rule::enum(License::class)],
            'credit' => ['nullable', 'string', 'max:200', Rule::requiredIf(fn () => License::tryFrom((string) $request->input('license'))?->requiresCredit() ?? false)],
            'is_shared' => ['required', 'boolean'],
        ], ['credit.required' => __('Citez l\'auteur : cette licence l\'exige.')]);

        DB::transaction(function () use ($media, $data): void {
            $media->update([...Arr::except($data, 'chapters'), 'captions' => $data['captions'] ?? null, 'credit' => $data['credit'] ?? null]);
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
