<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('biaya_barang_datang', function (Blueprint $table) {
            $table->id();
            $table->foreignId('barang_datang_id')->constrained('barang_datang')->cascadeOnDelete();
            $table->string('nama', 100);                      // e.g. "Ongkos", "UM", "Ses Ulang", "BON Pengirim"
            $table->decimal('nominal', 15, 2);
            $table->enum('sumber', ['laci', 'transfer'])->default('laci'); // laci → otomatis kas keluar
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('biaya_barang_datang');
    }
};
