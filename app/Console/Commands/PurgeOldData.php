<?php

namespace App\Console\Commands;

use App\Domain\Assessment\Models\AnswerEvent;
use App\Domain\Assessment\Models\Incident;
use App\Domain\Content\Models\Upload;
use App\Domain\Identity\Models\Institution;
use App\Domain\Live\Models\LiveMessage;
use App\Domain\Live\Models\LiveSession;
use App\Domain\Live\Models\LiveStroke;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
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
        Institution::all()->each(function (Institution $institution): void {
            $before = fn (string $setting) => now()->subMonths($institution->setting($setting));
            $attempts = DB::table('attempts')
                ->join('evaluations', 'evaluations.id', '=', 'attempts.evaluation_id')
                ->join('courses', 'courses.id', '=', 'evaluations.course_id')
                ->where('courses.institution_id', $institution->id)
                ->where('attempts.started_at', '<', $before('incident_retention_months'))
                ->select('attempts.id');

            $incidents = Incident::whereIn('attempt_id', $attempts)->delete();
            $events = AnswerEvent::whereIn('attempt_id', $attempts)->delete();

            // Tableaux et discussions des classes en direct ; les présences restent avec les notes.
            $closed = LiveSession::whereRelation('course', 'institution_id', $institution->id)
                ->where('closed_at', '<', $before('live_retention_months'))
                ->select('id');
            LiveStroke::whereIn('live_session_id', $closed)->delete();
            LiveMessage::whereIn('live_session_id', $closed)->delete();

            DB::table('notifications')
                ->whereIn('notifiable_id', $institution->users()->select('id'))
                ->where('created_at', '<', $before('notice_retention_months'))
                ->delete();

            $this->line("{$institution->name} : {$incidents} incidents et {$events} traces d'enregistrement effacés");
        });

        // Envois de vidéo abandonnés : leurs morceaux occupent le disque pour rien.
        Upload::whereNull('media_id')->where('updated_at', '<', now()->subDays(2))->get()->each(function (Upload $upload): void {
            Storage::deleteDirectory("uploads/{$upload->id}");
            $upload->delete();
        });

        // Dossiers de travail laissés par un traitement interrompu.
        foreach (Storage::disk('local')->directories('tmp') as $folder) {
            if (File::lastModified(Storage::disk('local')->path($folder)) < now()->subDays(2)->getTimestamp()) {
                Storage::disk('local')->deleteDirectory($folder);
            }
        }

        return self::SUCCESS;
    }
}
