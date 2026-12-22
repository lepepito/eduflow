<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('question_banks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->string('title');
            $table->timestamps();
        });

        // Énoncé, options et corrigé sont chiffrés : un vol de la base ne révèle aucun sujet (§8).
        Schema::create('questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bank_id')->constrained('question_banks')->cascadeOnDelete();
            $table->string('type', 20);
            $table->string('theme', 100)->index();
            $table->unsignedTinyInteger('difficulty')->default(2);
            $table->decimal('points', 5, 2)->default(1);
            // Poids du tirage aléatoire pondéré (C2).
            $table->unsignedTinyInteger('weight')->default(1);
            $table->longText('statement');
            $table->longText('options')->nullable();
            $table->longText('solution')->nullable();
            $table->longText('rubric')->nullable();
            $table->longText('explanation')->nullable();
            $table->json('stats')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('evaluations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->string('title');
            $table->string('kind', 20);
            $table->text('instructions')->nullable();
            $table->string('status', 20)->default('draft');
            $table->dateTime('opens_at')->nullable();
            $table->dateTime('closes_at')->nullable();
            $table->unsignedSmallInteger('duration_min')->nullable();
            $table->json('draw_rules');
            $table->json('access_rule')->nullable();
            $table->boolean('shuffle_questions')->default(true);
            $table->boolean('shuffle_options')->default(true);
            $table->boolean('secure_mode')->default(false);
            $table->unsignedTinyInteger('max_attempts')->nullable();
            $table->decimal('pass_score', 4, 2)->default(10);
            $table->boolean('double_marking')->default(false);
            $table->decimal('marking_gap', 4, 2)->default(2);
            $table->json('stats')->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();
        });

        Schema::table('lessons', function (Blueprint $table) {
            $table->foreign('evaluation_id')->references('id')->on('evaluations')->nullOnDelete();
        });

        Schema::create('exam_rooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('evaluation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('proctor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->unsignedSmallInteger('capacity')->default(30);
            // Dernière place attribuée.
            $table->unsignedSmallInteger('seated')->default(0);
            $table->timestamps();
        });

        Schema::create('attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('evaluation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('room_id')->nullable()->constrained('exam_rooms')->nullOnDelete();
            $table->unsignedTinyInteger('number')->default(1);
            $table->unsignedSmallInteger('seat')->nullable();
            // Numéro d'anonymat montré aux correcteurs à la place du nom.
            $table->string('anonymous_code', 12)->index();
            $table->unsignedInteger('seed');
            $table->string('status', 20)->default('in_progress');
            // datetime et non timestamp : MariaDB 10.4 réécrit seul un timestamp obligatoire à chaque mise à jour.
            $table->dateTime('started_at');
            $table->dateTime('deadline_at')->nullable()->index();
            $table->timestamp('submitted_at')->nullable();
            $table->string('submitted_by', 20)->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->decimal('score', 5, 2)->nullable();
            $table->timestamp('graded_at')->nullable();
            $table->timestamps();
            // Une tentative d'examen est unique : la base elle-même refuse le doublon (§6).
            $table->unique(['evaluation_id', 'user_id', 'number']);
        });

        // La copie figée du candidat : questions tirées, ordre et barème.
        Schema::create('attempt_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attempt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->decimal('points', 5, 2);
            $table->json('option_order')->nullable();
            $table->decimal('score', 5, 2)->nullable();
            $table->boolean('needs_arbitration')->default(false);
            $table->unique(['attempt_id', 'question_id']);
        });

        Schema::create('answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attempt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->longText('value')->nullable();
            // Compteur croissant côté candidat : une réponse plus ancienne n'écrase jamais une plus récente.
            $table->unsignedBigInteger('seq')->default(0);
            $table->dateTime('saved_at', 3)->nullable();
            $table->unique(['attempt_id', 'question_id']);
        });

        // Journal horodaté des enregistrements, en ajout seul.
        Schema::create('answer_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attempt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('seq');
            $table->char('value_hash', 64);
            $table->string('source', 20)->default('online');
            $table->dateTime('received_at', 3);
        });

        Schema::create('incidents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attempt_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->json('details')->nullable();
            $table->dateTime('client_at', 3)->nullable();
            $table->dateTime('created_at', 3);
            $table->index(['attempt_id', 'created_at']);
        });

        Schema::create('time_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained('exam_rooms')->cascadeOnDelete();
            // Vide : le temps a été ajouté à toute la salle.
            $table->foreignId('attempt_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('author_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedInteger('seconds');
            $table->string('reason')->nullable();
            $table->timestamps();
        });

        Schema::create('room_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained('exam_rooms')->cascadeOnDelete();
            $table->foreignId('author_id')->constrained('users')->cascadeOnDelete();
            $table->text('body');
            $table->timestamps();
        });

        Schema::create('similarity_flags', function (Blueprint $table) {
            $table->id();
            $table->foreignId('evaluation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('attempt_a_id')->constrained('attempts')->cascadeOnDelete();
            $table->foreignId('attempt_b_id')->constrained('attempts')->cascadeOnDelete();
            $table->string('method', 30);
            $table->decimal('score', 5, 2);
            $table->json('details')->nullable();
            $table->string('status', 20)->default('open');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::table('lessons', fn (Blueprint $table) => $table->dropForeign(['evaluation_id']));

        foreach (['similarity_flags', 'room_messages', 'time_adjustments', 'incidents', 'answer_events', 'answers', 'attempt_questions', 'attempts', 'exam_rooms', 'evaluations', 'questions', 'question_banks'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
