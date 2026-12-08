<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class AccountSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const ROLES = [
        'admin', 'kecamatan', 'kelurahan', 'fo', 'kasi_pemerintahan',
        'lurah', 'kasi_umum', 'sekcam', 'camat',
    ];

    public function test_every_role_can_open_settings_and_sees_logout_in_menu(): void
    {
        foreach (self::ROLES as $role) {
            $user = User::factory()->create(['role' => $role, 'is_active' => true]);

            $this->flushSession();
            $this->actingAs($user)
                ->get(route('account.settings'))
                ->assertOk()
                ->assertSee('Pengaturan Akun')
                ->assertSee('Ganti Password')
                ->assertSee(route('logout'), false);
        }
    }

    public function test_old_password_url_redirects_to_settings(): void
    {
        $user = User::factory()->create(['role' => 'fo', 'is_active' => true]);

        $this->actingAs($user)
            ->get(route('account.password.edit'))
            ->assertRedirect(route('account.settings'));
    }

    public function test_user_can_change_name_without_current_password(): void
    {
        $user = User::factory()->create(['role' => 'fo', 'is_active' => true, 'name' => 'Nama Lama']);
        Log::spy();

        $this->actingAs($user)
            ->patch(route('account.profile.update'), [
                'name' => '  Nama Baru  ',
                'email' => $user->email,
            ])
            ->assertRedirect(route('account.settings'))
            ->assertSessionHas('success');

        $this->assertSame('Nama Baru', $user->fresh()->name);
        Log::shouldHaveReceived('info')
            ->once()
            ->with('profil_diperbarui', ['user_id' => $user->id, 'fields' => ['name']]);
    }

    public function test_changing_email_requires_correct_current_password(): void
    {
        $user = User::factory()->create([
            'role' => 'fo',
            'is_active' => true,
            'email' => 'lama@example.test',
            'password' => 'PasswordAwal123!',
        ]);

        $this->actingAs($user)
            ->from(route('account.settings'))
            ->patch(route('account.profile.update'), [
                'name' => $user->name,
                'email' => 'baru@example.test',
            ])
            ->assertRedirect(route('account.settings'))
            ->assertSessionHasErrors('current_password', null, 'profile');

        $this->actingAs($user)
            ->from(route('account.settings'))
            ->patch(route('account.profile.update'), [
                'name' => $user->name,
                'email' => 'baru@example.test',
                'current_password' => 'PasswordSalah123!',
            ])
            ->assertSessionHasErrors('current_password', null, 'profile');

        $this->assertSame('lama@example.test', $user->fresh()->email);

        $this->actingAs($user)
            ->patch(route('account.profile.update'), [
                'name' => $user->name,
                'email' => 'baru@example.test',
                'current_password' => 'PasswordAwal123!',
            ])
            ->assertRedirect(route('account.settings'))
            ->assertSessionHas('success');

        $this->assertSame('baru@example.test', $user->fresh()->email);
    }

    public function test_email_is_normalized_to_lowercase(): void
    {
        $user = User::factory()->create([
            'role' => 'fo',
            'is_active' => true,
            'password' => 'PasswordAwal123!',
        ]);

        $this->actingAs($user)
            ->patch(route('account.profile.update'), [
                'name' => $user->name,
                'email' => '  Baru@Example.TEST ',
                'current_password' => 'PasswordAwal123!',
            ])
            ->assertSessionHas('success');

        $this->assertSame('baru@example.test', $user->fresh()->email);
    }

    public function test_email_already_used_by_another_account_is_rejected(): void
    {
        User::factory()->create(['email' => 'dipakai@example.test']);
        $user = User::factory()->create([
            'role' => 'fo',
            'is_active' => true,
            'password' => 'PasswordAwal123!',
        ]);
        $original = $user->email;

        $this->actingAs($user)
            ->from(route('account.settings'))
            ->patch(route('account.profile.update'), [
                'name' => $user->name,
                'email' => 'dipakai@example.test',
                'current_password' => 'PasswordAwal123!',
            ])
            ->assertRedirect(route('account.settings'))
            ->assertSessionHasErrors('email', null, 'profile');

        $this->assertSame($original, $user->fresh()->email);
    }

    public function test_name_is_required(): void
    {
        $user = User::factory()->create(['role' => 'fo', 'is_active' => true]);

        $this->actingAs($user)
            ->from(route('account.settings'))
            ->patch(route('account.profile.update'), [
                'name' => '   ',
                'email' => $user->email,
            ])
            ->assertSessionHasErrors('name', null, 'profile');
    }

    public function test_lurah_and_camat_cannot_change_their_own_profile(): void
    {
        foreach (['lurah', 'camat'] as $role) {
            $this->flushSession();
            
            $user = User::factory()->create([
                'role' => $role,
                'is_active' => true,
                'name' => 'Nama Tetap',
                'password' => 'PasswordAwal123!',
            ]);
            $email = $user->email;

            $this->actingAs($user)
                ->patch(route('account.profile.update'), [
                    'name' => 'Diubah',
                    'email' => 'diubah@example.test',
                    'current_password' => 'PasswordAwal123!',
                ])
                ->assertForbidden();

            $fresh = $user->fresh();
            $this->assertSame('Nama Tetap', $fresh->name);
            $this->assertSame($email, $fresh->email);
        }
    }

    public function test_settings_routes_reject_guests(): void
    {
        $this->get(route('account.settings'))->assertRedirect(route('login'));

        $this->patch(route('account.profile.update'), [
            'name' => 'X',
            'email' => 'x@example.test',
        ])->assertRedirect(route('login'));
    }

    public function test_inactive_users_are_blocked_from_settings(): void
    {
        $user = User::factory()->create(['is_active' => false]);

        $this->actingAs($user)
            ->get(route('account.settings'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
    }

    public function test_logout_from_menu_ends_the_session(): void
    {
        $user = User::factory()->create(['role' => 'fo', 'is_active' => true]);

        $this->actingAs($user)
            ->post(route('logout'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }
}
