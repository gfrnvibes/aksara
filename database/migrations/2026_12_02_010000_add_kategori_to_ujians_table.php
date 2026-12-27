<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ujians', function (Blueprint $table): void {
            $table->string('kategori', 20)->default('resmi')->after('sumber_soal');
            $table->index(['kegiatan_ujian_id', 'kategori']);
        });
    }

    public function down(): void
    {
        Schema::table('ujians', function (Blueprint $table): void {
            $table->dropIndex(['kegiatan_ujian_id', 'kategori']);
            $table->dropColumn('kategori');
        });
    }
};
