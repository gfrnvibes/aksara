<?php

namespace App\Models;

use App\Models\Concerns\CatatAktivitas;
use BokshornIt\FilamentActivityTimeline\Contracts\ProvidesActivityTitle;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasAvatar;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property int|null $siswa_id
 * @property string $name
 * @property string|null $email Optional for teachers, who sign in with their NIP, NUPTK or phone number.
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property bool $wajib_ganti_password Set on accounts created for teachers until they choose their own password.
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Gtk|null $gtk
 * @property-read Siswa|null $siswa
 */
#[Fillable(['siswa_id', 'name', 'email', 'password', 'wajib_ganti_password', 'avatar_url'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, HasAvatar, ProvidesActivityTitle
{
    use CatatAktivitas;

    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'wajib_ganti_password' => 'boolean',
        ];
    }

    /** Financial write access is an additional role, independent of a teacher's GTK account. */
    public function bolehKelolaKeuangan(): bool
    {
        return $this->hasAnyRole(['bendahara', config('filament-shield.super_admin.name')]);
    }

    /** Principal may inspect financial pages and reports in read-only mode. */
    public function bolehLihatKeuangan(): bool
    {
        return $this->bolehKelolaKeuangan() || $this->hasRole('kepala_madrasah');
    }

    /** Curriculum staff and principal may print other teachers' lesson plans. */
    public function bolehLihatPerangkatAjarLain(): bool
    {
        return $this->hasAnyRole([
            config('filament-shield.super_admin.name'),
            'kepala_madrasah',
            'wk_kurikulum',
        ]);
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return match ($panel->getId()) {
            'bendahara' => $this->bolehLihatKeuangan(),
            'guru' => $this->gtk()->aktif()->exists(),
            'ujian' => $this->hasRole(config('filament-shield.super_admin.name'))
                || $this->gtk()->aktif()->exists()
                || $this->can('ViewAny:Soal')
                || $this->can('ViewAny:KegiatanUjian'),
            'akreditasi' => $this->hasRole(config('filament-shield.super_admin.name'))
                || $this->can('ViewAny:AkreditasiDokumen')
                || $this->can('ViewAny:EdmEvaluasi'),
            default => $this->hasRole(config('filament-shield.super_admin.name'))
                || $this->getAllPermissions()->contains(
                    fn ($permission): bool => ! str_ends_with($permission->name, ':AkreditasiDokumen')
                        && ! str_ends_with($permission->name, ':AkreditasiBukti'),
                ),
        };
    }

    /**
     * @return HasOne<Gtk, $this>
     */
    public function gtk(): HasOne
    {
        return $this->hasOne(Gtk::class);
    }

    /**
     * @return BelongsTo<Siswa, $this>
     */
    public function siswa(): BelongsTo
    {
        return $this->belongsTo(Siswa::class);
    }

    /**
     * The account a login form identifier belongs to: an email address, or the NIP, NUPTK or phone number of the
     * GTK linked to the account.
     */
    public static function cariDariLogin(string $login): ?self
    {
        $login = trim($login);

        if ($login === '') {
            return null;
        }

        if (str_contains($login, '@')) {
            return static::query()->where('email', $login)->first();
        }

        $gtk = Gtk::query()
            ->whereNotNull('user_id')
            ->where(fn (Builder $query) => $query
                ->where('nip', $login)
                ->orWhere('nuptk', $login)
                ->when(Gtk::normalkanNomorHp($login), fn (Builder $query, string $nomor) => $query->orWhere('nomor_hp', $nomor)))
            ->first();

        return $gtk?->user;
    }

    /**
     * Whether the user is the homeroom teacher of the class.
     */
    public function adalahWaliKelas(?int $kelasId): bool
    {
        return $kelasId !== null && $this->gtk !== null && $this->gtk->kelasPerwalian()->whereKey($kelasId)->exists();
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        $initials = Str::initials($this->name, true);

        return Str::length($initials) > 1
            ? Str::substr($initials, 0, 1).Str::substr($initials, -1)
            : $initials;
    }

    public function activityTitle(): ?string
    {
        return $this->name;
    }

    public function getFilamentAvatarUrl(): ?string
    {
        $avatarColumn = (string) config('filament-edit-profile.avatar_column', 'avatar_url');
        $path = $this->{$avatarColumn};

        if (! is_string($path) || $path === '') {
            return null;
        }

        return Storage::disk((string) config('filament-edit-profile.disk', 'public'))->url($path);
    }
}
