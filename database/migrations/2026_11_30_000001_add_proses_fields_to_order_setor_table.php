<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 9.2.2 · Tambah kolom proses order setor oleh pengepul (PPLTIMB-189):
 * - jadwal penjemputan (tanggal, jam mulai, jam selesai, catatan jemput) untuk metode Jemput
 * - metode bayar, catatan timbang, dan waktu penimbangan saat input berat aktual
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_setor', function (Blueprint $table) {
            $table->date('jadwal_jemput_tanggal')->nullable()->after('catatan');
            $table->string('jadwal_jemput_mulai', 5)->nullable()->after('jadwal_jemput_tanggal');
            $table->string('jadwal_jemput_selesai', 5)->nullable()->after('jadwal_jemput_mulai');
            $table->string('catatan_jemput', 255)->nullable()->after('jadwal_jemput_selesai');
            $table->string('metode_bayar', 30)->nullable()->after('total_aktual');
            $table->string('catatan_timbang', 255)->nullable()->after('metode_bayar');
            $table->timestamp('weighed_at')->nullable()->after('confirmed_at');
        });
    }

    public function down(): void
    {
        Schema::table('order_setor', function (Blueprint $table) {
            $table->dropColumn([
                'jadwal_jemput_tanggal',
                'jadwal_jemput_mulai',
                'jadwal_jemput_selesai',
                'catatan_jemput',
                'metode_bayar',
                'catatan_timbang',
                'weighed_at',
            ]);
        });
    }
};
