<?php

namespace App\Filament\Ujian\Resources\KegiatanUjians\Pages;

use App\Filament\Resources\Kelas\KelasResource;
use App\Filament\Ujian\Resources\KegiatanUjians\KegiatanUjianResource;
use App\Filament\Ujian\Resources\Ujians\UjianResource;
use App\Models\BukuTamuUjian;
use App\Models\Gtk;
use App\Models\JadwalUjian;
use App\Models\KegiatanUjian;
use App\Models\MataPelajaran;
use App\Models\PanitiaUjian;
use App\Models\PengawasSesiUjian;
use App\Models\RuangUjian;
use App\Models\Ujian;
use App\Services\Cbt\PenyusunProgramKerjaUjianGemini;
use App\Services\Cbt\RekapLaporanKegiatanUjian;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Throwable;

class PerangkatUjian extends Page
{
    use InteractsWithRecord;

    protected static string $resource = KegiatanUjianResource::class;

    protected string $view = 'filament.ujian.perangkat-ujian';

    protected static ?string $title = 'Perangkat Administrasi Ujian';

    public string $tabAktif = 'pra_ujian';

    public static function canAccess(array $parameters = []): bool
    {
        $record = $parameters['record'] ?? null;

        return $record instanceof KegiatanUjian
            ? KegiatanUjianResource::can('view', $record)
            : KegiatanUjianResource::canViewAny();
    }

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        abort_unless(KegiatanUjianResource::can('view', $this->kegiatan()), 403);
    }

    public function kegiatan(): KegiatanUjian
    {
        $record = $this->getRecord();
        abort_unless($record instanceof KegiatanUjian, 404);

        return $record;
    }

    public function bolehKelola(): bool
    {
        return KegiatanUjianResource::can('update', $this->kegiatan());
    }

    public function getSubheading(): ?string
    {
        $kegiatan = $this->kegiatan();
        $tahun = $kegiatan->tahunAjaran->nama ?? '-';

        return "{$kegiatan->nama} · {$tahun} · {$kegiatan->semester->getLabel()}";
    }

    /**
     * @return Collection<int, Ujian>
     */
    public function slotUjianResmi(): Collection
    {
        return $this->kegiatan()->ujian()
            ->where('kategori', Ujian::KATEGORI_RESMI)
            ->with('mataPelajaran')
            ->withCount('butir')
            ->orderBy('tingkat')
            ->orderBy('mata_pelajaran_id')
            ->get();
    }

    public function generateSlotUjianAction(): Action
    {
        return Action::make('generateSlotUjian')
            ->label('Generate Slot Mapel & Kelas')
            ->visible(fn (): bool => $this->bolehKelola())
            ->modalHeading('Generate Slot Ujian Resmi (Mapel × Tingkat)')
            ->modalSubmitActionLabel('Generate Slot')
            ->modalWidth('2xl')
            ->fillForm(fn (): array => [
                'mata_pelajaran_ids' => MataPelajaran::query()->aktifBerurutan()->pluck('id')->all(),
                'tingkat_list' => array_keys(KelasResource::getTingkatOptions()),
                'tanggal' => $this->kegiatan()->tanggal_mulai?->toDateString(),
                'durasi_menit' => 90,
                'kkm' => 75,
                'jumlah_paket' => 1,
            ])
            ->schema([
                CheckboxList::make('mata_pelajaran_ids')
                    ->label('Mata Pelajaran')
                    ->options(fn (): array => MataPelajaran::query()->aktifBerurutan()->pluck('nama', 'id')->all())
                    ->columns(3)
                    ->bulkToggleable()
                    ->required(),
                CheckboxList::make('tingkat_list')
                    ->label('Tingkat / Kelas')
                    ->options(KelasResource::getTingkatOptions())
                    ->columns(3)
                    ->required(),
                DatePicker::make('tanggal')
                    ->label('Tanggal Default (Opsional)'),
                TextInput::make('durasi_menit')
                    ->label('Durasi (Menit)')
                    ->numeric()
                    ->minValue(10)
                    ->required(),
                TextInput::make('kkm')
                    ->label('KKM')
                    ->numeric()
                    ->minValue(0)
                    ->maxValue(100)
                    ->required(),
                TextInput::make('jumlah_paket')
                    ->label('Jumlah Paket')
                    ->numeric()
                    ->minValue(1)
                    ->maxValue(Ujian::PAKET_MAKS)
                    ->required(),
            ])
            ->action(function (array $data): void {
                abort_unless($this->bolehKelola(), 403);

                $kegiatan = $this->kegiatan();
                $tingkatLabel = KelasResource::getTingkatOptions();
                $mapels = MataPelajaran::query()
                    ->whereIn('id', array_map('intval', $data['mata_pelajaran_ids'] ?? []))
                    ->get()
                    ->keyBy('id');

                $dibuat = 0;
                $dilewati = 0;

                foreach ($mapels as $mapelId => $mapel) {
                    foreach (array_map('intval', $data['tingkat_list'] ?? []) as $tingkat) {
                        $sudahAda = Ujian::query()
                            ->where('kegiatan_ujian_id', $kegiatan->id)
                            ->where('mata_pelajaran_id', $mapelId)
                            ->where('tingkat', $tingkat)
                            ->where('kategori', Ujian::KATEGORI_RESMI)
                            ->exists();

                        if ($sudahAda) {
                            $dilewati++;

                            continue;
                        }

                        $labelTingkat = $tingkatLabel[$tingkat] ?? (string) $tingkat;

                        Ujian::query()->create([
                            'nama' => "{$kegiatan->nama} — {$mapel->nama} Kelas {$labelTingkat}",
                            'sumber_soal' => Ujian::SUMBER_BANK_SOAL,
                            'kategori' => Ujian::KATEGORI_RESMI,
                            'tahun_ajaran_id' => $kegiatan->tahun_ajaran_id,
                            'kegiatan_ujian_id' => $kegiatan->id,
                            'semester' => $kegiatan->semester,
                            'mata_pelajaran_id' => $mapelId,
                            'tingkat' => $tingkat,
                            'tanggal' => $data['tanggal'] ?? null,
                            'durasi_menit' => (int) $data['durasi_menit'],
                            'kkm' => (int) $data['kkm'],
                            'jumlah_paket' => (int) $data['jumlah_paket'],
                            'petunjuk' => UjianResource::PETUNJUK,
                            'user_id' => auth()->id(),
                        ]);

                        $dibuat++;
                    }
                }

                Notification::make()
                    ->success()
                    ->title("{$dibuat} slot ujian dibuat ({$dilewati} sudah ada)")
                    ->send();
            });
    }

    /**
     * @return array<string, mixed>
     */
    public function rekap(): array
    {
        return app(RekapLaporanKegiatanUjian::class)->susun($this->kegiatan());
    }

    /**
     * @return list<array{
     *     jadwal_id: int,
     *     ruang_id: int,
     *     tanggal: string,
     *     jam: string,
     *     mapel: string,
     *     ruang: string,
     *     pengawas: string,
     *     jumlah_hadir: int|null,
     *     jumlah_tidak_hadir: int|null,
     *     catatan_kejadian: string|null,
     *     disahkan: bool,
     * }>
     */
    public function daftarBeritaAcara(): array
    {
        $kegiatan = $this->kegiatan();
        $ruangList = $kegiatan->ruang()->get();
        $sesiList = $kegiatan->jadwalUjian()
            ->where('is_istirahat', false)
            ->with(['pengawasSesi.pengawas'])
            ->get();

        $hasil = [];
        foreach ($sesiList as $sesi) {
            foreach ($ruangList as $ruang) {
                $plot = $sesi->pengawasSesi->firstWhere('ruang_ujian_id', $ruang->id);
                $hasil[] = [
                    'jadwal_id' => $sesi->id,
                    'ruang_id' => $ruang->id,
                    'tanggal' => $sesi->tanggal->translatedFormat('d M Y'),
                    'jam' => $sesi->rentangJam(),
                    'mapel' => $sesi->nama_mapel,
                    'ruang' => $ruang->nama,
                    'pengawas' => $plot?->pengawas->nama ?? 'Belum ditentukan',
                    'jumlah_hadir' => $plot?->jumlah_hadir,
                    'jumlah_tidak_hadir' => $plot?->jumlah_tidak_hadir,
                    'catatan_kejadian' => $plot?->catatan_kejadian,
                    'disahkan' => $plot?->berita_acara_disahkan_at !== null,
                ];
            }
        }

        return $hasil;
    }

    /**
     * @param  array<string, int|string>  $params
     */
    public function urlCetak(string $dokumen, array $params = []): string
    {
        return route('ujian.perangkat.cetak', ['kegiatan' => $this->kegiatan(), 'dokumen' => $dokumen, ...$params]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('ruangDenah')
                ->label('Ruang & Denah')
                ->icon(Heroicon::OutlinedSquares2x2)
                ->color('gray')
                ->url(fn (): string => KegiatanUjianResource::getUrl('denah', ['record' => $this->kegiatan()])),
            Action::make('jadwalPengawas')
                ->label('Jadwal & Pengawas')
                ->icon(Heroicon::OutlinedCalendarDays)
                ->color('gray')
                ->url(fn (): string => KegiatanUjianResource::getUrl('jadwal-pengawas', ['record' => $this->kegiatan()])),
            Action::make('cetakLaporan')
                ->label('Cetak Laporan Ujian')
                ->icon(Heroicon::OutlinedPrinter)
                ->color('primary')
                ->url(fn (): string => $this->urlCetak('laporan'))
                ->openUrlInNewTab(),
        ];
    }

    public function aturTataTertibAction(): Action
    {
        return Action::make('aturTataTertib')
            ->label('Edit Tata Tertib')
            ->visible(fn (): bool => $this->bolehKelola())
            ->modalHeading('Pengaturan Tata Tertib Ujian')
            ->modalSubmitActionLabel('Simpan Tata Tertib')
            ->modalWidth('2xl')
            ->fillForm(fn (): array => [
                'tata_tertib_peserta' => $this->kegiatan()->tata_tertib_peserta ?: KegiatanUjian::tataTertibPesertaBawaan(),
                'tata_tertib_pengawas' => $this->kegiatan()->tata_tertib_pengawas ?: KegiatanUjian::tataTertibPengawasBawaan(),
            ])
            ->schema([
                Textarea::make('tata_tertib_peserta')
                    ->label('Tata Tertib Peserta Ujian')
                    ->rows(7)
                    ->required(),
                Textarea::make('tata_tertib_pengawas')
                    ->label('Tata Tertib Pengawas Ruang')
                    ->rows(7)
                    ->required(),
            ])
            ->action(function (array $data): void {
                abort_unless($this->bolehKelola(), 403);

                $this->kegiatan()->update([
                    'tata_tertib_peserta' => $data['tata_tertib_peserta'],
                    'tata_tertib_pengawas' => $data['tata_tertib_pengawas'],
                ]);

                Notification::make()->success()->title('Tata tertib disimpan')->send();
            });
    }

    public function aturProgramKerjaAction(): Action
    {
        return Action::make('aturProgramKerja')
            ->label('Edit Program Kerja')
            ->visible(fn (): bool => $this->bolehKelola())
            ->modalHeading('Program Kerja Panitia Ujian')
            ->modalSubmitActionLabel('Simpan Program Kerja')
            ->modalWidth('2xl')
            ->fillForm(fn (): array => [
                'program_kerja' => $this->kegiatan()->program_kerja
                    ?: app(PenyusunProgramKerjaUjianGemini::class)->templateBawaan($this->kegiatan()),
            ])
            ->schema([
                Textarea::make('program_kerja')
                    ->label('Naskah Program Kerja Panitia')
                    ->rows(14)
                    ->required(),
            ])
            ->action(function (array $data): void {
                abort_unless($this->bolehKelola(), 403);

                $this->kegiatan()->update(['program_kerja' => $data['program_kerja']]);

                Notification::make()->success()->title('Program kerja disimpan')->send();
            });
    }

    public function susunProgramKerjaAiAction(): Action
    {
        return Action::make('susunProgramKerjaAi')
            ->label('Susun dengan AI')
            ->visible(fn (): bool => $this->bolehKelola())
            ->modalHeading('Susun Program Kerja Panitia dengan AI Gemini')
            ->modalSubmitActionLabel('Generate Draf Program Kerja')
            ->schema([
                Textarea::make('catatan')
                    ->label('Arahan / Catatan Tambahan (Opsional)')
                    ->placeholder('Contoh: Fokus pada kejujuran ujian berbasis LJK cetak dan target ketuntasan minimal 85%.')
                    ->rows(3),
            ])
            ->action(function (array $data): void {
                abort_unless($this->bolehKelola(), 403);

                try {
                    $hasil = app(PenyusunProgramKerjaUjianGemini::class)->susunDenganAi(
                        (int) (auth()->id() ?? 0),
                        $this->kegiatan(),
                        $data['catatan'] ?? null,
                    );

                    $this->kegiatan()->update(['program_kerja' => $hasil]);

                    Notification::make()->success()->title('Draf program kerja berhasil disusun AI')->send();
                } catch (Throwable $e) {
                    Notification::make()->danger()->title('Gagal menyusun program kerja')->body($e->getMessage())->send();
                }
            });
    }

    public function tambahPanitiaAction(): Action
    {
        return Action::make('tambahPanitia')
            ->label('Tambah Panitia')
            ->visible(fn (): bool => $this->bolehKelola())
            ->modalHeading('Tambah Anggota Panitia Ujian')
            ->modalSubmitActionLabel('Simpan')
            ->schema([
                Select::make('gtk_id')
                    ->label('Nama GTK')
                    ->options(fn (): array => Gtk::query()->aktif()->orderBy('nama')->pluck('nama', 'id')->all())
                    ->searchable()
                    ->preload()
                    ->required(),
                TextInput::make('jabatan')
                    ->label('Jabatan Panitia')
                    ->datalist(['Ketua Panitia', 'Sekretaris', 'Bendahara', 'Seksi Naskah & Soal', 'Seksi Pengawasan', 'Anggota'])
                    ->required()
                    ->maxLength(100),
            ])
            ->action(function (array $data): void {
                abort_unless($this->bolehKelola(), 403);

                $kegiatan = $this->kegiatan();
                $urutan = (int) $kegiatan->panitia()->max('urutan') + 1;

                PanitiaUjian::query()->updateOrCreate(
                    ['kegiatan_ujian_id' => $kegiatan->id, 'gtk_id' => (int) $data['gtk_id']],
                    ['jabatan' => $data['jabatan'], 'urutan' => $urutan],
                );

                Notification::make()->success()->title('Panitia diperbarui')->send();
            });
    }

    public function hapusPanitia(int $panitiaId): void
    {
        abort_unless($this->bolehKelola(), 403);

        PanitiaUjian::query()
            ->where('kegiatan_ujian_id', $this->kegiatan()->id)
            ->findOrFail($panitiaId)
            ->delete();

        Notification::make()->success()->title('Anggota panitia dihapus')->send();
    }

    public function isiBeritaAcaraAction(): Action
    {
        return Action::make('isiBeritaAcara')
            ->label('Isi Berita Acara')
            ->visible(fn (): bool => $this->bolehKelola())
            ->modalHeading('Berita Acara Pelaksanaan Ujian')
            ->modalSubmitActionLabel('Simpan & Sahkan')
            ->fillForm(function (array $arguments): array {
                $jadwalId = (int) ($arguments['jadwal_id'] ?? 0);
                $ruangId = (int) ($arguments['ruang_id'] ?? 0);
                $plot = PengawasSesiUjian::query()
                    ->where('jadwal_ujian_id', $jadwalId)
                    ->where('ruang_ujian_id', $ruangId)
                    ->first();

                $jumlahTerdaftar = $this->kegiatan()->penempatan()->where('ruang_ujian_id', $ruangId)->count();

                return [
                    'jumlah_hadir' => $plot->jumlah_hadir ?? $jumlahTerdaftar,
                    'jumlah_tidak_hadir' => $plot->jumlah_tidak_hadir ?? 0,
                    'catatan_kejadian' => $plot->catatan_kejadian ?? 'Pelaksanaan ujian berlangsung tertib, aman, dan lancar.',
                ];
            })
            ->schema([
                TextInput::make('jumlah_hadir')
                    ->label('Jumlah Peserta Hadir')
                    ->numeric()
                    ->minValue(0)
                    ->required(),
                TextInput::make('jumlah_tidak_hadir')
                    ->label('Jumlah Peserta Tidak Hadir')
                    ->numeric()
                    ->minValue(0)
                    ->required(),
                Textarea::make('catatan_kejadian')
                    ->label('Catatan Kejadian / Keterangan')
                    ->rows(3),
            ])
            ->action(function (array $data, array $arguments): void {
                abort_unless($this->bolehKelola(), 403);

                $jadwalId = (int) ($arguments['jadwal_id'] ?? 0);
                $ruangId = (int) ($arguments['ruang_id'] ?? 0);

                JadwalUjian::query()->where('kegiatan_ujian_id', $this->kegiatan()->id)->findOrFail($jadwalId);
                RuangUjian::query()->where('kegiatan_ujian_id', $this->kegiatan()->id)->findOrFail($ruangId);

                $plot = PengawasSesiUjian::query()->firstOrNew([
                    'jadwal_ujian_id' => $jadwalId,
                    'ruang_ujian_id' => $ruangId,
                ]);
                $plot->jumlah_hadir = (int) $data['jumlah_hadir'];
                $plot->jumlah_tidak_hadir = (int) $data['jumlah_tidak_hadir'];
                $plot->catatan_kejadian = $data['catatan_kejadian'] ?? null;
                $plot->berita_acara_disahkan_at = Carbon::now();
                $plot->save();

                Notification::make()->success()->title('Berita acara disimpan')->send();
            });
    }

    public function tambahBukuTamuAction(): Action
    {
        return Action::make('tambahBukuTamu')
            ->label('Catat Tamu / Monitoring')
            ->visible(fn (): bool => $this->bolehKelola())
            ->modalHeading('Tambah Catatan Buku Tamu / Monitoring')
            ->modalSubmitActionLabel('Simpan')
            ->fillForm(fn (): array => [
                'tanggal' => now()->toDateString(),
            ])
            ->schema([
                DatePicker::make('tanggal')
                    ->label('Tanggal Kunjungan')
                    ->required(),
                TextInput::make('nama_tamu')
                    ->label('Nama Tamu / Petugas Monitoring')
                    ->required()
                    ->maxLength(255),
                TextInput::make('jabatan_instansi')
                    ->label('Jabatan / Instansi')
                    ->placeholder('Pengawas Madrasah / Kepala Madrasah')
                    ->maxLength(255),
                Textarea::make('keperluan_catatan')
                    ->label('Keperluan & Catatan Monitoring')
                    ->rows(3)
                    ->required(),
            ])
            ->action(function (array $data): void {
                abort_unless($this->bolehKelola(), 403);

                $this->kegiatan()->bukuTamu()->create($data);

                Notification::make()->success()->title('Catatan buku tamu ditambahkan')->send();
            });
    }

    public function hapusBukuTamu(int $id): void
    {
        abort_unless($this->bolehKelola(), 403);

        BukuTamuUjian::query()
            ->where('kegiatan_ujian_id', $this->kegiatan()->id)
            ->findOrFail($id)
            ->delete();

        Notification::make()->success()->title('Catatan buku tamu dihapus')->send();
    }

    public function simpanEvaluasiAction(): Action
    {
        return Action::make('simpanEvaluasi')
            ->label('Edit Evaluasi Laporan')
            ->visible(fn (): bool => $this->bolehKelola())
            ->modalHeading('Evaluasi & Tindak Lanjut Pelaksanaan Ujian')
            ->modalSubmitActionLabel('Simpan Evaluasi')
            ->modalWidth('2xl')
            ->fillForm(fn (): array => [
                'evaluasi_pelaksanaan' => $this->kegiatan()->evaluasi_pelaksanaan ?? '',
            ])
            ->schema([
                Textarea::make('evaluasi_pelaksanaan')
                    ->label('Ringkasan Evaluasi, Kendala & Tindak Lanjut')
                    ->rows(8)
                    ->required(),
            ])
            ->action(function (array $data): void {
                abort_unless($this->bolehKelola(), 403);

                $this->kegiatan()->update(['evaluasi_pelaksanaan' => $data['evaluasi_pelaksanaan']]);

                Notification::make()->success()->title('Evaluasi laporan disimpan')->send();
            });
    }
}
