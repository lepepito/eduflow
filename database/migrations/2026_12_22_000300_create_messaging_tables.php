<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Messagerie privée (D5). Une seule conversation par paire : l'identifiant le plus petit est en premier.
        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('first_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('second_id')->constrained('users')->cascadeOnDelete();
            // Dernier message lu par chacun : tout ce qui suit est non lu.
            $table->unsignedBigInteger('first_read_id')->default(0);
            $table->unsignedBigInteger('second_read_id')->default(0);
            $table->timestamp('last_message_at')->nullable()->index();
            $table->timestamps();
            $table->unique(['first_id', 'second_id']);
        });

        Schema::create('private_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Chiffré : la base ne montre pas ce que deux personnes s'écrivent.
            $table->text('body');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('private_messages');
        Schema::dropIfExists('conversations');
    }
};
