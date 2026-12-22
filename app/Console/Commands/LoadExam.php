<?php

namespace App\Console\Commands;

use App\Domain\Assessment\Models\Answer;
use App\Domain\Assessment\Models\Attempt;
use App\Domain\Assessment\Models\Evaluation;
use App\Domain\Assessment\Models\Question;
use App\Domain\Assessment\Models\QuestionBank;
use App\Domain\Catalog\Models\Course;
use App\Domain\Identity\Enums\Role;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Http\Request;
use Illuminate\Process\InvokedProcess;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\LazyCollection;
use Illuminate\Support\Str;
use RuntimeException;
use SplFileObject;

/**
 * Simulateur de charge d'examen. Fait passer une épreuve entière à des milliers de candidats, puis relit la
 * base pour prouver qu'aucune réponse n'est perdue. Travaille toujours sur une base à part, vidée à chaque fois.
 */
#[Signature('load:exam
    {--candidates=100 : Nombre de candidats}
    {--minutes=5 : Durée de l\'épreuve}
    {--arrival=1 : Minutes pendant lesquelles les candidats entrent en salle}
    {--questions=40 : Questions par copie}
    {--written=4 : Parmi elles, questions à rédiger}
    {--url= : Serveur à charger, dont la base finit par _charge. Sans cette option, un serveur est lancé ici}')]
#[Description('Simule une épreuve entière et vérifie qu\'aucune réponse n\'est perdue')]
class LoadExam extends Command
{
    private const SUFFIX = '_charge';

    private const PORT = 8020;

    private const ROOM_SIZE = 30;

    public function handle(): int
    {
        $database = $this->useSeparateDatabase();

        if ($database === null) {
            $this->error('Le serveur à charger doit travailler sur une base à part, dont le nom finit par '.self::SUFFIX.'.');

            return self::FAILURE;
        }

        $this->components->task("Vider la base {$database}", function (): void {
            // Permis même en production, puisque cette base ne sert qu'à la simulation.
            DB::prohibitDestructiveCommands(false);
            $this->callSilently('migrate:fresh', ['--force' => true]) === 0 || throw new RuntimeException('La base ne peut pas être vidée.');
        });

        $plan = [];
        $this->components->task('Préparer les candidats', function () use (&$plan): void {
            $plan = $this->prepare();
        });
        Storage::disk('local')->put('charge/plan.json', (string) json_encode($plan));

        $server = $this->option('url') ? null : $this->startServer($database);

        try {
            $result = Process::forever()->path(base_path())->run(
                ['node', 'tests/Load/exam.mjs', ...array_map(Storage::disk('local')->path(...), ['charge/plan.json', 'charge/copies.ndjson', 'charge/rapport.json'])],
                fn (string $type, string $output) => $this->output->write($output),
            );
        } finally {
            $server?->stop();
        }

        if ($result->failed()) {
            return self::FAILURE;
        }

        return $this->report() ? self::SUCCESS : self::FAILURE;
    }

    private function useSeparateDatabase(): ?string
    {
        $connection = config()->string('database.default');
        $current = config()->string("database.connections.{$connection}.database");
        [$name, $extension] = [Str::before($current, '.sqlite'), Str::endsWith($current, '.sqlite') ? '.sqlite' : ''];
        $isSeparate = Str::endsWith($name, self::SUFFIX);

        if ($this->option('url') && ! $isSeparate) {
            return null;
        }

        $database = $isSeparate ? $current : $name.self::SUFFIX.$extension;
        config(["database.connections.{$connection}.database" => $database]);
        DB::purge();

        return $database;
    }

    private function startServer(string $database): InvokedProcess
    {
        $server = Process::forever()->path(base_path())->env([
            'APP_URL' => $this->url(),
            'DB_DATABASE' => $database,
            'BROADCAST_CONNECTION' => 'null',
            // Plusieurs processus sous Linux et macOS ; le serveur de PHP n'en a qu'un sous Windows.
            'PHP_CLI_SERVER_WORKERS' => 4,
        ])->start(['php', 'artisan', 'serve', '--port='.self::PORT, '--no-reload']);

        retry(50, fn () => Http::timeout(2)->get($this->url().'/up')->throw(), 200);

        return $server;
    }

    private function url(): string
    {
        return $this->option('url') ?: 'http://127.0.0.1:'.self::PORT;
    }

    /** @return array<string, mixed> */
    private function prepare(): array
    {
        $count = (int) $this->option('candidates');
        $course = Course::factory()->published()->create(['title' => 'Simulation de charge']);
        $evaluation = $this->evaluation($course);
        $ids = $this->learners($course, $count);
        $proctor = User::factory()->role(Role::Proctor)->create(['institution_id' => $course->institution_id]);
        $rooms = collect(range(1, (int) ceil($count / self::ROOM_SIZE)))->map(fn (int $n) => $evaluation->rooms()->create([
            'name' => "Salle {$n}",
            'capacity' => self::ROOM_SIZE,
            'proctor_id' => $proctor->id,
        ])->id);

        return [
            'url' => $this->url(),
            'evaluation' => $evaluation->id,
            'arrival_ms' => (int) ((float) $this->option('arrival') * 60_000),
            'seed' => 20_261_222,
            'inertia_version' => app(HandleInertiaRequests::class)->version(Request::create('/')) ?? '',
            'cookie_name' => rawurlencode(config()->string('session.cookie')),
            'candidates' => $ids->map($this->signIn(...))->all(),
            'proctors' => $rooms->map(fn (int $room) => ['room' => $room, 'cookie' => $this->signIn($proctor->id)])->all(),
        ];
    }

    private function evaluation(Course $course): Evaluation
    {
        $bank = QuestionBank::factory()->create(['course_id' => $course->id]);
        $total = (int) $this->option('questions');
        $written = min($total, (int) $this->option('written'));
        Question::factory()->count($total - $written)->create(['bank_id' => $bank->id, 'theme' => 'Choix']);
        Question::factory()->open()->count($written)->create(['bank_id' => $bank->id, 'theme' => 'Rédaction']);

        return Evaluation::factory()->create([
            'course_id' => $course->id,
            'title' => 'Épreuve de charge',
            'duration_min' => (int) $this->option('minutes'),
            'opens_at' => now()->subMinute(),
            'closes_at' => now()->addMinutes((int) $this->option('minutes') + (int) ceil((float) $this->option('arrival')) + 30),
            'draw_rules' => array_filter([
                ['bank_id' => $bank->id, 'theme' => 'Choix', 'difficulty' => null, 'count' => $total - $written],
                $written ? ['bank_id' => $bank->id, 'theme' => 'Rédaction', 'difficulty' => null, 'count' => $written] : null,
            ]),
        ]);
    }

    /**
     * Insertion par lots : créer 8 000 comptes un par un prendrait plusieurs minutes.
     *
     * @return LazyCollection<int, int>
     */
    private function learners(Course $course, int $count): LazyCollection
    {
        $group = $course->groups()->create(['name' => 'Promotion', 'trainer_id' => $course->owner_id]);
        $model = User::factory()->make(['institution_id' => $course->institution_id]);
        $role = DB::table('roles')->where('name', Role::Learner->value)->value('id');

        foreach (array_chunk(range(1, $count), 500) as $numbers) {
            User::insert(array_map(fn (int $n) => [
                'institution_id' => $course->institution_id,
                'name' => "Candidat {$n}",
                'email' => "candidat-{$n}@charge.test",
                'password' => $model->password,
                'email_verified_at' => now(),
                'last_seen_at' => now(),
            ], $numbers));
        }

        $learners = User::where('email', 'like', 'candidat-%@charge.test');
        DB::table('model_has_roles')->insertUsing(
            ['role_id', 'model_type', 'model_id'],
            $learners->clone()->toBase()->selectRaw('?, ?, id', [$role, (new User)->getMorphClass()]),
        );
        DB::table('enrollments')->insertUsing(
            ['user_id', 'course_id', 'group_id', 'source', 'status'],
            $learners->clone()->toBase()->selectRaw('id, ?, ?, ?, ?', [$course->id, $group->id, 'manual', 'active']),
        );

        return $learners->toBase()->orderBy('id')->select('id')->cursor()->map(fn (object $row) => (int) $row->id)->remember();
    }

    /** Ouvre une session comme le ferait la page de connexion, et rend son cookie. */
    private function signIn(int $userId): string
    {
        /** @var SessionGuard $guard */
        $guard = Auth::guard('web');
        $session = Session::driver();
        $session->flush();
        $session->regenerate();
        $session->put($guard->getName(), $userId);
        $session->save();

        return rawurlencode(Crypt::encrypt(CookieValuePrefix::create($session->getName(), Crypt::getKey()).$session->getId(), serialize: false));
    }

    /** Compare chaque réponse donnée à ce que la base a gardé. */
    private function report(): bool
    {
        [$copies, $answers, $lost] = [0, 0, 0];

        foreach (LazyCollection::make(fn () => yield from new SplFileObject(Storage::disk('local')->path('charge/copies.ndjson')))->filter(fn ($line) => trim($line) !== '')->chunk(200) as $lines) {
            $given = $lines->map(fn (string $line) => json_decode($line, true))->keyBy('attempt');
            $kept = Answer::whereIn('attempt_id', $given->keys())->get(['attempt_id', 'question_id', 'seq', 'value'])->groupBy('attempt_id');

            foreach ($given as $attemptId => $copy) {
                $saved = ($kept[$attemptId] ?? collect())->keyBy('question_id');
                $copies++;

                foreach ($copy['answers'] as [$question, $seq, $value]) {
                    $answers++;
                    $lost += $saved->has($question) && $saved[$question]->seq === $seq && $saved[$question]->value === $value ? 0 : 1;
                }
            }
        }

        $report = [
            'candidates' => (int) $this->option('candidates'),
            'minutes' => (int) $this->option('minutes'),
            'copies' => $copies,
            'answers' => $answers,
            'lost_answers' => $lost,
            'moved_deadlines' => $this->movedDeadlines(),
            ...Storage::disk('local')->json('charge/rapport.json') ?? [],
        ];
        Storage::disk('local')->put('charge/rapport.json', (string) json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $this->show($report);

        return $lost === 0 && $copies === $report['candidates'] && $report['moved_deadlines'] === 0;
    }

    /** Une coupure ne donne ni ne retire une seconde : chaque échéance reste au début de la copie plus la durée. */
    private function movedDeadlines(): int
    {
        return Attempt::withoutGlobalScopes()->lazyById()
            ->filter(fn (Attempt $attempt) => ! $attempt->started_at->addMinutes((int) $this->option('minutes'))->equalTo($attempt->deadline_at))
            ->count();
    }

    /** @param array<string, mixed> $report */
    private function show(array $report): void
    {
        $labels = [
            'save' => 'Écrire une réponse',
            'heartbeat' => 'Signe de vie',
            'start' => "Commencer l'épreuve",
            'open' => 'Ouvrir la copie',
            'submit' => 'Remettre la copie',
            'proctor' => 'Plan de salle',
        ];
        $this->newLine();
        $this->table(['Appel', 'Nombre', 'p50 (ms)', 'p95 (ms)', 'p99 (ms)', 'max (ms)'], collect($labels)->map(
            fn (string $label, string $kind) => [$label, ...array_values($report['calls'][$kind])],
        )->all());

        $this->components->twoColumnDetail('Candidats, copies remises', "{$report['candidates']}, {$report['copies']}");
        $this->components->twoColumnDetail('Réponses vérifiées en base', (string) $report['answers']);
        $this->components->twoColumnDetail('Réponses perdues', (string) $report['lost_answers']);
        $this->components->twoColumnDetail('Échéances déplacées', (string) $report['moved_deadlines']);
        $this->components->twoColumnDetail('Coupures de 90 s, confirmations perdues', "{$report['cuts']}, {$report['lost_confirmations']}");
        $this->components->twoColumnDetail('Écart de minuterie, au plus', "{$report['clock_drift_ms']['max']} ms");
        $this->components->twoColumnDetail('Débit moyen', "{$report['per_s']} appels par seconde");
        $this->components->twoColumnDetail('Échecs réseau ou serveur', $report['failures'] === [] ? 'aucun' : (string) json_encode($report['failures'], JSON_UNESCAPED_UNICODE));
        $this->components->info('Rapport complet : '.Storage::disk('local')->path('charge/rapport.json'));
    }
}
