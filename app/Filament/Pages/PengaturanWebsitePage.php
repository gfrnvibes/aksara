<?php

namespace App\Filament\Pages;

use App\Models\PengaturanWebsite;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * @property-read Schema $form
 */
class PengaturanWebsitePage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeAlt;

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Pengaturan Website';

    protected static ?string $title = 'Pengaturan Website & Profil';

    protected static ?string $slug = 'pengaturan-website';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User
            && $user->hasAnyRole(['super_admin', 'operator', 'kepala_madrasah', 'tata_usaha']);
    }

    public function mount(): void
    {
        $efektif = PengaturanWebsite::efektif();
        $db = PengaturanWebsite::query()->first();

        $this->form->fill([
            'nama' => $db->nama ?? $efektif['nama'],
            'nama_singkat' => $db->nama_singkat ?? $efektif['nama_singkat'],
            'jenjang' => $db->jenjang ?? $efektif['jenjang'],
            'wilayah' => $db->wilayah ?? $efektif['wilayah'],
            'slogan' => $db->slogan ?? $efektif['slogan'],
            'npsn' => $db->npsn ?? $efektif['npsn'],
            'akreditasi' => $db->akreditasi ?? $efektif['akreditasi'],
            'tentang' => $db->tentang ?? $efektif['tentang'],
            'visi' => $db->visi ?? $efektif['visi'],
            'misi' => $db->misi ?? $efektif['misi'],
            'alamat' => $db->alamat ?? $efektif['alamat'],
            'telepon' => $db->telepon ?? $efektif['telepon'],
            'whatsapp' => $db->whatsapp ?? $efektif['whatsapp'],
            'email' => $db->email ?? $efektif['email'],
            'peta' => $db->peta ?? $efektif['peta'],
            'instagram' => $db->instagram ?? ($efektif['sosial']['Instagram'] ?? null),
            'facebook' => $db->facebook ?? ($efektif['sosial']['Facebook'] ?? null),
            'youtube' => $db->youtube ?? ($efektif['sosial']['YouTube'] ?? null),
            'tiktok' => $db->tiktok ?? ($efektif['sosial']['TikTok'] ?? null),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedSchema::make('form'),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Tabs::make('PengaturanWebsite')
                    ->tabs([
                        Tab::make('Identitas & Tentang')
                            ->icon(Heroicon::OutlinedBuildingLibrary)
                            ->columns(2)
                            ->schema([
                                TextInput::make('nama')
                                    ->label('Nama Madrasah')
                                    ->required()
                                    ->maxLength(255),
                                TextInput::make('nama_singkat')
                                    ->label('Nama Singkat')
                                    ->maxLength(100),
                                TextInput::make('jenjang')
                                    ->label('Jenjang')
                                    ->maxLength(100),
                                TextInput::make('wilayah')
                                    ->label('Wilayah / Kota')
                                    ->maxLength(255),
                                TextInput::make('npsn')
                                    ->label('NPSN')
                                    ->maxLength(50),
                                TextInput::make('akreditasi')
                                    ->label('Akreditasi')
                                    ->placeholder('Contoh: A')
                                    ->maxLength(50),
                                TextInput::make('slogan')
                                    ->label('Slogan')
                                    ->maxLength(255)
                                    ->columnSpanFull(),
                                Textarea::make('tentang')
                                    ->label('Tentang Madrasah')
                                    ->rows(3)
                                    ->helperText('Tampil pada bagian pembuka halaman profil website.')
                                    ->columnSpanFull(),
                            ]),
                        Tab::make('Visi & Misi')
                            ->icon(Heroicon::OutlinedSparkles)
                            ->schema([
                                Textarea::make('visi')
                                    ->label('Visi Madrasah')
                                    ->rows(3)
                                    ->required(),
                                Repeater::make('misi')
                                    ->label('Daftar Misi Madrasah')
                                    ->schema([
                                        TextInput::make('judul')
                                            ->label('Judul Misi')
                                            ->required()
                                            ->maxLength(120),
                                        Textarea::make('isi')
                                            ->label('Uraian Misi')
                                            ->rows(2)
                                            ->required()
                                            ->maxLength(500),
                                    ])
                                    ->columns(1)
                                    ->reorderable()
                                    ->addActionLabel('Tambah Misi'),
                            ]),
                        Tab::make('Kontak & Media Sosial')
                            ->icon(Heroicon::OutlinedPhone)
                            ->schema([
                                Section::make('Kontak Resmi')
                                    ->columns(2)
                                    ->schema([
                                        Textarea::make('alamat')
                                            ->label('Alamat Lengkap')
                                            ->rows(2)
                                            ->columnSpanFull(),
                                        TextInput::make('telepon')
                                            ->label('Telepon')
                                            ->maxLength(100),
                                        TextInput::make('whatsapp')
                                            ->label('WhatsApp (format 628...)')
                                            ->placeholder('6281234567890')
                                            ->maxLength(50),
                                        TextInput::make('email')
                                            ->label('Email')
                                            ->email()
                                            ->maxLength(150),
                                        TextInput::make('peta')
                                            ->label('Tautan Google Maps')
                                            ->url()
                                            ->maxLength(500),
                                    ]),
                                Section::make('Media Sosial')
                                    ->description('Isi URL lengkap akun resmi madrasah. Kolom kosong tidak ditampilkan.')
                                    ->columns(2)
                                    ->schema([
                                        TextInput::make('instagram')
                                            ->label('Instagram')
                                            ->url()
                                            ->placeholder('https://instagram.com/...')
                                            ->maxLength(255),
                                        TextInput::make('facebook')
                                            ->label('Facebook')
                                            ->url()
                                            ->placeholder('https://facebook.com/...')
                                            ->maxLength(255),
                                        TextInput::make('youtube')
                                            ->label('YouTube')
                                            ->url()
                                            ->placeholder('https://youtube.com/@...')
                                            ->maxLength(255),
                                        TextInput::make('tiktok')
                                            ->label('TikTok')
                                            ->url()
                                            ->placeholder('https://tiktok.com/@...')
                                            ->maxLength(255),
                                    ]),
                            ]),
                    ]),
            ]);
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('lihatWebsite')
                ->label('Lihat Website')
                ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                ->color('gray')
                ->url(route('home'), shouldOpenInNewTab: true),
            Action::make('simpan')
                ->label('Simpan Pengaturan')
                ->icon(Heroicon::OutlinedCheck)
                ->keyBindings(['mod+s'])
                ->action(fn () => $this->simpan()),
        ];
    }

    public function simpan(): void
    {
        $state = $this->form->getState();
        $record = PengaturanWebsite::query()->first() ?? new PengaturanWebsite;
        $record->fill($state);
        $record->save();

        Notification::make()
            ->success()
            ->title('Pengaturan website tersimpan')
            ->send();
    }
}
