<?php

namespace App\Filament\Ujian\Resources\KegiatanUjians\Pages;

use App\Filament\Resources\Kelas\KelasResource;
use App\Filament\Ujian\Resources\KegiatanUjians\KegiatanUjianResource;
use App\Models\Gtk;
use App\Models\JadwalUjian;
use App\Models\KegiatanUjian;
use App\Models\PengawasSesiUjian;
use App\Models\RuangUjian;
use App\Models\Ujian;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

class KelolaJadwalPengawas extends Page
{
    use InteractsWithRecord;

    protected static string $resource = KegiatanUjianResource::class;

    protected string $view = 'filament.ujian.kelola-jadwal-pengawas';

    protected static ?string $title = 'Jadwal Ujian & Pengawas Ruang';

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
        $jumlahSesi = $kegiatan->jadwalUjian()->where('is_istirahat', false)->count();
        $jumlahRuang = $kegiatan->ruang()->count();

        return "{$kegiatan->nama} · {$jumlahSesi} Sesi Ujian · {$jumlahRuang} Ruang. Klik sel (+) untuk memilih pengawas satu per satu.";
    }

    /**
     * @return Collection<int, RuangUjian>
     */
    public function daftarRuang(): Collection
    {
        return $this->kegiatan()->ruang()->get();
    }

    /**
     * @return array<int, array{tanggal: string, label: string, sesi: Collection<int, JadwalUjian>}>
     */
    public function jadwalPerHari(): array
    {
        $semuaSesi = $this->kegiatan()->jadwalUjian()
            ->with(['ujian.mataPelajaran', 'pengawasSesi.pengawas'])
            ->get();

        return $semuaSesi
            ->groupBy(fn (JadwalUjian $sesi): string => $sesi->tanggal->toDateString())
            ->map(function (Collection $sesiHari, string $tanggal): array {
                $contoh = $sesiHari->first();

                return [
                    'tanggal' => $tanggal,
                    'label' => $contoh->tanggal->translatedFormat('l, d M Y'),
                    'sesi' => $sesiHari->values(),
                ];
            })
            ->values()
            ->all();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('tambahSesi')
                ->label('Tambah Mapel / Sesi')
                ->icon(Heroicon::OutlinedPlus)
                ->color('primary')
                ->visible(fn (): bool => $this->bolehKelola())
                ->modalHeading('Tambah Slot Mapel / Sesi Ujian')
                ->modalSubmitActionLabel('Simpan Sesi')
                ->fillForm(fn (): array => [
                    'tanggal' => $this->kegiatan()->tanggal_mulai?->toDateString() ?? now()->toDateString(),
                    'jam_mulai' => '07:30',
                    'jam_selesai' => '09:00',
                    'is_istirahat' => false,
                ])
                ->schema($this->skemaSesi())
                ->action(function (array $data): void {
                    abort_unless($this->bolehKelola(), 403);

                    $kegiatan = $this->kegiatan();
                    $urutan = (int) $kegiatan->jadwalUjian()->whereDate('tanggal', $data['tanggal'])->max('urutan') + 1;

                    $kegiatan->jadwalUjian()->create([
                        ...$data,
                        'nama_mapel' => ! empty($data['is_istirahat']) && blank($data['nama_mapel'] ?? null)
                            ? 'Istirahat'
                            : $data['nama_mapel'],
                        'urutan' => $urutan,
                    ]);

                    Notification::make()->success()->title('Sesi ujian ditambahkan')->send();
                }),
            Action::make('cetakJadwal')
                ->label('Cetak Jadwal & Pengawas')
                ->icon(Heroicon::OutlinedPrinter)
                ->color('gray')
                ->url(fn (): string => route('ujian.perangkat.cetak', ['kegiatan' => $this->kegiatan(), 'dokumen' => 'jadwal-pengawas']))
                ->openUrlInNewTab(),
            Action::make('kembaliPerangkat')
                ->label('Kembali ke Perangkat Ujian')
                ->icon(Heroicon::OutlinedArrowLeft)
                ->color('gray')
                ->url(fn (): string => KegiatanUjianResource::getUrl('perangkat', ['record' => $this->kegiatan()])),
        ];
    }

    public function ubahSesiAction(): Action
    {
        return Action::make('ubahSesi')
            ->label('Ubah Sesi')
            ->visible(fn (): bool => $this->bolehKelola())
            ->modalHeading('Ubah Slot Mapel / Sesi Ujian')
            ->modalSubmitActionLabel('Simpan Perubahan')
            ->fillForm(function (array $arguments): array {
                $sesi = JadwalUjian::query()
                    ->where('kegiatan_ujian_id', $this->kegiatan()->id)
                    ->findOrFail((int) ($arguments['jadwal_id'] ?? 0));

                return [
                    'tanggal' => $sesi->tanggal->toDateString(),
                    'jam_mulai' => $sesi->jam_mulai,
                    'jam_selesai' => $sesi->jam_selesai,
                    'is_istirahat' => $sesi->is_istirahat,
                    'ujian_id' => $sesi->ujian_id,
                    'nama_mapel' => $sesi->nama_mapel,
                    'tingkat' => $sesi->tingkat,
                ];
            })
            ->schema($this->skemaSesi())
            ->extraModalFooterActions([
                Action::make('hapusSesi')
                    ->label('Hapus Sesi')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->cancelParentActions()
                    ->action(function (array $arguments): void {
                        abort_unless($this->bolehKelola(), 403);

                        JadwalUjian::query()
                            ->where('kegiatan_ujian_id', $this->kegiatan()->id)
                            ->findOrFail((int) ($arguments['jadwal_id'] ?? 0))
                            ->delete();

                        Notification::make()->success()->title('Sesi ujian dihapus')->send();
                    }),
            ])
            ->action(function (array $data, array $arguments): void {
                abort_unless($this->bolehKelola(), 403);

                $sesi = JadwalUjian::query()
                    ->where('kegiatan_ujian_id', $this->kegiatan()->id)
                    ->findOrFail((int) ($arguments['jadwal_id'] ?? 0));

                $sesi->update($data);

                Notification::make()->success()->title('Sesi ujian diperbarui')->send();
            });
    }

    public function aturPengawasAction(): Action
    {
        return Action::make('aturPengawas')
            ->label('Pilih Pengawas')
            ->visible(fn (): bool => $this->bolehKelola())
            ->modalHeading(function (array $arguments): string {
                $sesi = JadwalUjian::query()->find((int) ($arguments['jadwal_id'] ?? 0));
                $ruang = RuangUjian::query()->find((int) ($arguments['ruang_id'] ?? 0));

                return ($sesi->nama_mapel ?? 'Sesi').' · '.($ruang->nama ?? 'Ruang');
            })
            ->modalDescription(function (array $arguments): ?string {
                $sesi = JadwalUjian::query()->find((int) ($arguments['jadwal_id'] ?? 0));

                return $sesi ? $sesi->tanggal->translatedFormat('l, d M Y').' · '.$sesi->rentangJam() : null;
            })
            ->modalSubmitActionLabel('Simpan Pengawas')
            ->fillForm(function (array $arguments): array {
                $plot = PengawasSesiUjian::query()
                    ->where('jadwal_ujian_id', (int) ($arguments['jadwal_id'] ?? 0))
                    ->where('ruang_ujian_id', (int) ($arguments['ruang_id'] ?? 0))
                    ->first();

                return ['gtk_id' => $plot?->gtk_id];
            })
            ->schema([
                Select::make('gtk_id')
                    ->label('Pengawas Ruang (GTK)')
                    ->placeholder('— Kosongkan (Belum ada pengawas) —')
                    ->options(fn (): array => Gtk::query()->aktif()->orderBy('nama')->pluck('nama', 'id')->all())
                    ->searchable()
                    ->preload(),
            ])
            ->action(function (array $data, array $arguments): void {
                abort_unless($this->bolehKelola(), 403);

                $jadwalId = (int) ($arguments['jadwal_id'] ?? 0);
                $ruangId = (int) ($arguments['ruang_id'] ?? 0);

                JadwalUjian::query()->where('kegiatan_ujian_id', $this->kegiatan()->id)->findOrFail($jadwalId);
                RuangUjian::query()->where('kegiatan_ujian_id', $this->kegiatan()->id)->findOrFail($ruangId);

                $gtkId = filled($data['gtk_id'] ?? null) ? (int) $data['gtk_id'] : null;

                if ($gtkId !== null) {
                    $bentrok = PengawasSesiUjian::query()
                        ->with('ruangUjian')
                        ->where('jadwal_ujian_id', $jadwalId)
                        ->where('gtk_id', $gtkId)
                        ->where('ruang_ujian_id', '!=', $ruangId)
                        ->first();

                    if ($bentrok !== null) {
                        throw ValidationException::withMessages([
                            'mountedActions.0.data.gtk_id' => "Pengawas ini sudah bertugas di {$bentrok->ruangUjian->nama} pada sesi yang sama.",
                        ]);
                    }
                }

                $plot = PengawasSesiUjian::query()->firstOrNew([
                    'jadwal_ujian_id' => $jadwalId,
                    'ruang_ujian_id' => $ruangId,
                ]);
                $plot->gtk_id = $gtkId;
                $plot->save();

                Notification::make()->success()->title('Pengawas ruang diperbarui')->send();
            });
    }

    /**
     * @return array<int, Field>
     */
    protected function skemaSesi(): array
    {
        return [
            DatePicker::make('tanggal')
                ->label('Tanggal Ujian')
                ->required(),
            TextInput::make('jam_mulai')
                ->label('Jam Mulai')
                ->placeholder('07:30')
                ->required()
                ->maxLength(10),
            TextInput::make('jam_selesai')
                ->label('Jam Selesai')
                ->placeholder('09:00')
                ->required()
                ->maxLength(10),
            Toggle::make('is_istirahat')
                ->label('Baris Istirahat')
                ->default(false)
                ->live()
                ->afterStateUpdated(function (bool $state, Set $set): void {
                    if ($state) {
                        $set('ujian_id', null);
                        $set('nama_mapel', 'Istirahat');
                    }
                }),
            Select::make('ujian_id')
                ->label('Tautkan ke Data Ujian (Opsional)')
                ->placeholder('Pilih jika ingin terhubung ke data ujian')
                ->options(fn (): array => $this->kegiatan()->ujian()->orderBy('nama')->pluck('nama', 'id')->all())
                ->searchable()
                ->live()
                ->hidden(fn (Get $get): bool => (bool) $get('is_istirahat'))
                ->afterStateUpdated(function (?string $state, Set $set): void {
                    if (blank($state)) {
                        return;
                    }
                    $ujian = Ujian::query()->with('mataPelajaran')->find((int) $state);
                    if ($ujian !== null) {
                        $set('nama_mapel', $ujian->mataPelajaran->nama ?? $ujian->nama);
                        $set('tingkat', $ujian->tingkat);
                    }
                }),
            TextInput::make('nama_mapel')
                ->label('Nama Mapel / Label Sesi')
                ->placeholder('Contoh: Matematika')
                ->required()
                ->maxLength(255),
            Select::make('tingkat')
                ->label('Tingkat (Opsional)')
                ->options(KelasResource::getTingkatOptions())
                ->hidden(fn (Get $get): bool => (bool) $get('is_istirahat')),
        ];
    }
}
