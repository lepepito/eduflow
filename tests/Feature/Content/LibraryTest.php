<?php

use App\Domain\Catalog\Models\Course;
use App\Domain\Content\Models\Media;
use App\Domain\Identity\Enums\Role;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    Storage::fake('local');
    $this->course = Course::factory()->published()->create();
    $this->trainer = $this->course->owner;
    $this->learner = enrolled($this->course);
    $this->document = media($this->trainer, 'document');
    $this->settings = fn (array $with = []) => ['title' => 'Fiche', 'chapters' => null, 'captions' => null, 'is_protected' => true, 'license' => 'own', 'credit' => null, 'is_shared' => false, ...$with];
});

describe('document protégé', function () {
    it('ne se lit que dans la page de la leçon', function () {
        $url = $this->document->signedUrl($this->learner);
        $this->actingAs($this->learner);

        $this->get($url, ['Sec-Fetch-Dest' => 'empty'])->assertOk()->assertHeader('Cache-Control', 'no-store, private');

        foreach (['document', 'iframe', 'embed', 'object'] as $destination) {
            $this->get($url, ['Sec-Fetch-Dest' => $destination])->assertForbidden();
        }
    });

    it('porte le nom et le matricule de la personne qui le lit', function () {
        $this->learner->update(['registration_number' => 'S2027-009']);
        $lesson = $this->course->currentVersion->modules()->create(['title' => 'Module', 'position' => 1])
            ->lessons()->create(['title' => 'Fiche', 'type' => 'document', 'position' => 1, 'duration_min' => 5, 'media_id' => $this->document->id]);

        $this->actingAs($this->learner)->get(route('learn.lessons.show', [$this->course, $lesson->key]))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('media.watermark', [$this->learner->name, 'S2027-009'])
                ->where('media.download', null));
    });

    it('se télécharge quand le formateur le permet', function () {
        $this->document->update(['is_protected' => false, 'title' => 'Fiche de révision']);
        $url = $this->document->signedUrl($this->learner, download: true);

        $this->actingAs($this->learner)->get($url)->assertOk()->assertDownload('fiche-de-revision.pdf');
        expect($this->document->watermark($this->learner))->toBeNull();
    });
});

describe('bibliothèque', function () {
    it('montre ses ressources et celles que les collègues partagent', function () {
        $colleague = member($this->course, Role::Trainer);
        media($colleague, 'video', ['title' => 'Privée']);
        media($colleague, 'video', ['title' => 'Partagée', 'is_shared' => true]);
        media(Course::factory()->create()->owner, 'video', ['title' => 'Autre établissement', 'is_shared' => true]);

        $this->actingAs($this->trainer)->get(route('teach.media.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('resources', fn ($items) => $items->pluck('title')->sort()->values()->all() === ['Ma ressource', 'Partagée']));
    });

    it('laisse mettre dans une leçon une ressource partagée, pas une ressource privée', function () {
        $colleague = member($this->course, Role::Trainer);
        $private = media($colleague);
        $shared = media($colleague, attributes: ['is_shared' => true]);
        $draft = $this->course->versions()->create(['number' => 2, 'status' => 'draft']);
        $lesson = $draft->modules()->create(['title' => 'Module', 'position' => 1])->lessons()->create(['title' => 'Vidéo', 'type' => 'video', 'position' => 1, 'duration_min' => 5]);
        $this->actingAs($this->trainer);

        $this->putJson(route('teach.lessons.update', [$this->course, $lesson]), ['media_id' => $private->id])->assertUnprocessable();
        $this->putJson(route('teach.lessons.update', [$this->course, $lesson]), ['media_id' => $shared->id])->assertOk();
    });

    it('exige l\'auteur quand la licence l\'impose', function () {
        $this->actingAs($this->trainer);

        $this->put(route('teach.media.update', $this->document), ($this->settings)(['license' => 'cc_by']))->assertSessionHasErrors('credit');
        $this->put(route('teach.media.update', $this->document), ($this->settings)(['license' => 'cc_by', 'credit' => 'C. Date']))->assertSessionHasNoErrors();

        expect($this->document->fresh()->credit)->toBe('C. Date');
    });

    it('réserve les réglages et la suppression à son auteur', function () {
        $this->document->update(['is_shared' => true]);
        $this->actingAs(member($this->course, Role::Trainer));

        $this->put(route('teach.media.update', $this->document), ($this->settings)())->assertForbidden();
        $this->delete(route('teach.media.destroy', $this->document))->assertForbidden();
    });

    it('refuse de supprimer une ressource encore utilisée', function () {
        $lesson = $this->course->currentVersion->modules()->create(['title' => 'Module', 'position' => 1])
            ->lessons()->create(['title' => 'Fiche', 'type' => 'document', 'position' => 1, 'duration_min' => 5, 'media_id' => $this->document->id]);
        $this->actingAs($this->trainer);

        $this->delete(route('teach.media.destroy', $this->document))->assertConflict();
        $lesson->delete();
        $this->delete(route('teach.media.destroy', $this->document))->assertRedirect();

        expect(Media::count())->toBe(0)->and(Storage::disk('local')->exists($this->document->path))->toBeFalse();
    });
});
