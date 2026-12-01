<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('streak_rules', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->boolean('listing_enabled')->default(true);
            $table->boolean('order_enabled')->default(true);
            $table->boolean('deposit_enabled')->default(true);
            $table->timestamps();
        });
        DB::table('streak_rules')->insert(['id' => 1, 'listing_enabled' => true, 'order_enabled' => true, 'deposit_enabled' => true, 'created_at' => now(), 'updated_at' => now()]);

        Schema::create('streak_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('activity_date');
            $table->string('activity_type', 32);
            $table->timestamps();
            $table->unique(['user_id', 'activity_date']);
        });

        // Hitungan lama tidak memiliki riwayat harian yang dapat diverifikasi.
        DB::table('profiles')->update(['streak_count' => 0, 'streak_last_at' => null]);
    }

    public function down(): void
    {
        Schema::dropIfExists('streak_activities');
        Schema::dropIfExists('streak_rules');
    }
};
