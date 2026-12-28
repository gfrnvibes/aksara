<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('siswas', function (Blueprint $table): void {
            $table->string('kebutuhan_khusus')->nullable()->after('kelainan_jasmani');
            $table->string('disabilitas')->nullable()->after('kebutuhan_khusus');
            $table->string('nomor_kip_pip', 50)->nullable()->after('disabilitas');
        });

        Schema::table('gtks', function (Blueprint $table): void {
            $table->string('email_madrasah')->nullable()->after('email');
            $table->string('mata_pelajaran_emis')->nullable()->after('jabatan');
            $table->string('penempatan', 100)->nullable()->after('mata_pelajaran_emis');
            $table->unsignedSmallInteger('total_jtm')->nullable()->after('penempatan');
        });
    }

    public function down(): void
    {
        Schema::table('siswas', function (Blueprint $table): void {
            $table->dropColumn(['kebutuhan_khusus', 'disabilitas', 'nomor_kip_pip']);
        });

        Schema::table('gtks', function (Blueprint $table): void {
            $table->dropColumn(['email_madrasah', 'mata_pelajaran_emis', 'penempatan', 'total_jtm']);
        });
    }
};
