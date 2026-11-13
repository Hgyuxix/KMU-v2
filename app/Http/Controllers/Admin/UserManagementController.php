<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Kelurahan;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UserManagementController extends Controller
{
    private const WARD_ROLES = ['fo', 'kasi_pemerintahan', 'lurah'];

    private const NIP_REQUIRED_ROLES = ['lurah', 'camat'];

    private const ASSIGNABLE_ROLES = [
        'fo', 'kasi_pemerintahan', 'lurah', 'kasi_umum', 'sekcam', 'camat',
    ];

    public function index()
    {
        $users = User::with('kelurahan')
            ->orderBy('role')
            ->orderBy('name')
            ->paginate(5);

        return view('admin.users.index', compact('users'));
    }

    public function create()
    {
        $kelurahans = Kelurahan::orderBy('nama')->get();

        return view('admin.users.create', compact('kelurahans'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
            ],

            'email' => [
                'required',
                'email',
                'max:255',
                'unique:users,email',
            ],

            'password' => [
                'required',
                'string',
                'min:8',
                'confirmed',
            ],

            'role' => [
                'required',
                Rule::in(self::ASSIGNABLE_ROLES),
            ],

            'kelurahan_id' => [
                'nullable',
                Rule::requiredIf(fn () => in_array($request->input('role'), self::WARD_ROLES, true)),
                'exists:kelurahans,id',
            ],

            'nip' => [
                Rule::requiredIf(fn () => in_array($request->input('role'), self::NIP_REQUIRED_ROLES, true)),
                'nullable',
                'regex:/\A[0-9]{18}\z/',
            ],
        ]);

        $data['is_active'] = true;

        User::create($data);

        return redirect()
            ->route('admin.users.index')
            ->with('success', 'Akun berhasil dibuat.');
    }

    public function edit(User $user)
    {
        abort_if(
            $user->isAdmin(),
            403,
            'Akun admin tidak dapat diubah melalui halaman manajemen pengguna.'
        );

        $kelurahans = Kelurahan::orderBy('nama')->get();

        return view(
            'admin.users.edit',
            compact('user', 'kelurahans')
        );
    }

    public function update(Request $request, User $user)
    {
        abort_if(
            $user->isAdmin(),
            403,
            'Akun admin tidak dapat diubah melalui halaman manajemen pengguna.'
        );

        $data = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
            ],

            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($user->id),
            ],

            'role' => [
                'required',
                Rule::in(self::ASSIGNABLE_ROLES),
            ],

            'kelurahan_id' => [
                'nullable',
                Rule::requiredIf(fn () => in_array($request->input('role'), self::WARD_ROLES, true)),
                'exists:kelurahans,id',
            ],

            'nip' => [
                Rule::requiredIf(fn () => in_array($request->input('role'), self::NIP_REQUIRED_ROLES, true)),
                'nullable',
                'regex:/\A[0-9]{18}\z/',
            ],

            'password' => [
                'nullable',
                'string',
                'min:8',
                'confirmed',
            ],
        ]);

        if (empty($data['password'])) {
            unset($data['password']);
        }

        $user->update($data);

        return redirect()
            ->route('admin.users.index')
            ->with('success', 'Akun berhasil diperbarui.');
    }

    public function toggleStatus(User $user)
    {
        abort_if($user->isAdmin(), 403);

        $user->update([
            'is_active' => !$user->is_active,
        ]);

        return back()->with(
            'success',
            $user->is_active
                ? 'Akun diaktifkan.'
                : 'Akun dinonaktifkan.'
        );
    }
}
