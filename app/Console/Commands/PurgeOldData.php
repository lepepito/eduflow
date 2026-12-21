<?php

namespace App\Console\Commands;

use App\Domain\Assessment\Models\AnswerEvent;
use App\Domain\Assessment\Models\Incident;
use App\Domain\Content\Models\Upload;
use App\Domain\Identity\Models\Institution;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Durées de conservation (§8). Les notes, les rectifications et les certificats sont gardés ;
 * les traces de surveillance s'effacent une fois les délais de recours passés.
 */
#[Signature('eduflow:purge')]
#[Description('Efface les données dont la durée de conservation est dépassée')]
class PurgeOldData extends Command
{
    public function handle(): int
    {
        foreach (Institution::all() as $institution) {
            $limit = now()->subMonths((int) $institution->setting('incident_retention_months', 12));
            $attempts = DB::table('attempts')
                ->join('evaluations', 'evaluations.id', '=', 'attempts.evaluation_id')
                ->join('courses', 'courses.id', '=', 'evaluations.course_id')
                ->where('courses.institution_id', $institution->id)
                ->where('attempts.started_at', '<', $limit)
                ->select('attempts.id');

            $incidents = Incident::whereIn('attempt_id', $attempts)->delete();
            $events = AnswerEvent::whereIn('attempt_id', $attempts)->delete();
            $this->line("{$institution->name} : {$incidents} incidents et {$events} traces d'enregistrement effacés");
        }

        // Envois de vidéo abandonnés : leurs morceaux occupent le disque pour rien.
        Upload::whereNull('media_id')->where('updated_at', '<', now()->subDays(2))->get()->each(function (Upload $upload): void {
            Storage::disk('local')->deleteDirectory("uploads/{$upload->id}");
            $upload->delete();
        });

        DB::table('notifications')->where('created_at', '<', now()->subMonths(6))->delete();

        return self::SUCCESS;
    }
}
