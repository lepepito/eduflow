<?php

use App\Domain\Assessment\Actions\StartAttempt;
use App\Domain\Assessment\Models\Evaluation;
use App\Domain\Assessment\Models\SimilarityFlag;
use App\Domain\Assessment\Services\GradingQueue;
use App\Domain\Certification\Models\Certificate;
use App\Domain\Grades\Models\Appeal;
use App\Domain\Grades\Models\Grade;
use App\Domain\Grades\Models\GradeRectification;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

/** Le scénario de démonstration du README doit marcher après chaque `composer run demo`. */
it('prépare tout ce que montre la démonstration', function () {
    Storage::fake('local');
    // Faker relance le générateur de PHP quand il est détruit : on vide ceux des tests précédents avant de semer.
    gc_collect_cycles();
    $this->seed();

    $salma = User::where('email', 'apprenant@eduflow.test')->sole();
    $karim = User::where('email', 'formateur@eduflow.test')->sole();
    $final = Evaluation::where('title', 'Examen final : SQL et transactions')->sole();

    // L'apprenante peut commencer l'examen, et arrive dans la salle que le surveillant a ouverte.
    expect($final->window())->toBe('open')
        ->and(app(StartAttempt::class)($final, $salma)->room->name)->toBe('Amphi 1');

    // Le formateur a des copies à corriger, le responsable a de quoi décider.
    expect(app(GradingQueue::class)->pendingCount($karim))->toBeGreaterThan(5)
        ->and(SimilarityFlag::pluck('method')->sort()->values()->all())->toBe(['shared_errors', 'text'])
        ->and(Appeal::where('status', 'open')->count())->toBe(1)
        ->and(GradeRectification::count())->toBe(1)
        ->and(Grade::published()->count())->toBeGreaterThan(38)
        ->and(Certificate::sole()->user_id)->toBe($salma->id);
});
