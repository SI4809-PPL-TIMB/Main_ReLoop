<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** 10.3 · Badge yang bisa diatur admin dan badge yang sudah didapat pengguna (PPLTIMB-183). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('badges', function (Blueprint $table) {
            $table->id();
            $table->string('name', 40)->unique();
            $table->string('description', 200);
            $table->string('metric', 32);
            $table->unsignedInteger('target');
            $table->string('image', 40);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('user_badges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('badge_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            // Badge yang sama tidak bisa diberikan dua kali.
            $table->unique(['user_id', 'badge_id']);
        });

        // Badge bawaan ikut migration supaya langsung ada di server tanpa seeder.
        foreach ([
            ['Streak 7', 'streak', 7, 'streak-7', 'Aktif minimal satu aktivitas sah selama 7 hari berturut-turut.'],
            ['Setoran Pertama', 'deposit_completed', 1, 'setoran-pertama', 'Selesaikan setoran daur ulang pertamamu ke pengepul.'],
            ['10 Terjual', 'items_sold', 10, 'terjual-10', 'Jual 10 barang bekas sampai pesanan selesai.'],
            ['Streak 30', 'streak', 30, 'streak-30', 'Jaga streak 30 hari berturut-turut. Terlewat sehari, hitungan mulai dari nol.'],
            ['Streak 100', 'streak', 100, 'streak-100', 'Jaga streak 100 hari berturut-turut. Terlewat sehari, hitungan mulai dari nol.'],
        ] as $i => [$name, $metric, $target, $image, $description]) {
            DB::table('badges')->insert(compact('name', 'metric', 'target', 'image', 'description') + [
                'sort_order' => $i + 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('user_badges');
        Schema::dropIfExists('badges');
    }
};
