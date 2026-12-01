<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('banner_hut_ri', function (Blueprint $table) {
            $table->id('id_banner');
            $table->unsignedBigInteger('id_periode')->nullable();
            $table->unsignedBigInteger('id_logo')->nullable();
            $table->unsignedSmallInteger('tahun');
            $table->string('judul', 150);
            $table->text('deskripsi')->nullable();
            $table->date('tanggal_pelaksanaan');
            $table->string('gambar', 500)->nullable();
            $table->enum('status', ['Aktif', 'Nonaktif'])->default('Nonaktif')->index();
            $table->timestamps();

            $table->foreign('id_periode')
                ->references('id_periode')
                ->on('periode')
                ->nullOnDelete();

            $table->foreign('id_logo')
                ->references('id_logo')
                ->on('logo_hut_ri')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('banner_hut_ri');
    }
};
