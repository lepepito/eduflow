<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Classe en direct (D1, D2). Sans groupe, elle est ouverte à tous les inscrits du cours.
        Schema::create('live_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('group_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('host_id')->constrained('users');
            $table->string('title');
            $table->text('description')->nullable();
            $table->dateTime('starts_at');
            $table->unsignedSmallInteger('duration_min');
            $table->boolean('is_recorded')->default(false);
            $table->boolean('learners_can_draw')->default(false);
            // Sous-groupes : identifiant de l'apprenant => numéro de salle. Vide : tout le monde est ensemble.
            $table->json('breakouts')->nullable();
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->foreignId('recording_id')->nullable()->constrained('media')->nullOnDelete();
            $table->timestamps();
            $table->index(['course_id', 'starts_at']);
        });

        // Présence calculée sur le temps de connexion réel (D3).
        Schema::create('live_attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('live_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->dateTime('joined_at');
            $table->dateTime('last_seen_at');
            $table->unsignedInteger('seconds')->default(0);
            $table->timestamp('consented_at')->nullable();
            $table->unique(['live_session_id', 'user_id']);
        });

        Schema::create('live_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('live_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('room')->default(0);
            $table->string('body', 1000);
            $table->timestamp('created_at')->nullable();
        });

        // Un trait ou un texte du tableau. Salle 0 : la salle commune.
        Schema::create('live_strokes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('live_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('room')->default(0);
            $table->json('shape');
            $table->timestamp('created_at', 3)->nullable();
            $table->index(['live_session_id', 'room']);
        });
    }

    public function down(): void
    {
        foreach (['live_strokes', 'live_messages', 'live_attendances', 'live_sessions'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
