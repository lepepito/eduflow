<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Thèmes de la banque de questions que la leçon explique : ils disent quoi revoir après un quiz (A5).
        Schema::table('lessons', fn (Blueprint $table) => $table->json('themes')->nullable()->after('unlock_rule'));

        // Points donnés par activité, choisis par le formateur (E3). Vide : le cours n'en donne pas.
        Schema::table('courses', fn (Blueprint $table) => $table->json('points')->nullable()->after('pass_mark'));

        Schema::create('badges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->string('title', 60);
            // Ce qui est compté : points, lesson, quiz, solution ou live.
            $table->string('criterion', 10);
            $table->unsignedInteger('threshold');
            $table->string('icon', 20)->default('star');
            $table->string('tone', 10)->default('blue');
            $table->timestamps();
        });

        // Un badge obtenu reste acquis, même si le formateur change la règle ensuite.
        Schema::create('badge_user', function (Blueprint $table) {
            $table->foreignId('badge_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->dateTime('awarded_at');
            $table->primary(['badge_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('badge_user');
        Schema::dropIfExists('badges');
        Schema::table('courses', fn (Blueprint $table) => $table->dropColumn('points'));
        Schema::table('lessons', fn (Blueprint $table) => $table->dropColumn('themes'));
    }
};
