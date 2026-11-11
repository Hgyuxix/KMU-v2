<?php

namespace Database\Seeders;

use App\Models\Kelurahan;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

class UserSeeder extends Seeder
{
    private const EMAIL_DOMAIN = '@kecmagelangutara.test';

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('UserSeeder cannot run in production.');
        }

        $configuredPassword = env('SEED_USER_PASSWORD');
        $configuredPassword = is_string($configuredPassword)
            && trim($configuredPassword) !== ''
                ? $configuredPassword
                : null;
        $generatedCredentials = [];

        $kelurahans = Kelurahan::all();

        foreach ($kelurahans as $kelurahan) {
            $slug = Str::slug($kelurahan->nama);
            $this->upsertUser(
                'kelurahan.' . $slug . self::EMAIL_DOMAIN,
                'FO ' . $kelurahan->nama,
                'fo',
                $kelurahan->id,
                $configuredPassword,
                $generatedCredentials
            );
            $this->upsertUser(
                'kasi-pemerintahan.' . $slug . self::EMAIL_DOMAIN,
                'Kasi Pemerintahan ' . $kelurahan->nama,
                'kasi_pemerintahan',
                $kelurahan->id,
                $configuredPassword,
                $generatedCredentials
            );
            $this->upsertUser(
                'lurah.' . $slug . self::EMAIL_DOMAIN,
                'Lurah ' . $kelurahan->nama,
                'lurah',
                $kelurahan->id,
                $configuredPassword,
                $generatedCredentials
            );
        }

        $this->upsertUser(
            'kecamatan' . self::EMAIL_DOMAIN,
            'Camat Magelang Utara',
            'camat',
            null,
            $configuredPassword,
            $generatedCredentials
        );
        $this->upsertUser(
            'kasi-umum' . self::EMAIL_DOMAIN,
            'Kasi Umum Kecamatan Magelang Utara',
            'kasi_umum',
            null,
            $configuredPassword,
            $generatedCredentials
        );
        $this->upsertUser(
            'sekcam' . self::EMAIL_DOMAIN,
            'Sekretaris Kecamatan Magelang Utara',
            'sekcam',
            null,
            $configuredPassword,
            $generatedCredentials
        );

        $this->upsertUser(
            'admin' . self::EMAIL_DOMAIN,
            'Administrator KMU',
            'admin',
            null,
            $configuredPassword,
            $generatedCredentials
        );

        if ($generatedCredentials !== []) {
            $output = "Generated seed user credentials (store securely; shown once):\n"
                . implode("\n", $generatedCredentials);

            if (isset($this->command)) {
                $this->command->getOutput()->writeln($output);
            } else {
                fwrite(STDOUT, $output . PHP_EOL);
            }
        }
    }

    private function upsertUser(
        string $email,
        string $name,
        string $role,
        ?int $kelurahanId,
        ?string $configuredPassword,
        array &$generatedCredentials
    ): void {
        $password = $configuredPassword ?? Str::random(48);
        $user = User::firstOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'password' => Hash::make($password),
                'role' => $role,
                'kelurahan_id' => $kelurahanId,
                'is_active' => true,
            ]
        );

        if ($configuredPassword === null && $user->wasRecentlyCreated) {
            $generatedCredentials[] = $email . ' ' . $password;
        }
    }
}
