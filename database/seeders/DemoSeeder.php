<?php

namespace Database\Seeders;

use App\Domain\Assessment\Actions\ReportIncident;
use App\Domain\Assessment\Actions\StartAttempt;
use App\Domain\Assessment\Actions\SubmitAttempt;
use App\Domain\Assessment\Enums\EvaluationKind;
use App\Domain\Assessment\Enums\EvaluationStatus;
use App\Domain\Assessment\Enums\IncidentType;
use App\Domain\Assessment\Jobs\AnalyzeEvaluation;
use App\Domain\Assessment\Models\Attempt;
use App\Domain\Assessment\Models\AttemptQuestion;
use App\Domain\Assessment\Models\Evaluation;
use App\Domain\Assessment\Models\QuestionBank;
use App\Domain\Catalog\Actions\EnrollLearner;
use App\Domain\Catalog\Enums\EnrollmentSource;
use App\Domain\Catalog\Enums\VersionStatus;
use App\Domain\Catalog\Models\Course;
use App\Domain\Catalog\Models\Enrollment;
use App\Domain\Catalog\Models\Lesson;
use App\Domain\Catalog\Models\Program;
use App\Domain\Commerce\Actions\PlaceOrder;
use App\Domain\Commerce\Actions\SettleOrder;
use App\Domain\Commerce\Gateways\SimulatedGateway;
use App\Domain\Commerce\Models\Coupon;
use App\Domain\Commerce\Models\Offer;
use App\Domain\Community\Actions\SendPrivateMessage;
use App\Domain\Community\Models\Announcement;
use App\Domain\Community\Models\Conversation;
use App\Domain\Content\Enums\StreamingStatus;
use App\Domain\Content\Models\Media;
use App\Domain\Content\Services\Ffmpeg;
use App\Domain\Grades\Actions\PublishGrades;
use App\Domain\Grades\Actions\RectifyGrade;
use App\Domain\Grades\Actions\RefreshFinalGrade;
use App\Domain\Grades\Actions\SubmitCorrection;
use App\Domain\Grades\Actions\ValidateGrades;
use App\Domain\Grades\Models\Grade;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Models\Accommodation;
use App\Domain\Identity\Models\Institution;
use App\Domain\Learning\Actions\AwardBadges;
use App\Domain\Learning\Actions\RecordLessonActivity;
use App\Domain\Learning\Models\LessonProgress;
use App\Domain\Learning\Services\Scoreboard;
use App\Domain\Live\Models\LiveSession;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\Demo\AnswerSimulator;
use Database\Seeders\Demo\RichText;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Données de démonstration : un groupement de deux établissements, des cours suivis par une
 * quarantaine d'apprenants, un examen passé, un examen en correction et un examen ouvert.
 *
 * Tout passe par les vraies actions de l'application : les données sont donc cohérentes
 * (journaux, notes, certificats signés), exactement comme si des gens l'avaient utilisée.
 */
class DemoSeeder extends Seeder
{
    private const LEARNERS = [
        'Yassine Idrissi', 'Imane Lahlou', 'Othman Sefrioui', 'Kenza Benjelloun', 'Mehdi Ouali', 'Hajar Naciri', 'Anas Bouzidi', 'Sara Amrani',
        'Zakaria Hilali', 'Meryem Skalli', 'Ilyas Mansouri', 'Chaimae Rhazi', 'Reda Belkacem', 'Nour Fassi', 'Ayoub Karimi', 'Lina Berrechid',
        'Hamza Zeroual', 'Douae Sebti', 'Soufiane Jabri', 'Ghita Mernissi', 'Badr Kettani', 'Aya Lamrani', 'Marouane Tahiri', 'Ikram Boukhari',
        'Taha Benkirane', 'Salwa Ghazali', 'Nabil Cherkaoui', 'Rim Alami', 'Walid Saidi', 'Asmae Toumi', 'Adam Filali', 'Hiba Moussaoui',
        'Simo Raji', 'Loubna Daoudi', 'Younes Hakimi', 'Fadwa Slaoui', 'Amine Guessous', 'Manal Bennis',
    ];

    private Institution $safi;

    private User $trainer;

    private User $colleague;

    private User $manager;

    private User $proctor;

    private User $salma;

    /** @var Collection<int, User> */
    private Collection $learners;

    /** @var array<string, Course> */
    private array $courses = [];

    /** @var array<string, QuestionBank> */
    private array $banks = [];

    /** @var array<string, Lesson> */
    private array $lessons = [];

    /** @var array<string, Evaluation> */
    private array $quizzes = [];

    private AnswerSimulator $simulator;

    public function run(): void
    {
        config(['broadcasting.default' => 'null', 'queue.default' => 'sync']);
        // Graine fixe : mêmes parcours et mêmes niveaux à chaque remise à zéro.
        mt_srand(2027);
        $this->simulator = new AnswerSimulator;

        $this->people();
        // L'année universitaire commence en septembre.
        $year = now()->month >= 8 ? now()->year : now()->year - 1;
        $this->at('-90 days 09:30', fn () => $this->catalog($year));
        $this->enrollments();
        $this->learning();
        $this->at('-14 days 09:00', fn () => $this->pastExam());
        $this->at('-3 days 14:00', fn () => $this->examToGrade());
        $this->openExams();
        $this->liveClasses();
        $this->commerce();
        $this->community();
        $this->messages();
        $this->showcaseLearner();
        $this->rewards();

        Auth::logout();
    }

    /** Exécute une étape comme si elle avait eu lieu à une autre date. */
    private function at(string $when, callable $step): void
    {
        Date::setTestNow(CarbonImmutable::now()->modify($when));
        $step();
        Date::setTestNow();
    }

    private function people(): void
    {
        $this->safi = Institution::create(['name' => 'Institut Argane de Safi', 'slug' => 'argane-safi', 'city' => 'Safi']);
        $marrakech = Institution::create(['name' => 'Institut Argane de Marrakech', 'slug' => 'argane-marrakech', 'city' => 'Marrakech']);

        $this->user('Administrateur EduFlow', 'admin@eduflow.test', Role::Admin, null);
        $this->manager = $this->user('Nadia Chraibi', 'responsable@eduflow.test', Role::Manager);
        $this->trainer = $this->user('Karim Berrada', 'formateur@eduflow.test', Role::Trainer);
        $this->colleague = $this->user('Leïla Tazi', 'formatrice@eduflow.test', Role::Trainer);
        $this->proctor = $this->user('Hamid Ouazzani', 'surveillant@eduflow.test', Role::Proctor);
        $this->salma = $this->user('Salma Bennani', 'apprenant@eduflow.test', Role::Learner, matricule: 'S2027-001');

        $this->learners = collect(self::LEARNERS)->map(fn (string $name, int $i) => $this->user(
            $name,
            Str::slug($name, '.').'@eduflow.test',
            Role::Learner,
            matricule: sprintf('S2027-%03d', $i + 2),
        ));

        // Deux candidats aménagés : tiers temps.
        foreach ([$this->learners[3], $this->learners[11]] as $learner) {
            Accommodation::create(['user_id' => $learner->id, 'extra_time_percent' => 33, 'granted_by' => $this->manager->id]);
        }

        // Le second établissement : ses données ne doivent jamais apparaître à Safi.
        $this->user('Rachid Amghar', 'formateur.marrakech@eduflow.test', Role::Trainer, $marrakech);
        $this->user('Houda Bakkali', 'responsable.marrakech@eduflow.test', Role::Manager, $marrakech);
        $this->user('Tarik Ziani', 'apprenant.marrakech@eduflow.test', Role::Learner, $marrakech);
    }

    private function user(string $name, string $email, Role $role, Institution|false|null $institution = false, ?string $matricule = null): User
    {
        static $password;
        $password ??= Hash::make('password');

        $user = User::create([
            'institution_id' => $institution === false ? $this->safi->id : $institution?->id,
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'registration_number' => $matricule,
            'last_seen_at' => now()->subMinutes(mt_rand(5, 4000)),
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user->assignRole($role);
    }

    private function catalog(int $year): void
    {
        $program = Program::create([
            'institution_id' => $this->safi->id,
            'title' => 'Cycle ingénieur, génie informatique',
            'slug' => 'genie-informatique',
            'description' => 'Deux semestres pour passer de l\'algorithme au système qui tourne en production.',
            'is_published' => true,
        ]);
        [$s1, $s2] = [
            $program->semesters()->create(['number' => 1, 'starts_at' => "{$year}-09-15", 'ends_at' => ($year + 1).'-01-31']),
            $program->semesters()->create(['number' => 2, 'starts_at' => ($year + 1).'-02-08', 'ends_at' => ($year + 1).'-06-30']),
        ];

        $marrakech = Institution::where('slug', 'argane-marrakech')->sole();
        $owners = ['algo' => $this->colleague, 'res' => $this->colleague, 'xls' => $this->colleague, 'oral' => $this->colleague, 'compta' => User::where('email', 'formateur.marrakech@eduflow.test')->sole()];
        $semesters = ['bdd' => $s1, 'algo' => $s1, 'res' => $s1, 'web' => $s2];
        $content = require __DIR__.'/Demo/courses.php';

        foreach ($content as $key => $data) {
            $this->courses[$key] = Course::create([
                'institution_id' => $key === 'compta' ? $marrakech->id : $this->safi->id,
                'semester_id' => $semesters[$key]->id ?? null,
                'owner_id' => ($owners[$key] ?? $this->trainer)->id,
                'title' => $data['title'],
                'slug' => Str::slug($data['title']),
                'code' => $data['code'],
                'summary' => $data['summary'],
                'cover' => $data['cover'],
                'subject' => $data['subject'],
                'hours' => $data['hours'],
                'price_cents' => $data['price_cents'] ?? 0,
                'assessment_mode' => $data['mode'] ?? 'jury',
                'capacity' => $key === 'oral' ? 12 : null,
            ]);
        }

        $this->questionBanks();
        $this->quizzes();

        foreach ($content as $key => $data) {
            $this->lessons($key, $data['modules']);
        }

        // Règle composée A ET (B OU C) : quiz de normalisation réussi, et une des deux leçons de SQL avancé.
        $this->lessons['bdd.tx']->update(['unlock_rule' => ['all' => [
            ['score_at_least' => ['evaluation' => $this->quizzes['nf']->id, 'min' => 12]],
            ['any' => [
                ['lesson_completed' => $this->lessons['bdd.join']->key],
                ['lesson_completed' => $this->lessons['bdd.agg']->key],
            ]],
        ]]]);
        $this->lessons['bdd.idx']->update(['unlock_rule' => ['lesson_completed' => $this->lessons['bdd.tx']->key]]);
        $this->lessons['secu.quiz-secu']->update(['unlock_rule' => ['all' => [
            ['lesson_completed' => $this->lessons['secu.sqli']->key],
            ['lesson_completed' => $this->lessons['secu.xss']->key],
            ['lesson_completed' => $this->lessons['secu.csrf']->key],
        ]]]);

        // Thèmes expliqués par chaque leçon : ils servent à dire quoi revoir après une copie (A5).
        foreach ([
            'Modélisation' => ['bdd.besoin', 'bdd.mcd'],
            'Normalisation' => ['bdd.df', 'bdd.nf'],
            'SQL' => ['bdd.select', 'bdd.join', 'bdd.agg', 'bdd.fiche'],
            'Transactions' => ['bdd.tx'],
            'Complexité' => ['algo.cx', 'algo.tri'],
            'Structures' => ['algo.arb', 'algo.hash'],
            'Sous-réseaux' => ['res.ip'],
            'Transport' => ['res.tcp'],
            'Web' => ['res.http'],
        ] as $theme => $keys) {
            foreach ($keys as $key) {
                $this->lessons[$key]->update(['themes' => [$theme]]);
            }
        }

        $this->courses['secu']->gradingComponents()->create(['kind' => 'evaluation', 'evaluation_id' => $this->quizzes['secu']->id, 'label' => 'Quiz final', 'weight' => 100]);
        foreach (['xls', 'oral'] as $key) {
            $this->courses[$key]->gradingComponents()->create(['kind' => 'participation', 'label' => 'Leçons terminées', 'weight' => 100]);
        }
    }

    /** @param array<string, array<string, array{0: string, 1: string, 2: int, 3: string}>> $modules */
    private function lessons(string $courseKey, array $modules): void
    {
        $course = $this->courses[$courseKey];
        $version = $course->versions()->create(['number' => 1, 'status' => VersionStatus::Published, 'published_at' => now()]);
        $position = 0;

        foreach ($modules as $title => $lessons) {
            $module = $version->modules()->create(['title' => $title, 'position' => ++$position]);

            foreach (array_values($lessons) as $i => [$lessonTitle, $type, $minutes, $body]) {
                $isQuiz = $type === 'quiz';
                $this->lessons[$courseKey.'.'.array_keys($lessons)[$i]] = $module->lessons()->create([
                    'title' => $lessonTitle,
                    'position' => $i + 1,
                    'type' => $type,
                    'duration_min' => $minutes,
                    'content' => $isQuiz ? null : RichText::toDocument($body),
                    'evaluation_id' => $isQuiz ? $this->quizzes[Str::after($body, 'quiz:')]->id : null,
                    'media_id' => match ($type) {
                        'video' => $this->video($course)->id,
                        'document' => $this->document($course)->id,
                        default => null,
                    },
                    // La fiche est un complément : elle ne compte pas dans la progression.
                    'is_required' => $type !== 'document',
                ]);
            }
        }

        $course->update(['current_version_id' => $version->id]);
    }

    private function document(Course $course): Media
    {
        Storage::disk('local')->put('media/aide-memoire-sql.pdf', file_get_contents(__DIR__.'/assets/aide-memoire-sql.pdf'));

        return Media::create([
            'institution_id' => $course->institution_id,
            'owner_id' => $course->owner_id,
            'kind' => 'document',
            'title' => 'Aide-mémoire SQL',
            'path' => 'media/aide-memoire-sql.pdf',
            'mime' => 'application/pdf',
            'size' => filesize(__DIR__.'/assets/aide-memoire-sql.pdf'),
            'is_protected' => true,
            'is_shared' => true,
        ]);
    }

    private function video(Course $course): Media
    {
        Storage::disk('local')->put('media/modele-entite-association.mp4', file_get_contents(__DIR__.'/assets/modele-entite-association.mp4'));

        $media = Media::create([
            'institution_id' => $course->institution_id,
            'owner_id' => $course->owner_id,
            'kind' => 'video',
            'title' => 'Le modèle entité-association',
            'path' => 'media/modele-entite-association.mp4',
            'mime' => 'video/mp4',
            'size' => filesize(__DIR__.'/assets/modele-entite-association.mp4'),
            'duration_s' => 96,
            'captions' => file_get_contents(__DIR__.'/assets/modele-entite-association.vtt'),
        ]);

        foreach ([0 => 'Introduction', 7 => 'Écouter le métier', 21 => 'Les entités', 39 => 'Les associations', 56 => 'Les cardinalités', 71 => 'Le cas de la date', 84 => 'À retenir'] as $second => $title) {
            $media->chapters()->create(['at_seconds' => $second, 'title' => $title]);
        }

        // Qualités préparées d'avance : la démonstration de la diffusion adaptative marche sans ffmpeg.
        $renditions = [];

        foreach ([360 => 640, 540 => 960] as $height => $width) {
            foreach (['m3u8', 'mp4'] as $extension) {
                Storage::disk('local')->put("{$media->streamFolder()}/{$height}p.{$extension}", file_get_contents(__DIR__."/assets/modele-entite-association/{$height}p.{$extension}"));
            }

            $rates = Ffmpeg::bandwidth(file_get_contents(__DIR__."/assets/modele-entite-association/{$height}p.m3u8"));
            $renditions[] = ['height' => $height, 'width' => $width, 'bandwidth' => $rates['bandwidth'], 'average' => $rates['average']];
        }

        $media->update(['streaming' => StreamingStatus::Ready, 'streaming_percent' => 100, 'renditions' => $renditions]);

        return $media;
    }

    private function questionBanks(): void
    {
        foreach (require __DIR__.'/Demo/questions.php' as $key => $data) {
            $course = $this->courses[$key];
            $this->banks[$key] = QuestionBank::create([
                'institution_id' => $course->institution_id,
                'course_id' => $course->id,
                'owner_id' => $course->owner_id,
                'title' => $data['title'],
            ]);

            foreach ($data['questions'] as $question) {
                $this->banks[$key]->questions()->create($question);
            }
        }
    }

    private function quizzes(): void
    {
        foreach ([
            'mcd' => ['bdd', 'Quiz : lire un schéma', 'Modélisation', 5, 10],
            'nf' => ['bdd', 'Quiz : normalisation', 'Normalisation', 6, 12],
            'sql' => ['bdd', 'Quiz : SQL', 'SQL', 8, 10],
            'algo' => ['algo', 'Quiz : complexité', 'Complexité', 6, 10],
            'res' => ['res', 'Quiz : sous-réseaux', 'Sous-réseaux', 5, 10],
            'secu' => ['secu', 'Quiz final : sécurité web', null, 8, 12],
        ] as $key => [$course, $title, $theme, $count, $pass]) {
            $this->quizzes[$key] = $this->evaluation($course, $title, EvaluationKind::Quiz, [[$theme, $count]], ['pass_score' => $pass, 'max_attempts' => null]);
        }
    }

    /**
     * @param  list<array{0: string|null, 1: int}>  $draw  [thème, nombre de questions]
     * @param  array<string, mixed>  $attributes
     */
    private function evaluation(string $course, string $title, EvaluationKind $kind, array $draw, array $attributes = []): Evaluation
    {
        return Evaluation::create([
            'course_id' => $this->courses[$course]->id,
            'created_by' => $this->courses[$course]->owner_id,
            'title' => $title,
            'kind' => $kind,
            'status' => EvaluationStatus::Ready,
            'draw_rules' => array_map(fn (array $rule) => ['bank_id' => $this->banks[$course]->id, 'theme' => $rule[0], 'difficulty' => null, 'count' => $rule[1]], $draw),
            ...$attributes,
        ]);
    }

    private function enrollments(): void
    {
        $enroll = app(EnrollLearner::class);
        $everyone = $this->withSalma($this->learners);

        $groupA = $this->courses['bdd']->groups()->create(['name' => 'Groupe A', 'trainer_id' => $this->trainer->id]);
        $groupB = $this->courses['bdd']->groups()->create(['name' => 'Groupe B', 'trainer_id' => $this->colleague->id]);
        $algo = $this->courses['algo']->groups()->create(['name' => 'Promotion 2027', 'trainer_id' => $this->colleague->id]);
        $res = $this->courses['res']->groups()->create(['name' => 'Promotion 2027', 'trainer_id' => $this->colleague->id]);
        $oral = $this->courses['oral']->groups()->create(['name' => 'Session d\'hiver', 'trainer_id' => $this->colleague->id]);
        foreach (['web', 'secu'] as $key) {
            $this->courses[$key]->groups()->create(['name' => 'Session ouverte', 'trainer_id' => $this->trainer->id]);
        }

        // La rentrée inscrit des promotions entières, puis les inscriptions libres arrivent une à une.
        $this->at('-68 days 10:15', fn () => $everyone->values()->each(fn (User $u, int $i) => $enroll($u, $this->courses['bdd'], EnrollmentSource::Import, $i % 2 === 0 ? $groupA : $groupB)));
        $this->at('-60 days 11:40', fn () => $everyone->take(26)->each(fn (User $u) => $enroll($u, $this->courses['algo'], EnrollmentSource::Import, $algo)));
        $this->at('-53 days 15:05', fn () => $everyone->slice(26)->each(fn (User $u) => $enroll($u, $this->courses['algo'], EnrollmentSource::Import, $algo)));
        $this->at('-46 days 09:50', fn () => $everyone->filter(fn (User $u, int $i) => $i % 3 !== 2)->each(fn (User $u) => $enroll($u, $this->courses['res'], EnrollmentSource::Import, $res)));

        // Cours limité à 12 places : les trois derniers attendent.
        foreach ($everyone->slice(5, 15)->values() as $i => $learner) {
            $this->at('-'.(38 - $i * 2).' days 16:20', fn () => $enroll($learner, $this->courses['oral'], EnrollmentSource::Individual, $oral));
        }

        $this->courses['web']->accessCodes()->create(['code' => 'LARAVEL-27', 'quota' => 30, 'expires_at' => now()->addMonths(8)]);
        $this->courses['oral']->accessCodes()->create(['code' => 'ORAL-HIVER', 'quota' => 12, 'expires_at' => now()->addMonths(6)]);
    }

    /** Fait avancer chacun à son rythme, avec quelques décrocheurs. */
    private function learning(): void
    {
        $record = app(RecordLessonActivity::class);
        $courses = ['bdd' => ['besoin', 'mcd', 'df', 'nf', 'select', 'join', 'agg'], 'algo' => ['cx', 'rec', 'tri', 'arb', 'hash'], 'res' => ['ip', 'tcp', 'http']];

        foreach ($this->learners as $i => $learner) {
            // Une personne sur sept a cessé de venir.
            $isDropout = $i % 7 === 5;
            $pace = $isDropout ? 0.2 : 0.45 + $this->simulator->ability($learner) * 0.5;

            foreach ($courses as $courseKey => $keys) {
                if (! $learner->isEnrolledIn($this->courses[$courseKey])) {
                    continue;
                }

                $done = array_slice($keys, 0, (int) max(1, round(count($keys) * min(1, max(0.1, $pace + mt_rand(-10, 10) / 100)))));
                // Les leçons s'étalent du 44e jour jusqu'à la dernière visite, récente sauf pour un décrocheur.
                $last = $isDropout ? mt_rand(22, 34) : mt_rand(0, mt_rand(2, 11));

                foreach ($done as $n => $key) {
                    $daysAgo = count($done) === 1 ? $last : (int) round(44 - (44 - $last) * $n / (count($done) - 1));
                    $this->at("-{$daysAgo} days -".mt_rand(0, 600).' minutes', fn () => $record($learner, $this->courses[$courseKey], $this->lessons["{$courseKey}.{$key}"], 30, completed: true));
                }
            }
        }

        // Le temps passé est cumulé par petits signaux ; ici on le pose directement.
        LessonProgress::query()->each(fn (LessonProgress $p) => $p->update(['time_spent_s' => mt_rand(300, 1500)]));
    }

    /** Un examen terminé, corrigé, publié, avec ses statistiques et une note rectifiée. */
    private function pastExam(): void
    {
        $exam = $this->evaluation('bdd', 'Examen de mi-parcours', EvaluationKind::Exam, [['Modélisation', 5], ['Normalisation', 5], ['Rédaction', 1]], [
            'opens_at' => now(), 'closes_at' => now()->addHours(3), 'duration_min' => 60, 'secure_mode' => true,
            'instructions' => 'Aucun document autorisé. Calculatrice interdite.',
        ]);
        $exam->rooms()->create(['name' => 'Amphi 1', 'proctor_id' => $this->proctor->id, 'capacity' => 60]);
        $this->courses['bdd']->gradingComponents()->create(['kind' => 'evaluation', 'evaluation_id' => $exam->id, 'label' => 'Examen de mi-parcours', 'weight' => 30]);

        $attempts = $this->simulateCandidates($exam, $this->withSalma($this->learners));
        // Deux copies se ressemblent beaucoup trop : le jury devra trancher.
        $this->simulator->plantSimilarCopies($attempts->slice(1));

        $attempts->each(fn (Attempt $a) => app(SubmitAttempt::class)($a));
        $this->gradeOpenQuestions($exam, $this->trainer);
        AnalyzeEvaluation::dispatchSync($exam);

        Date::setTestNow(CarbonImmutable::now()->addDays(4));
        app(ValidateGrades::class)($this->courses['bdd'], $exam->id, $this->manager);
        app(PublishGrades::class)($this->courses['bdd'], $exam->id, $this->manager);

        $grade = Grade::where('evaluation_id', $exam->id)->where('user_id', $this->learners[2]->id)->sole();
        app(RectifyGrade::class)($grade, min(20, $grade->value + 1.5), 'Une réponse juste à la question 4 n\'avait pas été comptée.', $this->manager);

        $appeal = Grade::where('evaluation_id', $exam->id)->where('user_id', $this->learners[6]->id)->sole();
        $appeal->appeals()->create(['user_id' => $appeal->user_id, 'message' => 'Bonjour, à la question rédigée j\'ai bien donné un exemple de dépendance transitive, mais ce critère est noté zéro. Pouvez-vous revoir ma copie ?']);
    }

    /** Un examen terminé dont les copies attendent encore des correcteurs, en double correction. */
    private function examToGrade(): void
    {
        $exam = $this->evaluation('algo', 'Contrôle : complexité et structures', EvaluationKind::Exam, [['Complexité', 5], ['Structures', 4], ['Rédaction', 1]], [
            'opens_at' => now(), 'closes_at' => now()->addHours(2), 'duration_min' => 45, 'double_marking' => true, 'marking_gap' => 1.5,
        ]);
        $exam->rooms()->create(['name' => 'Salle B12', 'proctor_id' => $this->proctor->id, 'capacity' => 40]);
        $this->courses['algo']->gradingComponents()->createMany([
            ['kind' => 'evaluation', 'evaluation_id' => $exam->id, 'label' => 'Contrôle', 'weight' => 80],
            ['kind' => 'participation', 'label' => 'Participation', 'weight' => 20],
        ]);
        // Karim corrige aussi en algorithmique, comme second correcteur.
        $this->courses['algo']->groups()->create(['name' => 'Soutien', 'trainer_id' => $this->trainer->id]);

        $attempts = $this->simulateCandidates($exam, $this->withSalma($this->learners->take(18)));
        $attempts->each(fn (Attempt $a) => app(SubmitAttempt::class)($a));

        $omar = $this->user('Omar Lahlou', 'omar.lahlou@eduflow.test', Role::Trainer);
        $this->courses['algo']->groups()->create(['name' => 'Rattrapage', 'trainer_id' => $omar->id]);

        // Leïla a corrigé douze copies. Omar en a relu quatre et contredit la première : Karim devra arbitrer.
        $toGrade = AttemptQuestion::whereIn('attempt_id', $attempts->take(12)->pluck('id'))->whereNull('score')->with('question', 'attempt.user')->get();
        $toGrade->each(fn (AttemptQuestion $item) => $this->correct($item, $this->colleague));
        $toGrade->take(4)->each(fn (AttemptQuestion $item, int $i) => $this->correct($item, $omar, $i === 0 ? -0.6 : -0.05));
        AnalyzeEvaluation::dispatchSync($exam);
    }

    /** Les épreuves de la démonstration : un examen ouvert, un devoir en cours, un examen à venir. */
    private function openExams(): void
    {
        $final = $this->evaluation('bdd', 'Examen final : SQL et transactions', EvaluationKind::Exam, [['SQL', 5], ['Transactions', 3], ['Requête', 1]], [
            'opens_at' => now()->subMinutes(20), 'closes_at' => now()->addHours(12), 'duration_min' => 60, 'secure_mode' => true, 'double_marking' => false,
            'access_rule' => ['score_at_least' => ['evaluation' => $this->quizzes['nf']->id, 'min' => 12]],
            'instructions' => "Aucun document autorisé. Répondez aux questions dans l'ordre de votre choix.\nLes requêtes s'écrivent en SQL standard, sans tenir compte des majuscules.",
        ]);
        $rooms = [
            $final->rooms()->create(['name' => 'Amphi 1', 'proctor_id' => $this->proctor->id, 'capacity' => 20]),
            $final->rooms()->create(['name' => 'Salle B12', 'proctor_id' => $this->proctor->id, 'capacity' => 20]),
        ];
        $this->courses['bdd']->gradingComponents()->createMany([
            ['kind' => 'evaluation', 'evaluation_id' => $final->id, 'label' => 'Examen final', 'weight' => 50],
            ['kind' => 'participation', 'label' => 'Participation', 'weight' => 20],
        ]);

        // Quelques candidats ont déjà commencé, pour que la salle ne soit pas vide.
        $final->update(['access_rule' => null]);
        $this->at('-12 minutes', function () use ($final, $rooms): void {
            $started = $this->learners->slice(12, 22)->values()->map(fn (User $u) => app(StartAttempt::class)($final, $u, mt_rand()));
            $started->each(fn (Attempt $a) => $this->simulator->answer($a, share: mt_rand(20, 80) / 100));
            foreach ([[2, IncidentType::TabHidden], [2, IncidentType::WindowBlur], [5, IncidentType::Paste], [9, IncidentType::FullscreenExit]] as [$i, $type]) {
                app(ReportIncident::class)($started[$i], $type);
            }
            $rooms[0]->messages()->create(['author_id' => $this->proctor->id, 'body' => 'Bon courage à toutes et à tous. Pensez à relire vos requêtes.']);
        });
        // La formule de la note finale est maintenant complète : les moyennes provisoires sont recalculées.
        $this->withSalma($this->learners)->each(fn (User $u) => app(RefreshFinalGrade::class)($this->courses['bdd'], $u));
        $final->update(['access_rule' => ['score_at_least' => ['evaluation' => $this->quizzes['nf']->id, 'min' => 12]]]);

        $this->evaluation('bdd', 'Devoir : la base d\'une bibliothèque', EvaluationKind::Assignment, [['Conception', 1]], [
            'opens_at' => now()->subDays(2), 'closes_at' => now()->addDays(9), 'duration_min' => null, 'max_attempts' => 1,
            'instructions' => 'Déposez votre schéma entité-association. Il sera noté sur 20.',
        ]);

        $upcoming = $this->evaluation('res', 'Examen : adressage et transport', EvaluationKind::Exam, [['Sous-réseaux', 8], ['Transport', 4], ['Web', 4]], [
            'opens_at' => now()->addDays(5)->setTime(9, 0), 'closes_at' => now()->addDays(5)->setTime(12, 0), 'duration_min' => 90, 'secure_mode' => true,
        ]);
        $upcoming->rooms()->create(['name' => 'Amphi 1', 'proctor_id' => $this->proctor->id, 'capacity' => 60]);
        $this->courses['res']->gradingComponents()->create(['kind' => 'evaluation', 'evaluation_id' => $upcoming->id, 'label' => 'Examen', 'weight' => 100]);
    }

    /** Une classe passée avec sa feuille de présence et sa rediffusion, une autre à ouvrir pendant la démonstration. */
    private function liveClasses(): void
    {
        $course = $this->courses['bdd'];
        $opened = CarbonImmutable::now()->modify('-5 days 10:00');
        $past = LiveSession::create([
            'course_id' => $course->id,
            'host_id' => $this->trainer->id,
            'title' => 'Du schéma aux tables, en direct',
            'description' => 'Nous partons d\'un énoncé et nous dessinons le schéma ensemble.',
            'starts_at' => $opened,
            'duration_min' => 45,
            'is_recorded' => true,
            'opened_at' => $opened->addMinutes(2),
            'closed_at' => $opened->addMinutes(48),
            'recording_id' => Media::where('kind', 'video')->value('id'),
        ]);

        foreach ($this->withSalma($this->learners)->values() as $i => $learner) {
            if ($i % 9 === 7) {
                continue;
            }

            $late = $i === 0 ? 0 : mt_rand(0, 6);
            $minutes = $i % 6 === 5 ? mt_rand(8, 22) : mt_rand(38, 46 - $late);
            $past->attendances()->create([
                'user_id' => $learner->id,
                'joined_at' => $past->opened_at->addMinutes($late),
                'last_seen_at' => $past->opened_at->addMinutes($late + $minutes),
                'seconds' => $minutes * 60 + mt_rand(0, 50),
                'consented_at' => $past->opened_at->addMinutes($late),
            ]);
        }

        LiveSession::create([
            'course_id' => $course->id,
            'host_id' => $this->trainer->id,
            'title' => 'Dernières questions avant l\'examen',
            'starts_at' => now()->addMinutes(30),
            'duration_min' => 60,
            'is_recorded' => true,
        ]);
    }

    private function commerce(): void
    {
        Date::setTestNow(CarbonImmutable::now()->subDays(75));
        $pack = Offer::create(['institution_id' => $this->safi->id, 'kind' => 'pack', 'title' => 'Pack bureau efficace', 'description' => 'Deux formations courtes pour présenter des chiffres et les défendre à l\'oral.', 'price_cents' => 35000]);
        $pack->courses()->attach([$this->courses['xls']->id, $this->courses['oral']->id]);

        foreach ([['Pass mensuel', 19900, 'month'], ['Pass annuel', 189000, 'year']] as [$title, $price, $interval]) {
            Offer::create(['institution_id' => $this->safi->id, 'kind' => 'subscription', 'title' => $title, 'description' => 'Toutes les formations payantes, tant que le pass est actif.', 'price_cents' => $price, 'interval' => $interval])
                ->courses()->attach([$this->courses['secu']->id, $this->courses['xls']->id]);
        }

        Coupon::create(['institution_id' => $this->safi->id, 'code' => 'RENTREE20', 'percent_off' => 20, 'max_uses' => 50, 'expires_at' => now()->addMonths(3)]);

        Date::setTestNow();

        // Des ventes réparties sur dix semaines, de plus en plus nombreuses, pour le tableau de bord.
        $gateway = app(SimulatedGateway::class);
        $items = [$this->courses['secu'], $this->courses['xls'], $pack];

        for ($n = 0; $n < 34; $n++) {
            $daysAgo = (int) round(68 * (1 - ($n / 33) ** 0.7));
            [$buyer, $item] = [$this->learners[($n * 7 + 3) % 38], $items[intdiv($n, 2) % 3]];

            if ($item instanceof Course && $buyer->isEnrolledIn($item)) {
                continue;
            }

            $this->at("-{$daysAgo} days -".mt_rand(0, 900).' minutes', function () use ($gateway, $buyer, $item, $n): void {
                $order = app(PlaceOrder::class)($buyer, $item, $n % 5 === 0 ? 'RENTREE20' : null);
                app(SettleOrder::class)($gateway->parseNotification(...$gateway->simulateNotification($order, $n % 9 !== 7)));
            });
        }
    }

    private function community(): void
    {
        foreach ([
            ['-1 day', $this->manager, 'Examens de fin de semestre', 'Les convocations sont en ligne. Présentez-vous dix minutes avant l\'ouverture de l\'épreuve, avec votre matricule.', null],
            ['-2 days', $this->trainer, 'Correction du mi-parcours', 'Les notes sont publiées. J\'ai ajouté une explication à chaque question ratée par plus de la moitié d\'entre vous.', 'bdd'],
        ] as [$when, $author, $title, $body, $course]) {
            $this->at($when, fn () => Announcement::create(['institution_id' => $this->safi->id, 'author_id' => $author->id, 'title' => $title, 'body' => $body, 'course_id' => $course ? $this->courses[$course]->id : null]));
        }

        $threads = [
            ['LEFT JOIN renvoie plus de lignes que prévu', [
                [1, 'Bonjour, ma requête renvoie 47 lignes alors que la table étudiant en contient 39. Je pensais que LEFT JOIN gardait seulement les lignes de gauche ?'],
                [5, 'Il garde toutes les lignes de gauche, mais il en crée une par correspondance à droite. Un étudiant inscrit à deux modules apparaît deux fois.'],
                ['trainer', 'Exactement. Si vous voulez une ligne par étudiant, regroupez : `GROUP BY e.id`, et comptez avec `COUNT(i.id)`.'],
                [1, 'Compris, merci ! C\'était bien ça.'],
            ], 1],
            ['Différence entre 2FN et 3FN', [
                [8, 'J\'ai du mal à voir la différence entre les deux. Quelqu\'un a une astuce ?'],
                [14, '2FN : on regarde les morceaux de la clé. 3FN : on regarde ce qui n\'est pas dans la clé. Ça m\'a aidée.'],
            ], null],
            ['Groupe de révision samedi matin', [
                [2, 'On se retrouve à la bibliothèque samedi à 10 h pour refaire les exercices sur les jointures. Qui vient ?'],
                [9, 'Moi !'],
                [17, 'J\'amène les croissants.'],
            ], null],
        ];

        foreach ($threads as $n => [$title, $posts, $solution]) {
            $start = CarbonImmutable::now()->subDays(5 - $n)->subHours(3);
            $thread = $this->courses['bdd']->threads()->create(['user_id' => $this->learners[$posts[0][0]]->id, 'title' => $title, 'is_pinned' => $n === 0, 'last_post_at' => $start->addHours(count($posts))]);
            $thread->forceFill(['created_at' => $start])->save();

            foreach ($posts as $i => [$who, $body]) {
                $post = $thread->posts()->create(['user_id' => $who === 'trainer' ? $this->trainer->id : $this->learners[$who]->id, 'body' => $body]);
                $post->forceFill(['created_at' => $start->addMinutes($i * 47)])->save();
                $voters = $this->learners->slice(20, $i === 1 ? 6 : ($who === 'trainer' ? 9 : 0));
                $post->voters()->attach($voters->pluck('id'));
                $post->update(['votes_count' => $voters->count()]);

                if ($solution !== null && $who === 'trainer') {
                    $thread->update(['solution_post_id' => $post->id]);
                }
            }
        }
    }

    /** Barème et badges du cours principal, puis les badges que chacun a déjà gagnés. */
    private function rewards(): void
    {
        $course = $this->courses['bdd'];
        $course->update(['points' => Scoreboard::DEFAULTS]);

        foreach ([
            ['Premiers pas', 'lesson', 3, 'book', 'blue'],
            ['Quiz en poche', 'quiz', 2, 'check', 'green'],
            ['Cent points', 'points', 100, 'star', 'red'],
            ['Entraide', 'solution', 1, 'handshake', 'amber'],
            ['Toujours là', 'live', 3, 'calendar', 'blue'],
        ] as [$title, $criterion, $threshold, $icon, $tone]) {
            $course->badges()->create(compact('title', 'criterion', 'threshold', 'icon', 'tone'));
        }

        $this->at('-1 day', fn () => $course->enrollments()->with('user')->get()
            ->each(fn (Enrollment $enrollment) => app(AwardBadges::class)($enrollment->user, $course)));
    }

    /** Messagerie : une conversation en cours avec le formateur, et des messages qui attendent d'être lus. */
    private function messages(): void
    {
        $send = app(SendPrivateMessage::class);

        foreach ([
            ['-1 day 18:20', $this->salma, $this->trainer, 'Bonsoir Monsieur, dans l\'exercice 3, je ne vois pas pourquoi on décompose la table Emprunt. Elle est déjà en 2FN, non ?'],
            ['-1 day 19:05', $this->trainer, $this->salma, 'Bonsoir Salma. Elle est en 2FN, oui. Mais regardez la ville de l\'adhérent : elle dépend du code postal, pas de l\'emprunt. C\'est ce qui empêche la 3FN.'],
            ['-1 day 19:12', $this->salma, $this->trainer, 'D\'accord, c\'est la dépendance transitive ! Merci beaucoup.'],
            ['-1 day 19:14', $this->trainer, $this->salma, 'Exactement. On en reparle à la prochaine classe en direct, venez avec votre schéma.'],
            ['-3 hours', $this->manager, $this->trainer, 'Bonjour Karim, l\'Amphi 1 et la salle B12 sont confirmés pour l\'examen final.'],
            ['-2 hours', $this->learners[0], $this->salma, 'Salut Salma, tu as ton schéma de la bibliothèque ? J\'hésite entre une association et une entité pour l\'emprunt.'],
            ['-70 minutes', $this->learners[1], $this->trainer, 'Bonjour Monsieur, je serai dans le train pendant la classe en direct. La rediffusion sera disponible ce soir ?'],
        ] as [$when, $from, $to, $body]) {
            $this->at($when, fn () => $send(Conversation::between($from, $to), $from, $body));
        }
    }

    /** Salma, l'apprenante de la démonstration : assez avancée pour passer l'examen, pas encore pour tout ouvrir. */
    private function showcaseLearner(): void
    {
        $record = app(RecordLessonActivity::class);

        $this->at('-9 days 18:20', function () use ($record): void {
            $record($this->salma, $this->courses['algo'], $this->lessons['algo.cx'], 30, completed: true);
            $record($this->salma, $this->courses['res'], $this->lessons['res.ip'], 30, completed: true);
            $record($this->salma, $this->courses['bdd'], $this->lessons['bdd.besoin'], 30, completed: true);
        });

        // Un cours de formation continue déjà validé : son certificat est prêt.
        $this->at('-4 days 20:45', function () use ($record): void {
            app(EnrollLearner::class)($this->salma, $this->courses['xls'], EnrollmentSource::Purchase);
            $record($this->salma, $this->courses['xls'], $this->lessons['xls.tab'], 30, completed: true);
            $record($this->salma, $this->courses['xls'], $this->lessons['xls.tcd'], 30, completed: true);
        });

        $this->at('-2 days 17:10', function () use ($record): void {
            $record($this->salma, $this->courses['bdd'], $this->lessons['bdd.df'], 30, completed: true);
            $record($this->salma, $this->courses['bdd'], $this->lessons['bdd.nf'], 30, completed: true);
            $this->passQuiz($this->quizzes['mcd']);
            $this->passQuiz($this->quizzes['nf']);
        });

        // Vidéo commencée : elle reprendra à la 43e seconde.
        $this->at('-1 hour', fn () => $record($this->salma, $this->courses['bdd'], $this->lessons['bdd.mcd'], 25, 43.0));
    }

    private function passQuiz(Evaluation $quiz): void
    {
        $attempt = app(StartAttempt::class)($quiz, $this->salma, mt_rand());
        // Au-delà de 1, le candidat ne se trompe plus.
        $this->simulator->answer($attempt, ability: 2.0);
        app(SubmitAttempt::class)($attempt);
    }

    /**
     * @param  Collection<int, User>  $candidates
     * @return Collection<int, Attempt>
     */
    private function simulateCandidates(Evaluation $exam, Collection $candidates): Collection
    {
        return $candidates->values()->map(function (User $user) use ($exam): Attempt {
            $attempt = app(StartAttempt::class)($exam, $user, mt_rand());
            $this->simulator->answer($attempt);

            if (mt_rand(1, 6) === 1) {
                app(ReportIncident::class)($attempt, IncidentType::WindowBlur);
            }

            return $attempt;
        });
    }

    /**
     * @param  Collection<int, User>  $learners
     * @return Collection<int, User>
     */
    private function withSalma(Collection $learners): Collection
    {
        return collect([$this->salma])->concat($learners);
    }

    /** Note chaque critère selon le niveau du candidat ; `$bias` rend un correcteur plus sévère ou plus généreux. */
    private function correct(AttemptQuestion $item, User $grader, float $bias = 0): void
    {
        $ability = $this->simulator->ability($item->attempt->user);
        $level = min(1, max(0, $ability + 0.05 + $bias));
        $scores = array_map(fn (array $criterion) => round($criterion['points'] * $level * 2) / 2, $item->question->rubric);

        $comment = $bias < -0.3 ? 'Les coûts sont affirmés, pas démontrés : je ne compte que la conclusion.' : $this->simulator->essay($item->question, $ability)[1] ?? null;

        app(SubmitCorrection::class)($item, $grader, array_sum($scores), $scores, $comment);
    }

    private function gradeOpenQuestions(Evaluation $exam, User $grader): void
    {
        AttemptQuestion::whereIn('attempt_id', $exam->attempts()->pluck('id'))->whereNull('score')->with('question', 'attempt.user')->get()
            ->each(fn (AttemptQuestion $item) => $this->correct($item, $grader));
    }
}
