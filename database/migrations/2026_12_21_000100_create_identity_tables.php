<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('institutions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('city')->nullable();
            // Format des notes, durées de conservation, langue par défaut…
            $table->json('settings')->nullable();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            // Vide pour l'administrateur de la plateforme, qui voit tous les établissements.
            $table->foreignId('institution_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
            $table->string('registration_number')->nullable()->after('email');
            $table->string('locale', 5)->default('fr')->after('registration_number');
            $table->boolean('is_active')->default(true)->after('locale');
            $table->timestamp('last_seen_at')->nullable()->after('is_active');
        });

        // Aménagements d'épreuve : temps additionnel accordé à un candidat (C3).
        Schema::create('accommodations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('extra_time_percent');
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Journal complet des activités (E5).
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->nullable()->index();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('action')->index();
            $table->nullableMorphs('subject');
            $table->json('properties')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
        Schema::dropIfExists('accommodations');
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('institution_id');
            $table->dropColumn(['registration_number', 'locale', 'is_active', 'last_seen_at']);
        });
        Schema::dropIfExists('institutions');
    }
};
