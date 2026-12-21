<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Une ligne par correcteur et par question ouverte : 1re correction, 2e correction, arbitrage (C7).
        Schema::create('corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attempt_question_id')->constrained()->cascadeOnDelete();
            $table->foreignId('grader_id')->constrained('users')->cascadeOnDelete();
            $table->string('round', 20);
            $table->decimal('score', 5, 2);
            $table->json('rubric_scores')->nullable();
            $table->text('comment')->nullable();
            $table->timestamps();
            $table->unique(['attempt_question_id', 'round']);
        });

        // Formule pondérée de la note finale d'un cours (§6).
        Schema::create('grading_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('evaluation_id')->nullable()->constrained()->cascadeOnDelete();
            // evaluation : note d'une évaluation. participation : progression dans le cours.
            $table->string('kind', 20);
            $table->string('label');
            $table->decimal('weight', 5, 2);
            $table->timestamps();
        });

        Schema::create('grades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            // Vide : note finale du cours.
            $table->foreignId('evaluation_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('attempt_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('value', 5, 2);
            $table->string('status', 20)->default('draft');
            $table->foreignId('validated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('validated_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'course_id', 'evaluation_id']);
        });

        // Trace immuable de chaque rectification d'une note publiée (recette n°5).
        Schema::create('grade_rectifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('grade_id')->constrained()->cascadeOnDelete();
            $table->decimal('old_value', 5, 2);
            $table->decimal('new_value', 5, 2);
            $table->text('reason');
            $table->foreignId('author_id')->constrained('users');
            $table->dateTime('created_at');
        });

        Schema::create('appeals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('grade_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('message');
            $table->string('status', 20)->default('open');
            $table->text('response')->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();
        });

        Schema::create('certificates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->string('number', 30)->unique();
            // Jeton aléatoire de 128 bits : impossible à deviner ou à énumérer.
            $table->string('token', 64)->unique();
            // Texte canonique exact qui a été signé.
            $table->text('payload');
            $table->char('payload_hash', 64);
            $table->text('signature');
            $table->string('pdf_path')->nullable();
            $table->char('pdf_sha256', 64)->nullable()->index();
            $table->string('status', 20)->default('valid');
            $table->dateTime('issued_at');
            $table->timestamp('revoked_at')->nullable();
            $table->text('revocation_reason')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['user_id', 'course_id']);
        });
    }

    public function down(): void
    {
        foreach (['certificates', 'appeals', 'grade_rectifications', 'grades', 'grading_components', 'corrections'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
