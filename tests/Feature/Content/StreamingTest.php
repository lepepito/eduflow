<?php

use App\Domain\Catalog\Models\Course;
use App\Domain\Content\Enums\StreamingStatus;
use App\Domain\Content\Jobs\PrepareStreaming;
use App\Domain\Content\Services\Ffmpeg;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->course = Course::factory()->published()->create();
    $this->media = media($this->course->owner);
    $this->ready = function () {
        $playlist = "#EXTM3U\n#EXT-X-MAP:URI=\"360p.mp4\",BYTERANGE=\"812@0\"\n#EXTINF:6.000000,\n#EXT-X-BYTERANGE:60000@812\n360p.mp4\n#EXTINF:3.000000,\n#EXT-X-BYTERANGE:60000@60812\n360p.mp4\n#EXT-X-ENDLIST\n";
        Storage::disk('local')->put("{$this->media->streamFolder()}/360p.m3u8", $playlist);
        Storage::disk('local')->put("{$this->media->streamFolder()}/360p.mp4", 'video');
        $this->media->update(['streaming' => StreamingStatus::Ready, 'renditions' => [['height' => 360, 'width' => 640, 'bandwidth' => 160000, 'average' => 106666]]]);
    };
});

it('choisit les qualités sans agrandir la vidéo', function (int $source, array $heights) {
    expect(Ffmpeg::heights($source))->toBe($heights);
})->with([
    'petite' => [240, [240]],
    '540p' => [540, [360, 540]],
    'HD' => [720, [360, 720]],
    'Full HD' => [1080, [360, 720, 1080]],
    '4K' => [2160, [360, 720, 1080]],
    'onglet enregistré' => [767, [360, 766]],
]);

it('mesure le débit de chaque qualité dans sa liste', function () {
    ($this->ready)();
    $playlist = Storage::disk('local')->get("{$this->media->streamFolder()}/360p.m3u8");

    expect(Ffmpeg::bandwidth($playlist))->toBe(['bandwidth' => 160000, 'average' => 106666, 'duration' => 9.0]);
});

it('signe chaque adresse des listes pour la personne qui regarde', function () {
    ($this->ready)();
    $learner = enrolled($this->course);
    $this->actingAs($learner);

    $master = $this->get($this->media->streamUrl($learner))->assertOk()->assertHeader('Content-Type', 'application/vnd.apple.mpegurl');
    expect($master->getContent())->toContain('BANDWIDTH=160000')->toContain('RESOLUTION=640x360');
    preg_match('/^http.+$/m', $master->getContent(), $variant);

    $playlist = $this->get($variant[0])->assertOk()->getContent();
    expect(substr_count($playlist, 'signature='))->toBe(3);
    preg_match('/^http.+$/m', $playlist, $video);
    $this->get($video[0])->assertOk()->assertHeader('Content-Type', 'video/mp4');

    // Le lien d'une autre personne, ou une adresse sans signature, ne donne rien.
    $this->get(strtok($video[0], '?'))->assertForbidden();
    $this->actingAs(enrolled($this->course))->get($video[0])->assertForbidden();
});

it('sert la vidéo d\'origine tant que les qualités ne sont pas prêtes', function () {
    $this->media->update(['streaming' => StreamingStatus::Pending]);

    expect($this->media->streamUrl($this->course->owner))->toBeNull();
    $this->actingAs($this->course->owner)->get($this->media->signedStreamUrl('master', $this->course->owner))->assertNotFound();
});

it('ne prépare rien sur un serveur sans ffmpeg', function () {
    Queue::fake();
    $this->mock(Ffmpeg::class)->shouldReceive('isAvailable')->andReturn(false);

    PrepareStreaming::start($this->media);

    Queue::assertNothingPushed();
    expect($this->media->fresh()->streaming)->toBeNull();
});

it('garde la vidéo d\'origine quand la préparation échoue', function () {
    $this->mock(Ffmpeg::class)->shouldReceive('isAvailable')->andReturn(true);
    PrepareStreaming::start($this->media);
    expect($this->media->fresh()->streaming)->toBe(StreamingStatus::Pending);

    (new PrepareStreaming($this->media))->failed(null);

    expect($this->media->fresh()->streaming)->toBe(StreamingStatus::Failed)
        ->and(Storage::disk('local')->exists($this->media->path))->toBeTrue();
});

it('transcode une vraie vidéo en deux qualités', function () {
    $source = Storage::disk('local')->path('media/video-1.mp4');
    Process::run(['ffmpeg', '-loglevel', 'error', '-y', '-f', 'lavfi', '-i', 'testsrc2=size=960x540:rate=10:duration=4', '-pix_fmt', 'yuv420p', $source])->throw();
    // Le navigateur du formateur n'a pas su lire la durée.
    $this->media->update(['duration_s' => null]);

    (new PrepareStreaming($this->media))->handle(app(Ffmpeg::class));

    $this->media->refresh();
    expect($this->media->streaming)->toBe(StreamingStatus::Ready)
        ->and(array_column($this->media->renditions, 'width', 'height'))->toBe([360 => 640, 540 => 960])
        ->and($this->media->duration_s)->toBe(4)
        ->and(Storage::disk('local')->files($this->media->streamFolder()))->toHaveCount(4);

    // Supprimer la ressource efface aussi ses qualités.
    $folder = $this->media->streamFolder();
    $this->media->delete();
    expect(Storage::disk('local')->files($folder))->toBeEmpty();
})->skip(fn () => ! (new Ffmpeg)->isAvailable(), 'ffmpeg n\'est pas installé');
