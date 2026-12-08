<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AccountSettingsController extends Controller
{
    /**
     * Penandatangan TTE: nama dan email hanya boleh diubah oleh admin.
     */
    public const LOCKED_ROLES = ['lurah', 'camat'];

    public function edit(Request $request): View
    {
        return view('account.settings', [
            'user' => $request->user(),
            'profileLocked' => $this->isLocked($request),
        ]);
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        abort_if($this->isLocked($request), 403, 'Nama dan email akun ini hanya dapat diubah oleh administrator.');

        $user = $request->user();

        $request->merge([
            'name' => trim((string) $request->input('name')),
            'email' => Str::lower(trim((string) $request->input('email'))),
        ]);

        $emailChanged = $request->input('email') !== Str::lower($user->email);

        $validated = $request->validateWithBag('profile', [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($user->id),
            ],
            'current_password' => $emailChanged
                ? ['required', 'string', 'current_password']
                : ['nullable'],
        ], [
            'name.required' => 'Nama wajib diisi.',
            'name.max' => 'Nama maksimal 255 karakter.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.max' => 'Email maksimal 255 karakter.',
            'email.unique' => 'Email sudah digunakan akun lain.',
            'current_password.required' => 'Password saat ini wajib diisi untuk mengganti email.',
            'current_password.current_password' => 'Password saat ini tidak sesuai.',
        ]);

        $changed = [];

        if ($validated['name'] !== $user->name) {
            $changed[] = 'name';
        }

        if ($emailChanged) {
            $changed[] = 'email';
        }

        if ($changed === []) {
            return redirect()
                ->route('account.settings')
                ->with('success', 'Tidak ada perubahan pada profil.');
        }

        $user->forceFill([
            'name' => $validated['name'],
            'email' => $validated['email'],
        ])->save();

        // Audit hanya mencatat field yang berubah, bukan nilainya.
        Log::info('profil_diperbarui', ['user_id' => $user->id, 'fields' => $changed]);

        return redirect()
            ->route('account.settings')
            ->with('success', 'Profil berhasil diperbarui.');
    }

    private function isLocked(Request $request): bool
    {
        return in_array($request->user()->role, self::LOCKED_ROLES, true);
    }
}
