<?php

use App\Domain\Catalog\Models\Course;
use App\Domain\Content\Enums\StreamingStatus;
use App\Domain\Content\Models\Media;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('s3');
    // Un vrai stockage objets signe lui-même ses adresses.
    Storage::disk('s3')->buildTemporaryUrlsUsing(
        fn (string $path, DateTimeInterface $until, array $options) => "https://objets.test/{$path}?".http_build_query([...$options, 'until' => $until->getTimestamp()]),
    );
    config(['filesystems.default' => 's3', 'eduflow.upload_chunk_bytes' => 100]);
    $this->course = Course::factory()->published()->create();
    $this->trainer = $this->course->owner;
    $this->actingAs($this->trainer);
});

it('range un envoi dans le stockage objets, sans laisser de morceaux derrière lui', function () {
    $contents = "%PDF-1.4\n".str_repeat('x', 141);
    $id = $this->postJson(route('teach.media.start'), ['fingerprint' => md5($contents), 'name' => 'cours.pdf', 'mime' => 'application/pdf', 'size' => strlen($contents)])->json('id');

    foreach (str_split($contents, 100) as $index => $part) {
        $this->call('PUT', route('teach.media.chunk', [$id, $index]), server: ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/octet-stream'], content: $part)->assertOk();
    }

    $this->postJson(route('teach.media.finish', $id))->assertCreated();
    $media = Media::sole();

    expect($media->disk)->toBe('s3')
        ->and(Storage::disk('s3')->get($media->path))->toBe($contents)
        ->and(Storage::disk('s3')->allFiles('uploads'))->toBe([])
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('envoie le navigateur chercher la vidéo à son adresse directe', function () {
    $media = media($this->trainer);

    $location = $this->get($media->signedUrl($this->trainer))->assertRedirect()->headers->get('Location');
    expect($location)->toStartWith("https://objets.test/{$media->path}?")->toContain('ResponseContentType=video%2Fmp4');

    // L'adresse directe n'est donnée qu'à la personne qui a reçu le lien signé.
    $this->actingAs(enrolled($this->course))->get($media->signedUrl($this->trainer))->assertForbidden();
});

it('écrit les adresses directes dans les listes de la vidéo', function () {
    $media = media($this->trainer);
    Storage::disk('s3')->put("{$media->streamFolder()}/360p.m3u8", "#EXTM3U\n#EXT-X-MAP:URI=\"360p.mp4\",BYTERANGE=\"812@0\"\n360p.mp4\n");
    $media->update(['streaming' => StreamingStatus::Ready, 'renditions' => [['height' => 360, 'width' => 640, 'bandwidth' => 1, 'average' => 1]]]);

    $playlist = $this->get($media->signedStreamUrl('360p.m3u8', $this->trainer))->assertOk()->getContent();

    expect(substr_count($playlist, "https://objets.test/{$media->streamFolder()}/360p.mp4?"))->toBe(2);
});

it('garde un document protégé derrière l\'application', function () {
    Storage::disk('s3')->put('media/protege.pdf', '%PDF-1.4 secret');
    $media = media($this->trainer);
    $media->update(['kind' => 'document', 'is_protected' => true, 'path' => 'media/protege.pdf', 'mime' => 'application/pdf']);

    $response = $this->get($media->signedUrl($this->trainer))->assertOk();
    expect($response->streamedContent())->toBe('%PDF-1.4 secret')->and($response->headers->get('Cache-Control'))->toContain('no-store');

    // Ouverte dans un onglet, l'adresse est refusée.
    $this->get($media->signedUrl($this->trainer), ['Sec-Fetch-Dest' => 'document'])->assertForbidden();
});
