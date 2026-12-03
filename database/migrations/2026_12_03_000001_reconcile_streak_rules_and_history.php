<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $legacy = Schema::hasColumn('streak_rules', 'listing_enabled');
        $added = [];
        foreach (['listing_published', 'order_completed', 'deposit_completed'] as $column) {
            if (! Schema::hasColumn('streak_rules', $column)) {
                Schema::table('streak_rules', fn (Blueprint $table) => $table->boolean($column)->default(true));
                $added[] = $column;
            }
        }
        if (! Schema::hasColumn('streak_rules', 'days_per_level')) {
            Schema::table('streak_rules', fn (Blueprint $table) => $table->unsignedInteger('days_per_level')->default(15));
        }
        if (! Schema::hasColumn('streak_rules', 'updated_by')) {
            Schema::table('streak_rules', fn (Blueprint $table) => $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete());
        }
        if ($legacy) {
            foreach (['listing_published' => 'listing_enabled', 'order_completed' => 'order_enabled', 'deposit_completed' => 'deposit_enabled'] as $column => $old) {
                if (in_array($column, $added, true)) {
                    DB::table('streak_rules')->update([$column => DB::raw($old)]);
                }
            }
        }
        if (Schema::hasTable('streak_activities')) {
            DB::table('streak_activities')->orderBy('id')->chunkById(200, function ($activities) {
                foreach ($activities as $activity) {
                    $kind = match ($activity->activity_type) {
                        'listing' => 'listing_published', 'order' => 'order_completed',
                        'deposit' => 'deposit_completed', default => null,
                    };
                    DB::table('streak_days')->insertOrIgnore([
                        'user_id' => $activity->user_id, 'activity_date' => $activity->activity_date,
                        'created_at' => $activity->created_at, 'updated_at' => $activity->updated_at,
                    ]);
                    if ($kind) {
                        DB::table('streak_events')->insertOrIgnore([
                            'user_id' => $activity->user_id, 'kind' => $kind, 'source_id' => 'legacy-day-'.$activity->id,
                            'activity_date' => $activity->activity_date, 'eligible' => true,
                            'created_at' => $activity->created_at, 'updated_at' => $activity->updated_at,
                        ]);
                    }
                }
            });
        }
    }

    // Keep migrated history and rule values when rolling back application code.
    public function down(): void {}
};
