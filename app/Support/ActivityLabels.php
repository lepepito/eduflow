<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;

/** Traduit les actions du journal en phrases lisibles. */
final class ActivityLabels
{
    public const GROUPS = [
        'courses' => ['label' => 'Cours et inscriptions', 'prefixes' => ['course', 'enrollment', 'live']],
        'exams' => ['label' => 'Évaluations', 'prefixes' => ['evaluation', 'exam', 'similarity']],
        'grades' => ['label' => 'Notes et recours', 'prefixes' => ['grades', 'grade', 'appeal']],
        'certificates' => ['label' => 'Certificats', 'prefixes' => ['certificate']],
        'payments' => ['label' => 'Paiements', 'prefixes' => ['order']],
        'users' => ['label' => 'Comptes', 'prefixes' => ['user', 'institution']],
    ];

    private const LABELS = [
        'course.created' => 'Cours créé',
        'course.updated' => 'Réglages du cours modifiés',
        'course.published' => 'Version publiée',
        'course.formula_updated' => 'Formule de la note finale modifiée',
        'enrollment.created' => 'Inscription',
        'enrollment.cancelled' => 'Désinscription',
        'live.scheduled' => 'Classe en direct planifiée',
        'live.opened' => 'Classe en direct ouverte',
        'live.closed' => 'Classe en direct terminée',
        'live.recorded' => 'Enregistrement d\'une classe publié',
        'evaluation.created' => 'Évaluation créée',
        'evaluation.updated' => 'Évaluation modifiée',
        'exam.scheduled' => 'Examen planifié',
        'exam.time_added' => 'Temps additionnel accordé',
        'exam.message_posted' => 'Annonce faite en salle',
        'exam.submitted_by_proctor' => 'Copie ramassée par le surveillant',
        'similarity.dismissed' => 'Ressemblance écartée par le jury',
        'similarity.confirmed' => 'Ressemblance retenue par le jury',
        'similarity.open' => 'Ressemblance remise à l\'examen',
        'grades.validated' => 'Notes validées par le jury',
        'grades.published' => 'Notes publiées',
        'grade.rectified' => 'Note rectifiée',
        'appeal.opened' => 'Recours déposé',
        'appeal.accepted' => 'Recours accepté',
        'appeal.rejected' => 'Recours rejeté',
        'certificate.issued' => 'Certificat délivré',
        'certificate.revoked' => 'Certificat révoqué',
        'order.paid' => 'Paiement reçu',
        'order.failed' => 'Paiement refusé',
        'user.created' => 'Compte créé',
        'user.updated' => 'Compte modifié',
        'user.erased' => 'Compte effacé à la demande de la personne',
        'institution.created' => 'Établissement ajouté',
        'institution.updated' => 'Réglages de l\'établissement modifiés',
    ];

    /** Propriétés montrées, dans cet ordre. */
    private const DETAILS = ['name', 'learner', 'candidate', 'title', 'number', 'old', 'new', 'count', 'room', 'body', 'reason'];

    public static function label(string $action): string
    {
        return self::LABELS[$action] ?? $action;
    }

    /** @param array<string, mixed>|null $properties */
    public static function details(?array $properties, ?Model $subject = null): string
    {
        $properties ??= [];
        // Le cours, l'évaluation ou la commande que l'action concerne.
        $properties['title'] ??= $subject?->getAttribute('title') ?? $subject?->getAttribute('label');

        if (isset($properties['old'], $properties['new'])) {
            $properties['new'] = "{$properties['old']} devient {$properties['new']}";
            unset($properties['old']);
        }

        if (isset($properties['seconds'])) {
            $properties['count'] = '+'.intdiv((int) $properties['seconds'], 60).' min';
        }

        return implode(', ', array_filter(array_map(
            fn (string $key) => is_scalar($properties[$key] ?? null) ? (string) $properties[$key] : null,
            self::DETAILS,
        )));
    }
}
