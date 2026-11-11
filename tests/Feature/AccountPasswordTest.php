<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class AccountPasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_users_of_every_role_can_open_password_change_form(): void
    {
        foreach ([
            'admin',
            'kecamatan',
            'kelurahan',
            'fo',
            'kasi_pemerintahan',
            'lurah',
            'kasi_umum',
            'sekcam',
            'camat',
        ] as $role) {
            $user = User::factory()->create([
                'role' => $role,
                'is_active' => true,
            ]);

            $this->flushSession();
            $this->actingAs($user)
                ->get(route('account.password.edit'))
                ->assertOk()
                ->assertSee(route('account.password.edit'))
                ->assertSee('Ganti Password');
        }
    }

    public function test_user_can_change_password_and_audit_event_does_not_contain_passwords(): void
    {
        $oldPassword = 'PasswordAwal123!';
        $newPassword = 'PasswordBaru456!';
        $user = User::factory()->create([
            'role' => 'fo',
            'is_active' => true,
            'password' => $oldPassword,
        ]);
        Log::spy();

        $this->actingAs($user)
            ->patch(route('account.password.update'), [
                'current_password' => $oldPassword,
                'password' => $newPassword,
                'password_confirmation' => $newPassword,
            ])
            ->assertRedirect(route('account.password.edit'))
            ->assertSessionHas('success');

        $this->assertAuthenticatedAs($user);
        $this->assertTrue(Hash::check($newPassword, $user->fresh()->password));
        $this->assertFalse(Hash::check($oldPassword, $user->fresh()->password));
        Log::shouldHaveReceived('info')
            ->once()
            ->with('password_diganti', ['user_id' => $user->id]);
    }

    public function test_password_change_invalidates_sessions_using_the_previous_password_hash(): void
    {
        $oldPassword = 'PasswordAwal123!';
        $newPassword = 'PasswordBaru456!';
        $user = User::factory()->create([
            'is_active' => true,
            'password' => $oldPassword,
        ]);
        $oldPasswordHash = $user->password;

        $this->withSession(['password_hash_web' => $oldPasswordHash])
            ->actingAs($user)
            ->patch(route('account.password.update'), [
                'current_password' => $oldPassword,
                'password' => $newPassword,
                'password_confirmation' => $newPassword,
            ])
            ->assertRedirect(route('account.password.edit'));

        $this->withSession(['password_hash_web' => $oldPasswordHash])
            ->actingAs($user->fresh())
            ->get(route('account.password.edit'))
            ->assertRedirect(route('login'));
    }

    public function test_wrong_current_password_is_rejected(): void
    {
        $user = User::factory()->create([
            'is_active' => true,
            'password' => 'PasswordAwal123!',
        ]);

        $this->actingAs($user)
            ->from(route('account.password.edit'))
            ->patch(route('account.password.update'), [
                'current_password' => 'PasswordSalah123!',
                'password' => 'PasswordBaru456!',
                'password_confirmation' => 'PasswordBaru456!',
            ])
            ->assertRedirect(route('account.password.edit'))
            ->assertSessionHasErrors('current_password');

        $this->assertTrue(Hash::check('PasswordAwal123!', $user->fresh()->password));
    }

    public function test_password_shorter_than_twelve_characters_is_rejected(): void
    {
        $user = User::factory()->create([
            'is_active' => true,
            'password' => 'PasswordAwal123!',
        ]);

        $this->actingAs($user)
            ->from(route('account.password.edit'))
            ->patch(route('account.password.update'), [
                'current_password' => 'PasswordAwal123!',
                'password' => 'Short123!',
                'password_confirmation' => 'Short123!',
            ])
            ->assertRedirect(route('account.password.edit'))
            ->assertSessionHasErrors('password');
    }

    public function test_new_password_must_differ_from_current_password(): void
    {
        $password = 'PasswordAwal123!';
        $user = User::factory()->create([
            'is_active' => true,
            'password' => $password,
        ]);

        $this->actingAs($user)
            ->from(route('account.password.edit'))
            ->patch(route('account.password.update'), [
                'current_password' => $password,
                'password' => $password,
                'password_confirmation' => $password,
            ])
            ->assertRedirect(route('account.password.edit'))
            ->assertSessionHasErrors('password');
    }

    public function test_password_change_routes_reject_guests(): void
    {
        $this->get(route('account.password.edit'))
            ->assertRedirect(route('login'));

        $this->patch(route('account.password.update'), [
            'current_password' => 'PasswordAwal123!',
            'password' => 'PasswordBaru456!',
            'password_confirmation' => 'PasswordBaru456!',
        ])->assertRedirect(route('login'));
    }

    public function test_password_change_is_throttled_after_five_attempts_per_minute(): void
    {
        $user = User::factory()->create([
            'is_active' => true,
            'password' => 'PasswordAwal123!',
        ]);
        $this->from(route('account.password.edit'));

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->actingAs($user)
                ->patch(route('account.password.update'), [
                    'current_password' => 'PasswordSalah123!',
                    'password' => 'PasswordBaru456!',
                    'password_confirmation' => 'PasswordBaru456!',
                ])
                ->assertRedirect(route('account.password.edit'));
        }

        $this->actingAs($user)
            ->patch(route('account.password.update'), [
                'current_password' => 'PasswordSalah123!',
                'password' => 'PasswordBaru456!',
                'password_confirmation' => 'PasswordBaru456!',
            ])
            ->assertTooManyRequests();
    }

    public function test_inactive_users_remain_blocked_from_password_change(): void
    {
        $user = User::factory()->create([
            'is_active' => false,
            'password' => 'PasswordAwal123!',
        ]);

        $this->actingAs($user)
            ->get(route('account.password.edit'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
    }
}
