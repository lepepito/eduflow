<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('programs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->boolean('is_published')->default(false);
            $table->timestamps();
        });

        Schema::create('semesters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('program_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('number');
            $table->date('starts_at')->nullable();
            $table->date('ends_at')->nullable();
            $table->timestamps();
            $table->unique(['program_id', 'number']);
        });

        // L'identité stable d'un cours ; son contenu vit dans course_versions (A1).
        Schema::create('courses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            // Vide en formation continue : le cours n'appartient à aucun cursus.
            $table->foreignId('semester_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('current_version_id')->nullable();
            $table->string('title');
            $table->string('slug')->unique();
            $table->string('code', 20);
            $table->text('summary')->nullable();
            $table->string('cover', 20)->default('bleu');
            $table->string('subject')->nullable();
            $table->unsignedSmallInteger('hours')->default(0);
            $table->unsignedInteger('capacity')->nullable();
            $table->unsignedInteger('price_cents')->default(0);
            // jury : notes validées par un jury. automatic : réussite calculée dès la fin du cours.
            $table->string('assessment_mode', 20)->default('jury');
            $table->decimal('pass_mark', 4, 2)->default(10);
            $table->boolean('is_listed')->default(true);
            $table->timestamps();
        });

        Schema::create('course_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('number');
            $table->string('status', 20)->default('draft');
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->unique(['course_id', 'number']);
        });

        Schema::table('courses', function (Blueprint $table) {
            $table->foreign('current_version_id')->references('id')->on('course_versions')->nullOnDelete();
        });

        // `key` est commune à toutes les versions : la progression et les prérequis pointent dessus.
        Schema::create('modules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_version_id')->constrained()->cascadeOnDelete();
            $table->uuid('key')->index();
            $table->unsignedSmallInteger('position');
            $table->string('title');
            $table->json('unlock_rule')->nullable();
            $table->timestamps();
        });

        Schema::create('lessons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('module_id')->constrained()->cascadeOnDelete();
            $table->uuid('key')->index();
            $table->unsignedSmallInteger('position');
            $table->string('title');
            $table->string('type', 20)->default('text');
            $table->json('content')->nullable();
            $table->foreignId('media_id')->nullable();
            $table->foreignId('evaluation_id')->nullable();
            $table->unsignedSmallInteger('duration_min')->default(10);
            $table->boolean('is_required')->default(true);
            $table->json('unlock_rule')->nullable();
            $table->timestamps();
        });

        Schema::create('groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('trainer_id')->constrained('users')->cascadeOnDelete();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('access_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('group_id')->nullable()->constrained()->nullOnDelete();
            $table->string('code', 20)->unique();
            $table->unsignedInteger('quota')->nullable();
            $table->unsignedInteger('used_count')->default(0);
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('group_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source', 20)->default('individual');
            $table->string('status', 20)->default('active');
            $table->unsignedInteger('waitlist_position')->nullable();
            $table->unsignedTinyInteger('progress_percent')->default(0);
            $table->timestamp('last_activity_at')->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'course_id']);
            $table->index(['course_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('courses', fn (Blueprint $table) => $table->dropForeign(['current_version_id']));

        foreach (['enrollments', 'access_codes', 'groups', 'lessons', 'modules', 'course_versions', 'courses', 'semesters', 'programs'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
