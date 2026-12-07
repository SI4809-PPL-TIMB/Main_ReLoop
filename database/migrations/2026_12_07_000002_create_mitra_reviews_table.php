<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mitra_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_setor_id')->constrained('order_setor')->cascadeOnDelete();
            $table->foreignId('mitra_id')->constrained('mitra_pengepul')->cascadeOnDelete();
            $table->foreignId('reviewer_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedTinyInteger('rating');
            $table->text('body')->nullable();
            $table->timestamps();

            $table->unique(['order_setor_id', 'reviewer_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mitra_reviews');
    }
};
