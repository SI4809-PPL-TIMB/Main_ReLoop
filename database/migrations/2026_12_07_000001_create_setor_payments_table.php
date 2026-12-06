<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 9.3.2 · Pembayaran setoran dari mitra ke penyetor (PPLTIMB-201).
 * Tabel terpisah dari payments (7.1) karena payments terikat ke orders barang bekas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('setor_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_setor_id')->unique()->constrained('order_setor')->cascadeOnDelete();
            // order_id yang dikirim ke Midtrans: {order_number}-{acak}; dibuat ulang setelah transaksi gagal.
            $table->string('midtrans_order_id', 60)->unique()->nullable();
            $table->string('midtrans_id', 100)->nullable();
            $table->string('method', 20)->nullable(); // tunai | qris | va | ewallet
            $table->unsignedBigInteger('amount');
            $table->string('snap_token', 100)->nullable();
            $table->string('snap_redirect_url')->nullable();
            $table->string('status', 20)->default('menunggu'); // menunggu | berhasil | gagal | kedaluwarsa
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('setor_payments');
    }
};
