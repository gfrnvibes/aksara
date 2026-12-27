<?php

namespace App\Filament\Ujian\Resources\Ujians;

use App\Enums\JenisSoal;
use App\Enums\Semester;
use App\Filament\Resources\Kelas\KelasResource;
use App\Filament\Ujian\Concerns\AksesGuruAtauIzin;
use App\Filament\Ujian\Resources\Ujians\Pages\AnalisisUjian;
use App\Filament\Ujian\Resources\Ujians\Pages\CreateUjian;
use App\Filament\Ujian\Resources\Ujians\Pages\EditUjian;
use App\Filament\Ujian\Resources\Ujians\Pages\ListUjians;
use App\Filament\Ujian\Resources\Ujians\Pages\NilaiUjian;
use App\Models\KegiatanUjian;
use App\Models\Soal;
use App\Models\TahunAjaran;
use App\Models\Ujian;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Exams put together from the question bank and printed on paper. Same access as the bank ({@see AksesGuruAtauIzin}).
 */
class UjianResource extends Resource
{
    use AksesGuruAtauIzin;

    protected static ?string $model = Ujian::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'Ujian';

    protected static ?string $pluralModelLabel = 'Ujian';

    public static function getNavigationLabel(): string
    {
        return static::bolehKelolaResmi() ? 'Ujian' : 'Tugas / Ujian';
    }

    public const string PETUNJUK = "1. Berdoalah sebelum mengerjakan soal.\n2. Tulis nama, kelas, dan nomor peserta pada lembar jawaban.\n3. Bacalah setiap soal dengan teliti sebelum menjawab.\n4. Kerjakan soal yang dianggap mudah terlebih dahulu.\n5. Periksa kembali jawaban sebelum diserahkan kepada pengawas.";

    protected static function izin(): string
    {
        return 'Ujian';
    }

    public static function bolehKelolaResmi(): bool
    {
        $user = static::pengguna();

        return static::adalahSuperAdmin($user) || ($user?->can('Create:Ujian') ?? false);
    }

    public static function getEloquentQuery(): Builder
    {
        $user = static::pengguna();

        if (static::bolehKelolaResmi()) {
            return parent::getEloquentQuery();
        }

        $pasangan = static::pembagianGuru($user)
            ->join('kelas', 'kelas.id', '=', 'pembagian_mengajars.kelas_id')
            ->toBase()
            ->distinct()
            ->get(['pembagian_mengajars.mata_pelajaran_id', 'kelas.tingkat']);

        return parent::getEloquentQuery()
            ->where(function (Builder $query) use ($user, $pasangan): void {
                $query->where('user_id', $user !== null ? $user->id : 0);

                foreach ($pasangan as $p) {
                    $query->orWhere(fn (Builder $sub) => $sub
                        ->where('mata_pelajaran_id', (int) $p->mata_pelajaran_id)
                        ->where('tingkat', (int) $p->tingkat));
                }
            });
    }

    public static function getAuthorizationResponse(string|UnitEnum $action, ?Model $record = null): Response
    {
        $user = static::pengguna();
        $actionName = $action instanceof UnitEnum ? $action->name : $action;

        if ($user === null) {
            return Response::deny();
        }

        if (static::bolehKelolaResmi()) {
            return Response::allow();
        }

        $guru = static::guruAktif($user);
        $milikSendiri = $record !== null && $record->getAttribute('user_id') === $user->id;
        $ujianResmiGuru = $record instanceof Ujian
            && $record->isResmi()
            && static::getEloquentQuery()->whereKey($record->getKey())->exists();

        $boleh = match ($actionName) {
            'viewAny' => $guru,
            'view' => $guru && ($record === null || static::getEloquentQuery()->whereKey($record->getKey())->exists()),
            'create' => $guru && static::pilihanMapel() !== [],
            'update' => $guru && ($ujianResmiGuru || $milikSendiri),
            'delete' => $guru && $record instanceof Ujian && ! $record->isResmi() && $milikSendiri,
            'deleteAny' => $guru,
            default => false,
        };

        return $boleh ? Response::allow() : Response::deny();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Langkah 1 · Identitas Ujian')
                    ->description('Tentukan nama ujian, mata pelajaran, dan kelas yang akan diujikan.')
                    ->columns(3)
                    ->schema([
                        TextInput::make('nama')
                            ->label('Nama Ujian')
                            ->datalist(['Penilaian Tengah Semester', 'Penilaian Akhir Semester', 'Penilaian Akhir Tahun', 'Asesmen Sumatif Akhir Semester', 'Ulangan Harian'])
                            ->disabled(fn (?Ujian $record): bool => $record !== null && $record->isResmi() && ! static::bolehKelolaResmi())
                            ->required()
                            ->maxLength(255)
                            ->columnSpan(2),
                        Select::make('kategori')
                            ->label('Kategori')
                            ->options(Ujian::opsiKategori())
                            ->default(Ujian::KATEGORI_RESMI)
                            ->visible(fn (): bool => static::bolehKelolaResmi())
                            ->required(),
                        Select::make('tahun_ajaran_id')
                            ->label('Tahun Ajaran')
                            ->options(fn (): array => TahunAjaran::query()->orderByDesc('nama')->pluck('nama', 'id')->all())
                            ->default(fn (): ?int => TahunAjaran::query()->where('is_aktif', true)->value('id'))
                            ->disabled(fn (?Ujian $record): bool => $record !== null && $record->isResmi() && ! static::bolehKelolaResmi())
                            ->required(),
                        Select::make('mata_pelajaran_id')
                            ->label('Mata Pelajaran')
                            ->options(static::pilihanMapel(...))
                            ->searchable()
                            ->live()
                            ->disabled(fn (?Ujian $record): bool => $record !== null && $record->isResmi() && ! static::bolehKelolaResmi())
                            ->required(),
                        Select::make('tingkat')
                            ->label('Kelas')
                            ->options(KelasResource::getTingkatOptions())
                            ->live()
                            ->disabled(fn (?Ujian $record): bool => $record !== null && $record->isResmi() && ! static::bolehKelolaResmi())
                            ->required(),
                        Select::make('semester')
                            ->options(Semester::class)
                            ->default(fn (): Semester => Semester::berdasarkanTanggal(now()))
                            ->disabled(fn (?Ujian $record): bool => $record !== null && $record->isResmi() && ! static::bolehKelolaResmi())
                            ->required(),
                    ]),
                Section::make('Langkah 2 · Pengaturan, Jadwal & Petunjuk')
                    ->description('Atur tanggal, waktu pengerjaan, jumlah paket acak, dan petunjuk umum.')
                    ->columns(3)
                    ->schema([
                        DatePicker::make('tanggal')
                            ->label('Tanggal Ujian'),
                        TextInput::make('durasi_menit')
                            ->label('Waktu')
                            ->suffix('menit')
                            ->numeric()
                            ->integer()
                            ->minValue(5)
                            ->maxValue(300)
                            ->default(90)
                            ->required(),
                        Select::make('jumlah_paket')
                            ->label('Paket Soal')
                            ->options([1 => '1 paket (A)', 2 => '2 paket (A, B)', 3 => '3 paket (A–C)', 4 => '4 paket (A–D)'])
                            ->default(1)
                            ->selectablePlaceholder(false)
                            ->hintIcon(Heroicon::OutlinedInformationCircle, tooltip: 'Paket B dan seterusnya berisi soal yang sama, dengan urutan soal dan pilihan jawaban diacak.')
                            ->required(),
                        Select::make('sumber_soal')
                            ->label('Sumber Soal')
                            ->options([
                                Ujian::SUMBER_BANK_SOAL => 'Bank Soal Aksara',
                                Ujian::SUMBER_MGMP => 'Naskah MGMP / Kertas',
                            ])
                            ->default(Ujian::SUMBER_BANK_SOAL)
                            ->selectablePlaceholder(false)
                            ->live()
                            ->required(),
                        TextInput::make('kkm')
                            ->label('KKM / KKTP')
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->maxValue(100)
                            ->default(75)
                            ->required(),
                        Select::make('kegiatan_ujian_id')
                            ->label('Kegiatan Ujian (Kartu & Denah)')
                            ->options(fn (): array => KegiatanUjian::query()->orderByDesc('id')->pluck('nama', 'id')->all())
                            ->searchable()
                            ->nullable(),
                        Textarea::make('petunjuk')
                            ->label('Petunjuk Umum')
                            ->default(static::PETUNJUK)
                            ->rows(4)
                            ->columnSpanFull(),
                    ]),
                Section::make('Langkah 3 · Pilih Soal (Manual atau Ambil Otomatis)')
                    ->key('bagian-soal')
                    ->description('Klik "Ambil Soal Otomatis" untuk langsung menarik soal siap pakai dari Bank Soal sesuai jumlah per jenis, atau pilih manual di bawah ini.')
                    ->headerActions([
                        Action::make('ambilOtomatis')
                            ->label('Ambil Soal Otomatis')
                            ->icon(Heroicon::OutlinedSparkles)
                            ->color('primary')
                            ->modalHeading('Ambil Soal Otomatis dari Bank Soal')
                            ->modalDescription('Tentukan jumlah soal yang ingin diambil secara otomatis dari soal berstatus Siap pada Mapel & Kelas yang dipilih.')
                            ->modalWidth('md')
                            ->schema([
                                TextInput::make('jumlah_pg')->label('Pilihan Ganda (PG)')->numeric()->integer()->minValue(0)->default(20)->required(),
                                TextInput::make('jumlah_pg_kompleks')->label('PG Kompleks')->numeric()->integer()->minValue(0)->default(5)->required(),
                                TextInput::make('jumlah_benar_salah')->label('Benar / Salah')->numeric()->integer()->minValue(0)->default(5)->required(),
                                TextInput::make('jumlah_menjodohkan')->label('Menjodohkan')->numeric()->integer()->minValue(0)->default(3)->required(),
                                TextInput::make('jumlah_esai')->label('Esai / Uraian')->numeric()->integer()->minValue(0)->default(5)->required(),
                            ])
                            ->action(function (array $data, Get $get, Set $set): void {
                                $mapelId = $get('mata_pelajaran_id');
                                $tingkat = $get('tingkat');

                                if (blank($mapelId) || blank($tingkat)) {
                                    Notification::make()->warning()->title('Pilih Mata Pelajaran dan Kelas terlebih dahulu pada Langkah 1.')->send();

                                    return;
                                }

                                $kebutuhan = [
                                    JenisSoal::PilihanGanda->value => (int) ($data['jumlah_pg'] ?? 0),
                                    JenisSoal::PgKompleks->value => (int) ($data['jumlah_pg_kompleks'] ?? 0),
                                    JenisSoal::BenarSalah->value => (int) ($data['jumlah_benar_salah'] ?? 0),
                                    JenisSoal::Menjodohkan->value => (int) ($data['jumlah_menjodohkan'] ?? 0),
                                    JenisSoal::Esai->value => (int) ($data['jumlah_esai'] ?? 0),
                                ];

                                $butirRaw = $get('butir');
                                $butirBaru = is_array($butirRaw) ? array_values($butirRaw) : [];
                                $sudahAda = [];
                                foreach ($butirBaru as $baris) {
                                    if (is_array($baris) && filled($baris['soal_id'] ?? null)) {
                                        $sudahAda[] = (int) $baris['soal_id'];
                                    }
                                }
                                $ditambahkan = 0;

                                foreach ($kebutuhan as $jenis => $jumlah) {
                                    if ($jumlah <= 0) {
                                        continue;
                                    }

                                    $soals = Soal::query()
                                        ->where('mata_pelajaran_id', $mapelId)
                                        ->where('tingkat', $tingkat)
                                        ->where('is_siap', true)
                                        ->where('jenis', $jenis)
                                        ->when($sudahAda !== [], fn ($q) => $q->whereNotIn('id', $sudahAda))
                                        ->inRandomOrder()
                                        ->limit($jumlah)
                                        ->pluck('id');

                                    foreach ($soals as $soalId) {
                                        $sudahAda[] = (int) $soalId;
                                        $butirBaru[] = ['soal_id' => (int) $soalId, 'bobot' => 1];
                                        $ditambahkan++;
                                    }
                                }

                                $set('butir', $butirBaru);

                                Notification::make()
                                    ->success()
                                    ->title("{$ditambahkan} soal berhasil ditambahkan otomatis")
                                    ->body($ditambahkan === 0 ? 'Pastikan Bank Soal untuk Mapel & Kelas ini sudah memiliki soal berstatus Siap.' : null)
                                    ->send();
                            }),
                    ])
                    ->schema([
                        Repeater::make('butir')
                            ->hiddenLabel()
                            ->relationship()
                            ->orderColumn('urutan')
                            ->table([
                                TableColumn::make('Soal'),
                                TableColumn::make('Bobot')->width('7rem'),
                            ])
                            ->schema([
                                Select::make('soal_id')
                                    ->options(fn (Get $get): array => static::pilihanSoal($get('../../mata_pelajaran_id'), $get('../../tingkat')))
                                    ->searchable()
                                    ->disableOptionsWhenSelectedInSiblingRepeaterItems()
                                    ->required(),
                                TextInput::make('bobot')
                                    ->numeric()
                                    ->integer()
                                    ->minValue(1)
                                    ->maxValue(100)
                                    ->default(1)
                                    ->required(),
                            ])
                            ->defaultItems(0)
                            ->addActionLabel('Tambah soal'),
                    ]),
            ]);
    }

    /**
     * The ready questions of a subject and grade, labelled for the picker.
     *
     * @return array<int, string>
     */
    public static function pilihanSoal(mixed $mataPelajaranId, mixed $tingkat): array
    {
        if (blank($mataPelajaranId) || blank($tingkat)) {
            return [];
        }

        // Every row of the exam's question list asks for these options; load them once per request.
        return once(fn (): array => Soal::query()
            ->select(['id', 'jenis', 'pertanyaan'])
            ->where('mata_pelajaran_id', $mataPelajaranId)
            ->where('tingkat', $tingkat)
            ->where('is_siap', true)
            ->orderBy('jenis')
            ->orderBy('id')
            ->get()
            ->mapWithKeys(fn (Soal $soal): array => [$soal->id => "[{$soal->jenis->getLabel()}] ".str(html_entity_decode(strip_tags($soal->pertanyaan)))->squish()->limit(110)])
            ->all());
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->defaultGroup('nama')
            ->groups(['nama', 'tingkat'])
            ->modifyQueryUsing(fn ($query) => $query
                ->when(static::bolehKelolaResmi(), fn ($q) => $q->where('kategori', Ujian::KATEGORI_RESMI))
                ->with(['mataPelajaran', 'tahunAjaran'])
                ->withCount([
                    'butir',
                    'peserta as sudah_dinilai_count' => fn ($q) => $q->whereNotNull('nilai'),
                ]))
            ->columns([
                TextColumn::make('mataPelajaran.nama')
                    ->label('Mata Pelajaran & Kelas')
                    ->description(fn (Ujian $record): string => 'Kelas '.(KelasResource::getTingkatOptions()[$record->tingkat] ?? $record->tingkat)." · {$record->nama}")
                    ->searchable(),
                TextColumn::make('status_kesiapan')
                    ->label('Status')
                    ->badge()
                    ->state(fn (Ujian $record): string => match (true) {
                        ! $record->isMgmp() && (int) ($record->butir_count ?? 0) === 0 => 'Belum ada soal',
                        (int) ($record->sudah_dinilai_count ?? 0) > 0 => 'Sudah Dinilai',
                        default => 'Siap Cetak',
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'Belum ada soal' => 'danger',
                        'Sudah Dinilai' => 'info',
                        default => 'success',
                    }),
                TextColumn::make('tanggal')
                    ->date('d-m-Y')
                    ->placeholder('-'),
                TextColumn::make('butir_count')
                    ->label('Soal'),
                TextColumn::make('jumlah_paket')
                    ->label('Paket'),
            ])
            ->recordActions([
                ActionGroup::make([
                    ...array_map(fn (string $paket): Action => Action::make("naskah{$paket}")
                        ->label("Naskah Paket {$paket} (untuk siswa)")
                        ->icon(Heroicon::OutlinedDocumentText)
                        ->visible(fn (Ujian $record): bool => in_array($paket, $record->daftarPaket(), true))
                        ->url(fn (Ujian $record): string => route('ujian.cetak', ['ujian' => $record, 'dokumen' => 'naskah', 'paket' => $paket]), shouldOpenInNewTab: true),
                        range('A', chr(64 + Ujian::PAKET_MAKS))),
                    Action::make('ljk')
                        ->label('Lembar Jawaban Siswa (LJS)')
                        ->icon(Heroicon::OutlinedQrCode)
                        ->url(fn (Ujian $record): string => route('ujian.cetak', ['ujian' => $record, 'dokumen' => 'ljk']), shouldOpenInNewTab: true),
                    Action::make('kunci')
                        ->label('Kunci Jawaban (pegangan guru)')
                        ->icon(Heroicon::OutlinedKey)
                        ->url(fn (Ujian $record): string => route('ujian.cetak', ['ujian' => $record, 'dokumen' => 'kunci']), shouldOpenInNewTab: true),
                    Action::make('kisiKisi')
                        ->label('Kisi-kisi (administrasi)')
                        ->icon(Heroicon::OutlinedTableCells)
                        ->visible(fn (Ujian $record): bool => ! $record->isMgmp())
                        ->url(fn (Ujian $record): string => route('ujian.cetak', ['ujian' => $record, 'dokumen' => 'kisi-kisi']), shouldOpenInNewTab: true),
                ])->label('Cetak')->icon(Heroicon::OutlinedPrinter)->button()->color('gray'),
                Action::make('nilai')
                    ->label('Nilai')
                    ->icon(Heroicon::OutlinedClipboardDocumentList)
                    ->color('primary')
                    ->button()
                    ->url(fn (Ujian $record): string => static::getUrl('nilai', ['record' => $record])),
                ActionGroup::make([
                    ViewAction::make()->hidden(fn (Ujian $record): bool => static::canEdit($record)),
                    EditAction::make(),
                    DeleteAction::make(),
                ])->icon(Heroicon::OutlinedEllipsisVertical)->color('gray'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUjians::route('/'),
            'create' => CreateUjian::route('/create'),
            'edit' => EditUjian::route('/{record}/edit'),
            'nilai' => NilaiUjian::route('/{record}/nilai'),
            'analisis' => AnalisisUjian::route('/{record}/analisis'),
        ];
    }
}
