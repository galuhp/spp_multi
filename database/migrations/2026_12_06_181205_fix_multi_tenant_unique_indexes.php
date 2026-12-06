<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('tahun_ajarans', function (Blueprint $table): void {
            $table->dropUnique(['nama']);
            $table->unique(['tenant_id', 'nama']);
        });

        Schema::table('jurusans', function (Blueprint $table): void {
            $table->dropUnique(['kode']);
            $table->unique(['tenant_id', 'kode']);
        });

        Schema::table('siswas', function (Blueprint $table): void {
            $table->dropUnique(['nis']);
            $table->dropUnique(['nisn']);
            $table->unique(['tenant_id', 'nis']);
            $table->unique(['tenant_id', 'nisn']);
        });

        Schema::table('nomor_kuitansi_urutan', function (Blueprint $table): void {
            $table->dropUnique(['seri', 'tahun']);
            $table->unique(['tenant_id', 'seri', 'tahun']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('nomor_kuitansi_urutan', function (Blueprint $table): void {
            $table->dropUnique(['tenant_id', 'seri', 'tahun']);
            $table->unique(['seri', 'tahun']);
        });

        Schema::table('siswas', function (Blueprint $table): void {
            $table->dropUnique(['tenant_id', 'nis']);
            $table->dropUnique(['tenant_id', 'nisn']);
            $table->unique(['nis']);
            $table->unique(['nisn']);
        });

        Schema::table('jurusans', function (Blueprint $table): void {
            $table->dropUnique(['tenant_id', 'kode']);
            $table->unique(['kode']);
        });

        Schema::table('tahun_ajarans', function (Blueprint $table): void {
            $table->dropUnique(['tenant_id', 'nama']);
            $table->unique(['nama']);
        });
    }
};
