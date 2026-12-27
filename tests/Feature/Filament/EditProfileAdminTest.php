<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Joaopaulolndev\FilamentEditProfile\Livewire\EditPasswordForm;
use Joaopaulolndev\FilamentEditProfile\Livewire\EditProfileForm;
use Joaopaulolndev\FilamentEditProfile\Pages\EditProfilePage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

it('allows super admin to open and update profile and password', function () {
    $role = Role::firstOrCreate(['name' => config('filament-shield.super_admin.name')]);
    $admin = User::factory()->create([
        'name' => 'Administrator',
        'email' => 'admin@example.com',
        'password' => 'password',
    ]);
    $admin->assignRole($role);

    $this->actingAs($admin);

    $this->get(EditProfilePage::getUrl(panel: 'admin'))
        ->assertSuccessful();

    Livewire::test(EditProfileForm::class)
        ->fillForm([
            'name' => 'Admin Baru',
            'email' => 'admin.baru@mtsattaufiq.sch.id',
        ])
        ->call('updateProfile')
        ->assertHasNoFormErrors();

    expect($admin->fresh())
        ->name->toBe('Admin Baru')
        ->email->toBe('admin.baru@mtsattaufiq.sch.id');

    Livewire::test(EditPasswordForm::class)
        ->fillForm([
            'Current password' => 'password',
            'password' => 'Rahasia123!',
            'passwordConfirmation' => 'Rahasia123!',
        ])
        ->call('updatePassword')
        ->assertHasNoFormErrors();

    expect(Hash::check('Rahasia123!', $admin->fresh()->password))->toBeTrue();
});

it('preserves https scheme without port 80 behind cloudflare tunnel and traefik', function () {
    $response = $this->withHeaders([
        'Host' => 'mtsattaufiq.sch.id',
        'CF-Visitor' => '{"scheme":"https"}',
        'X-Forwarded-Proto' => 'http',
        'X-Forwarded-Port' => '80',
    ])->get('/admin/login');

    $response->assertSuccessful();
    expect($response->getContent())
        ->not->toContain('https://mtsattaufiq.sch.id:80')
        ->not->toContain('http://mtsattaufiq.sch.id');
});
