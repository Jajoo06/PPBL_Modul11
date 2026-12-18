<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crime_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained('crime_categories')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('judul', 200);
            $table->text('deskripsi');
            $table->string('lokasi', 200);
            $table->date('tanggal_kejadian');
            $table->enum('status', ['Dilaporkan', 'Diproses', 'Selesai'])->default('Dilaporkan');
            $table->string('bukti')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crime_reports');
    }
};
