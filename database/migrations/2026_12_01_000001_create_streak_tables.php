<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('streak_rules')) Schema::create('streak_rules', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->boolean('listing_enabled')->default(true);
            $table->boolean('order_enabled')->default(true);
            $table->boolean('deposit_enabled')->default(true);
            $table->timestamps();
        });
        DB::table('streak_rules')->insertOrIgnore(['id' => 1, 'created_at' => now(), 'updated_at' => now()]);

        if (! Schema::hasTable('streak_activities')) Schema::create('streak_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('activity_date');
            $table->string('activity_type', 32);
            $table->timestamps();
            $table->unique(['user_id', 'activity_date']);
        });

        // Preserve profile streak data even when older history is incomplete.
    }

    public function down(): void
    {
        // Older data may have existed before this migration was applied.
    }
};
