<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('surat_keluars', function (Blueprint $table): void {
            $table->unsignedTinyInteger('ukuran_font')->default(12)->after('lampiran');
        });
    }

    public function down(): void
    {
        Schema::table('surat_keluars', function (Blueprint $table): void {
            $table->dropColumn('ukuran_font');
        });
    }
};
