<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class BuatAdmin extends Command
{
    protected $signature = 'kmu:buat-admin';

    protected $description = 'Buat akun administrator pertama.';

    public function handle(): int
    {
        $name = trim((string) $this->ask('Nama admin'));
        $email = trim((string) $this->ask('Email admin'));

        $validator = Validator::make(
            ['name' => $name, 'email' => $email],
            [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255'],
            ]
        );

        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::FAILURE;
        }

        if (User::query()->where('email', $email)->exists()) {
            $this->error('Email sudah terdaftar.');

            return self::FAILURE;
        }

        $password = $this->secret('Password admin (minimal 12 karakter)');

        if (Str::length($password) < 12) {
            $this->error('Password harus minimal 12 karakter.');

            return self::FAILURE;
        }

        $confirmation = $this->secret('Konfirmasi password admin');

        if (! hash_equals($password, $confirmation)) {
            $this->error('Konfirmasi password tidak cocok.');

            return self::FAILURE;
        }

        User::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);

        $this->info('Akun admin berhasil dibuat.');

        return self::SUCCESS;
    }
}
