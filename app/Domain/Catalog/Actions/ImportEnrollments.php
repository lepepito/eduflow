<?php

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Enums\EnrollmentSource;
use App\Domain\Catalog\Enums\EnrollmentStatus;
use App\Domain\Catalog\Models\Course;
use App\Domain\Catalog\Models\Group;
use App\Domain\Identity\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Inscription d'un groupe entier par fichier CSV (A3).
 * Colonnes attendues : nom, email, et matricule en option. Les comptes manquants sont créés.
 */
final class ImportEnrollments
{
    public function __construct(private readonly EnrollLearner $enroll) {}

    /** @return array{enrolled: int, waitlisted: int, created: int, errors: list<string>} */
    public function __invoke(Course $course, Group $group, string $csv): array
    {
        $report = ['enrolled' => 0, 'waitlisted' => 0, 'created' => 0, 'errors' => []];

        foreach ($this->rows($csv) as $line => $row) {
            $validator = Validator::make($row, [
                'nom' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255'],
                'matricule' => ['nullable', 'string', 'max:50'],
            ]);

            if ($validator->fails()) {
                $report['errors'][] = "Ligne {$line} : ".$validator->errors()->first();

                continue;
            }

            $user = User::where('email', Str::lower($row['email']))->first();

            if ($user !== null && $user->institution_id !== $course->institution_id) {
                $report['errors'][] = "Ligne {$line} : {$row['email']} appartient à un autre établissement.";

                continue;
            }

            if ($user === null) {
                $user = User::create([
                    'institution_id' => $course->institution_id,
                    'name' => $row['nom'],
                    'email' => Str::lower($row['email']),
                    'registration_number' => $row['matricule'] ?? null,
                    // Mot de passe inconnu de tous : l'apprenant le définit par « mot de passe oublié ».
                    'password' => Str::random(40),
                ]);
                $user->assignRole(Role::Learner);
                $report['created']++;
            }

            $enrollment = ($this->enroll)($user, $course, EnrollmentSource::Import, $group);
            $report[$enrollment->status === EnrollmentStatus::Waitlisted ? 'waitlisted' : 'enrolled']++;
        }

        return $report;
    }

    /** @return iterable<int, array<string, string|null>> */
    private function rows(string $csv): iterable
    {
        $lines = preg_split('/\R/u', trim(preg_replace('/^\xEF\xBB\xBF/', '', $csv))) ?: [];
        // Excel en français exporte avec des points-virgules.
        $separator = substr_count($lines[0] ?? '', ';') > substr_count($lines[0] ?? '', ',') ? ';' : ',';
        $header = array_map(
            fn (string $cell) => Str::of($cell)->ascii()->lower()->trim()->replace(['e-mail', 'mail'], 'email')->replace('eemail', 'email')->toString(),
            str_getcsv(array_shift($lines) ?? '', $separator, '"', ''),
        );

        foreach ($lines as $index => $line) {
            if (trim($line) === '') {
                continue;
            }

            $cells = array_map(trim(...), str_getcsv($line, $separator, '"', ''));

            yield $index + 2 => array_combine($header, array_slice(array_pad($cells, count($header), null), 0, count($header)));
        }
    }
}
