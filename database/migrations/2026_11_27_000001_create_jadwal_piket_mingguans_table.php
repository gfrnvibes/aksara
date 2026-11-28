<?php

use App\Models\Gtk;
use App\Models\TahunAjaran;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jadwal_piket_mingguans', function (Blueprint $table): void {
            $table->id();
            $table->foreignIdFor(TahunAjaran::class)->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('semester')->nullable();
            $table->unsignedTinyInteger('hari');
            $table->foreignIdFor(Gtk::class)->constrained('gtks')->cascadeOnDelete();
            $table->string('catatan', 500)->nullable();
            $table->boolean('aktif')->default(true);
            $table->timestamps();

            $table->index(['tahun_ajaran_id', 'semester', 'hari']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('jadwal_piket_mingguans');
    }
};
