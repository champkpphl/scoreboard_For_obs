<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scoreboard_states', function (Blueprint $t) {
            $t->id();
            $t->longText('state');
            $t->unsignedBigInteger('revision')->default(1);
            $t->timestamps();
        });
        Schema::create('scoreboard_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('actor')->nullable();
            $t->text('message');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scoreboard_logs');
        Schema::dropIfExists('scoreboard_states');
    }
};
