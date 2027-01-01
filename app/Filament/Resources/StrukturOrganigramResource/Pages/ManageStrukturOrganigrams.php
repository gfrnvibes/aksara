<?php

namespace App\Filament\Resources\StrukturOrganigramResource\Pages;

use App\Filament\Resources\StrukturOrganigramResource;
use App\Models\Gtk;
use App\Models\StrukturOrganigram;
use App\Models\TahunAjaran;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;

class ManageStrukturOrganigrams extends ManageRecords
{
    protected static string $resource = StrukturOrganigramResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sinkronGtk')
                ->label('Sinkronkan dari Jabatan GTK')
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('gray')
                ->requiresConfirmation()
                ->modalDescription('Menambahkan jabatan struktural yang belum ada berdasarkan data Tahun Ajaran aktif dan peran GTK.')
                ->action(function (): void {
                    $tahunAktif = TahunAjaran::query()->where('is_aktif', true)->first();
                    $gtkAktif = Gtk::query()->aktif()->with('user.roles')->get();
                    $ditambah = 0;

                    $kepala = $gtkAktif->first(fn (Gtk $g): bool => $g->user?->roles->contains('name', 'kepala_madrasah') ?? false);
                    if ($kepala !== null || filled($tahunAktif?->kepala_madrasah)) {
                        $exists = StrukturOrganigram::query()->where('tingkat', 1)->exists();
                        if (! $exists) {
                            StrukturOrganigram::query()->create([
                                'tingkat' => 1,
                                'jabatan' => 'Kepala Madrasah',
                                'gtk_id' => $kepala?->id,
                                'nama_manual' => $kepala === null ? $tahunAktif->kepala_madrasah : null,
                                'keterangan' => filled($tahunAktif?->nip_kepala_madrasah) ? "NIP. {$tahunAktif->nip_kepala_madrasah}" : null,
                                'urutan' => 1,
                                'is_aktif' => true,
                            ]);
                            $ditambah++;
                        }
                    }

                    $roles = [
                        'wk_kurikulum' => 'Wakil Bidang Kurikulum',
                        'wk_kesiswaan' => 'Wakil Bidang Kesiswaan',
                        'tata_usaha' => 'Kepala Tata Usaha',
                        'bendahara' => 'Bendahara Madrasah',
                        'tim_akreditasi' => 'Koordinator Akreditasi',
                        'operator' => 'Operator Madrasah',
                    ];

                    $urutan = 1;
                    foreach ($roles as $roleKey => $label) {
                        $pemegang = $gtkAktif->first(fn (Gtk $g): bool => $g->user?->roles->contains('name', $roleKey) ?? false);
                        if ($pemegang === null) {
                            $urutan++;

                            continue;
                        }
                        $sudah = StrukturOrganigram::query()->where('jabatan', $label)->exists();
                        if (! $sudah) {
                            StrukturOrganigram::query()->create([
                                'tingkat' => 2,
                                'jabatan' => $label,
                                'gtk_id' => $pemegang->id,
                                'urutan' => $urutan,
                                'is_aktif' => true,
                            ]);
                            $ditambah++;
                        }
                        $urutan++;
                    }

                    Notification::make()
                        ->success()
                        ->title('Sinkronisasi selesai')
                        ->body("{$ditambah} posisi organigram ditambahkan.")
                        ->send();
                }),
            CreateAction::make()
                ->label('Tambah Posisi'),
        ];
    }
}
