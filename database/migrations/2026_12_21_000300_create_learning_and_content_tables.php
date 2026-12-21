<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lesson_progress', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->uuid('lesson_key');
            $table->string('status', 20)->default('started');
            $table->unsignedInteger('time_spent_s')->default(0);
            // Reprise exacte : dernière seconde lue de la vidéo (A4).
            $table->decimal('video_position_s', 9, 2)->default(0);
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'lesson_key']);
            $table->index(['course_id', 'user_id']);
        });

        Schema::create('media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('title');
            $table->string('disk', 20)->default('local');
            $table->string('path');
            $table->string('mime', 100);
            $table->unsignedBigInteger('size')->default(0);
            $table->unsignedInteger('duration_s')->nullable();
            $table->boolean('is_protected')->default(true);
            // Sous-titres WebVTT, qui servent aussi de transcription (B4).
            $table->text('captions')->nullable();
            $table->timestamps();
        });

        Schema::table('lessons', function (Blueprint $table) {
            $table->foreign('media_id')->references('id')->on('media')->nullOnDelete();
        });

        // Envoi par morceaux reprenable (B2) : on retient les morceaux déjà reçus.
        Schema::create('uploads', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('fingerprint')->index();
            $table->string('name');
            $table->string('mime', 100);
            $table->unsignedBigInteger('size');
            $table->unsignedInteger('chunk_size');
            $table->unsignedInteger('chunks');
            $table->json('received');
            $table->foreignId('media_id')->nullable()->constrained('media')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('video_chapters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('media_id')->constrained('media')->cascadeOnDelete();
            $table->unsignedInteger('at_seconds');
            $table->string('title');
            $table->timestamps();
        });

        // Notes horodatées de l'apprenant sur une vidéo (B4).
        Schema::create('video_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('media_id')->constrained('media')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('at_seconds');
            $table->text('body');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::table('lessons', fn (Blueprint $table) => $table->dropForeign(['media_id']));

        foreach (['video_notes', 'video_chapters', 'uploads', 'media', 'lesson_progress'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
