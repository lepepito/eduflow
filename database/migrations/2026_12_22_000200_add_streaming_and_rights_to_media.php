<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media', function (Blueprint $table) {
            // Préparation en plusieurs qualités (B2). Vide : rien à préparer, ou ffmpeg absent du serveur.
            $table->string('streaming', 10)->nullable()->after('is_protected');
            $table->unsignedTinyInteger('streaming_percent')->default(0)->after('streaming');
            // Qualités prêtes : hauteur, largeur et débits de chacune.
            $table->json('renditions')->nullable()->after('streaming_percent');
            // Bibliothèque et droits d'auteur (B5).
            $table->string('license', 20)->default('own')->after('renditions');
            $table->string('credit', 200)->nullable()->after('license');
            $table->boolean('is_shared')->default(false)->after('credit');
        });
    }

    public function down(): void
    {
        Schema::table('media', fn (Blueprint $table) => $table->dropColumn(['streaming', 'streaming_percent', 'renditions', 'license', 'credit', 'is_shared']));
    }
};
