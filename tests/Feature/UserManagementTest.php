<?php

namespace Tests\Feature;

use App\Models\Kelurahan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_user_forms_include_role_kelurahan_and_nip_fields(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('admin.users.create'))
            ->assertOk()
            ->assertSee('name="role"', false)
            ->assertSee('name="kelurahan_id"', false)
            ->assertSee('name="nip"', false);
    }

    public function test_store_requires_kelurahan_only_for_ward_roles_and_allows_optional_camat_scope(): void
    {
        $admin = $this->admin();
        $kelurahan = Kelurahan::create(['nama' => 'Kelurahan Akun']);

        foreach (['fo', 'kasi_pemerintahan', 'lurah'] as $role) {
            $payload = $this->accountPayload($role);
            if ($role === 'lurah') {
                $payload['nip'] = str_repeat('1', 18);
            }

            $this->actingAs($admin)
                ->from(route('admin.users.create'))
                ->post(route('admin.users.store'), $payload)
                ->assertRedirect(route('admin.users.create'))
                ->assertSessionHasErrors('kelurahan_id');
        }

        $invalidScope = $this->accountPayload('fo');
        $invalidScope['kelurahan_id'] = 999999;
        $this->actingAs($admin)
            ->from(route('admin.users.create'))
            ->post(route('admin.users.store'), $invalidScope)
            ->assertRedirect(route('admin.users.create'))
            ->assertSessionHasErrors('kelurahan_id');

        foreach (['fo', 'kasi_pemerintahan', 'lurah'] as $role) {
            $payload = $this->accountPayload($role);
            $payload['kelurahan_id'] = $kelurahan->id;
            if ($role === 'lurah') {
                $payload['nip'] = str_repeat('2', 18);
            }

            $this->actingAs($admin)
                ->post(route('admin.users.store'), $payload)
                ->assertRedirect(route('admin.users.index'));

            $this->assertDatabaseHas('users', [
                'email' => $payload['email'],
                'role' => $role,
                'kelurahan_id' => $kelurahan->id,
            ]);
        }

        foreach (['kasi_umum', 'sekcam', 'camat'] as $role) {
            $payload = $this->accountPayload($role);
            if ($role === 'camat') {
                $payload['nip'] = str_repeat('3', 18);
            }

            $this->actingAs($admin)
                ->post(route('admin.users.store'), $payload)
                ->assertRedirect(route('admin.users.index'));

            $this->assertDatabaseHas('users', [
                'email' => $payload['email'],
                'role' => $role,
                'kelurahan_id' => null,
            ]);
        }

        $camat = $this->accountPayload('camat');
        $camat['email'] = 'scoped-camat@example.test';
        $camat['kelurahan_id'] = $kelurahan->id;
        $camat['nip'] = str_repeat('4', 18);

        $invalidCamatScope = $camat;
        $invalidCamatScope['kelurahan_id'] = 999999;
        $this->actingAs($admin)
            ->from(route('admin.users.create'))
            ->post(route('admin.users.store'), $invalidCamatScope)
            ->assertRedirect(route('admin.users.create'))
            ->assertSessionHasErrors('kelurahan_id');

        $this->actingAs($admin)
            ->post(route('admin.users.store'), $camat)
            ->assertRedirect(route('admin.users.index'));

        $this->assertDatabaseHas('users', [
            'email' => $camat['email'],
            'role' => 'camat',
            'kelurahan_id' => $kelurahan->id,
        ]);
    }

    public function test_nip_is_required_for_lurah_and_camat_and_optional_for_other_roles(): void
    {
        $admin = $this->admin();
        $kelurahan = Kelurahan::create(['nama' => 'Kelurahan NIP']);

        foreach (['lurah', 'camat'] as $role) {
            $payload = $this->accountPayload($role);
            if ($role === 'lurah') {
                $payload['kelurahan_id'] = $kelurahan->id;
            }

            $this->actingAs($admin)
                ->from(route('admin.users.create'))
                ->post(route('admin.users.store'), $payload)
                ->assertRedirect(route('admin.users.create'))
                ->assertSessionHasErrors('nip');

            foreach ([str_repeat('5', 17), str_repeat('5', 17) . 'x', str_repeat('5', 19)] as $invalidNip) {
                $invalidPayload = $payload;
                $invalidPayload['nip'] = $invalidNip;

                $this->actingAs($admin)
                    ->from(route('admin.users.create'))
                    ->post(route('admin.users.store'), $invalidPayload)
                    ->assertRedirect(route('admin.users.create'))
                    ->assertSessionHasErrors('nip');
            }

            $validPayload = $payload;
            $validPayload['nip'] = str_repeat('6', 18);

            $this->actingAs($admin)
                ->post(route('admin.users.store'), $validPayload)
                ->assertRedirect(route('admin.users.index'));
        }

        $fo = $this->accountPayload('fo');
        $fo['kelurahan_id'] = $kelurahan->id;
        $fo['nip'] = null;

        $this->actingAs($admin)
            ->post(route('admin.users.store'), $fo)
            ->assertRedirect(route('admin.users.index'));

        $fo['email'] = 'invalid-optional-nip@example.test';
        $fo['nip'] = 'not-a-nip';
        $this->actingAs($admin)
            ->from(route('admin.users.create'))
            ->post(route('admin.users.store'), $fo)
            ->assertRedirect(route('admin.users.create'))
            ->assertSessionHasErrors('nip');
    }

    public function test_admin_can_update_role_scope_and_nip(): void
    {
        $admin = $this->admin();
        $kelurahan = Kelurahan::create(['nama' => 'Kelurahan Ubah Akun']);
        $user = User::factory()->create([
            'role' => 'fo',
            'kelurahan_id' => $kelurahan->id,
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.users.edit', $user))
            ->assertOk()
            ->assertSee('name="nip"', false);

        $this->actingAs($admin)
            ->from(route('admin.users.edit', $user))
            ->patch(route('admin.users.update', $user), [
                'name' => $user->name,
                'email' => $user->email,
                'role' => 'lurah',
                'nip' => str_repeat('7', 18),
            ])
            ->assertRedirect(route('admin.users.edit', $user))
            ->assertSessionHasErrors('kelurahan_id');

        $this->actingAs($admin)
            ->from(route('admin.users.edit', $user))
            ->patch(route('admin.users.update', $user), [
                'name' => $user->name,
                'email' => $user->email,
                'role' => 'camat',
                'kelurahan_id' => $kelurahan->id,
            ])
            ->assertRedirect(route('admin.users.edit', $user))
            ->assertSessionHasErrors('nip');

        $this->actingAs($admin)
            ->patch(route('admin.users.update', $user), [
                'name' => $user->name,
                'email' => $user->email,
                'role' => 'camat',
                'kelurahan_id' => $kelurahan->id,
                'nip' => str_repeat('7', 18),
                'password' => '',
                'password_confirmation' => '',
            ])
            ->assertRedirect(route('admin.users.index'));

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'role' => 'camat',
            'kelurahan_id' => $kelurahan->id,
            'nip' => str_repeat('7', 18),
        ]);
    }

    public function test_non_admin_cannot_manage_user_accounts(): void
    {
        $kelurahan = Kelurahan::create(['nama' => 'Kelurahan Non Admin']);
        $user = User::factory()->create([
            'role' => 'fo',
            'kelurahan_id' => $kelurahan->id,
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->get(route('admin.users.create'))
            ->assertRedirect(route('kelurahan.index'))
            ->assertSessionHas('info', 'Anda tidak memiliki akses ke halaman tersebut.');

        $this->actingAs($user)
            ->post(route('admin.users.store'), $this->accountPayload('fo') + [
                'kelurahan_id' => $kelurahan->id,
            ])
            ->assertRedirect(route('kelurahan.index'));

        $this->actingAs($user)
            ->get(route('admin.users.edit', $user))
            ->assertRedirect(route('kelurahan.index'));

        $this->actingAs($user)
            ->patch(route('admin.users.update', $user), [])
            ->assertRedirect(route('kelurahan.index'));
    }

    private function admin(): User
    {
        return User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
        ]);
    }

    private function accountPayload(string $role): array
    {
        $suffix = uniqid('', false);

        return [
            'name' => 'Pengguna ' . $suffix,
            'email' => $suffix . '@example.test',
            'password' => 'password-uji',
            'password_confirmation' => 'password-uji',
            'role' => $role,
        ];
    }
}
