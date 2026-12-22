<?php

use App\Domain\Catalog\Models\Course;
use App\Domain\Content\Models\Media;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    config(['eduflow.upload_chunk_bytes' => 100]);
    $this->trainer = Course::factory()->create()->owner;
    $this->actingAs($this->trainer);
    // En-tête d'un vrai PDF : le type est vérifié sur le contenu, pas sur le nom.
    $this->contents = "%PDF-1.4\n".str_repeat('x', 241);
    $this->start = fn (string $contents) => $this->postJson(route('teach.media.start'), ['fingerprint' => md5($contents), 'name' => 'cours.pdf', 'mime' => 'application/pdf', 'size' => strlen($contents)])->assertOk();
    $this->chunk = fn (string $id, int $index, string $part) => $this->call('PUT', route('teach.media.chunk', [$id, $index]), server: ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/octet-stream'], content: $part);
});

it('reprend un envoi interrompu sans renvoyer ce qui est arrivé', function () {
    $upload = ($this->start)($this->contents);
    expect($upload->json('chunks'))->toBe(3);
    $parts = str_split($this->contents, 100);
    ($this->chunk)($upload->json('id'), 0, $parts[0])->assertOk();

    // Coupure : le navigateur redemande l'état du même fichier.
    $again = ($this->start)($this->contents);
    expect($again->json('id'))->toBe($upload->json('id'))->and($again->json('received'))->toBe([0]);

    $this->postJson(route('teach.media.finish', $upload->json('id')))->assertUnprocessable();
    ($this->chunk)($upload->json('id'), 1, $parts[1])->assertOk();
    ($this->chunk)($upload->json('id'), 2, $parts[2])->assertOk();
    $this->postJson(route('teach.media.finish', $upload->json('id')))->assertCreated();

    expect(Storage::disk('local')->get(Media::sole()->path))->toBe($this->contents);
});

it('refuse un morceau tronqué et un faux type de fichier', function () {
    $upload = ($this->start)($this->contents);
    ($this->chunk)($upload->json('id'), 0, 'trop court')->assertUnprocessable();

    $script = '<?php echo 1;'.str_repeat(' ', 50);
    $fake = ($this->start)($script);
    ($this->chunk)($fake->json('id'), 0, $script)->assertOk();
    $this->postJson(route('teach.media.finish', $fake->json('id')))->assertUnprocessable();

    expect(Media::count())->toBe(0);
});

it('ne sert une vidéo qu\'à la personne qui a reçu le lien', function () {
    Storage::disk('local')->put('media/1', 'contenu');
    $media = Media::create(['institution_id' => $this->trainer->institution_id, 'owner_id' => $this->trainer->id, 'kind' => 'video', 'title' => 'v', 'path' => 'media/1', 'mime' => 'video/mp4', 'size' => 7]);
    $url = $media->signedUrl($this->trainer);

    $this->get($url)->assertOk();
    $this->get(strtok($url, '?'))->assertForbidden();
    $this->actingAs(Course::factory()->create()->owner)->get($url)->assertStatus(404);
});

it('envoie une longue vidéo par tranches, pour ne pas bloquer le serveur', function () {
    $size = 5 * 1024 * 1024;
    Storage::disk('local')->put('media/2', str_repeat('v', $size));
    $media = Media::create(['institution_id' => $this->trainer->institution_id, 'owner_id' => $this->trainer->id, 'kind' => 'video', 'title' => 'v', 'path' => 'media/2', 'mime' => 'video/mp4', 'size' => $size]);
    $url = $media->signedUrl($this->trainer);

    $this->get($url, ['Range' => 'bytes=0-'])->assertStatus(206)->assertHeader('Content-Range', 'bytes 0-2097151/'.$size);
    $this->get($url, ['Range' => 'bytes=5000000-'])->assertStatus(206)->assertHeader('Content-Range', "bytes 5000000-5242879/{$size}");
    $this->get($url, ['Range' => 'bytes=10-19'])->assertHeader('Content-Range', "bytes 10-19/{$size}");
});
