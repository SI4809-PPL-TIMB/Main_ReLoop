<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->string('role')->default('user'));
        Schema::create('streak_rules', function (Blueprint $t) {
            $t->id();
            $t->boolean('order_completed')->default(true);
            $t->boolean('listing_published')->default(true);
            $t->boolean('deposit_completed')->default(true);
            $t->unsignedInteger('days_per_level')->default(15);
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        DB::table('streak_rules')->insert(['id' => 1, 'created_at' => now(), 'updated_at' => now()]);
        Schema::create('streak_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 32);
            $t->string('source_id', 100);
            $t->date('activity_date');
            $t->boolean('eligible');
            $t->timestamps();
            $t->unique(['user_id', 'kind', 'source_id']);
        });
        Schema::create('streak_days', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->date('activity_date');
            $t->timestamps();
            $t->unique(['user_id', 'activity_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('streak_days');
        Schema::dropIfExists('streak_events');
        Schema::dropIfExists('streak_rules');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('role'));
    }
};
