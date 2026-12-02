<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Existing role and streak_rules are provided by earlier migrations.
        if (! Schema::hasTable('streak_events')) Schema::create('streak_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 32);
            $t->string('source_id', 100);
            $t->date('activity_date');
            $t->boolean('eligible');
            $t->timestamps();
            $t->unique(['user_id', 'kind', 'source_id']);
        });
        if (! Schema::hasTable('streak_days')) Schema::create('streak_days', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->date('activity_date');
            $t->timestamps();
            $t->unique(['user_id', 'activity_date']);
        });
    }

    public function down(): void
    {
        // Do not delete potentially pre-existing streak history on rollback.
    }
};
