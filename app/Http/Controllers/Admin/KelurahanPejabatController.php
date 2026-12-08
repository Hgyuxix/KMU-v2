<?php

namespace App\Http\Controllers\Admin;

use App\Models\Kelurahan;
use Illuminate\Http\Request;
use App\Models\PejabatKecamatan;
use App\Models\AuditLogDataMaster;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;
use App\Services\NikEncryptionService;

class KelurahanPejabatController extends Controller
{
    public function index()
    {
        $kelurahans = Kelurahan::query()->orderBy('nama')->get();
        $pejabatKecamatan = PejabatKecamatan::query()->firstOrFail();

        return view('admin.kelurahan-pejabat.index', compact('kelurahans', 'pejabatKecamatan'));
    }

    public function update(Request $request, Kelurahan $kelurahan, NikEncryptionService $nikEncryptionService)
    {
        $prefix = 'pejabat.' . $kelurahan->id;
        $input = $request->input('pejabat');
        $input = is_array($input) && is_array($input[$kelurahan->id] ?? null)
            ? $input
            : [];
        $pejabat = $input[$kelurahan->id] ?? [];
        $pejabat['nama_lurah'] = is_string($pejabat['nama_lurah'] ?? null)
            ? trim($pejabat['nama_lurah'])
            : $pejabat['nama_lurah'] ?? null;
        $input[$kelurahan->id] = $pejabat;
        $request->merge(['pejabat' => $input]);

        $validated = $request->validate([
            $prefix . '.nama_lurah' => ['required', 'string', 'max:255'],
            $prefix . '.nip_lurah' => ['required', 'string', 'regex:/\A[0-9]{18}\z/'],
            $prefix . '.nik_lurah' => ['nullable', 'string', 'regex:/\A[0-9]{16}\z/'],
        ], [
            $prefix . '.nama_lurah.required' => 'Nama lurah wajib diisi.',
            $prefix . '.nama_lurah.max' => 'Nama lurah maksimal 255 karakter.',
            $prefix . '.nip_lurah.regex' => 'NIP lurah harus terdiri dari 18 angka.',
            $prefix . '.nik_lurah.regex' => 'NIK lurah harus terdiri dari 16 angka.',
        ]);

        $newValues = $validated['pejabat'][$kelurahan->id];

        $nikLurahPlain = $newValues['nik_lurah'] ?? null;
        unset($newValues['nik_lurah']);

        DB::transaction(function () use ($request, $kelurahan, $newValues, $nikLurahPlain, $nikEncryptionService) {
            $lockedKelurahan = Kelurahan::query()->lockForUpdate()->findOrFail($kelurahan->id);
            $oldValues = [
                'nama_lurah' => $lockedKelurahan->nama_lurah,
                'nip_lurah' => $lockedKelurahan->nip_lurah,
            ];
            $changes = [];

            foreach ($newValues as $field => $newValue) {
                if ($oldValues[$field] !== $newValue) {
                    $changes[$field] = ['sebelum' => $oldValues[$field], 'sesudah' => $newValue];
                }
            }

            if ($nikLurahPlain !== null && $nikLurahPlain !== '') {
                $newValues['nik_lurah'] = $nikEncryptionService->encrypt($nikLurahPlain);
                $changes['nik_lurah'] = ['sebelum' => '(diperbarui)', 'sesudah' => '(diperbarui)'];
            }

            $lockedKelurahan->update($newValues);

            if ($changes !== []) {
                AuditLogDataMaster::create([
                    'kelurahan_id' => $lockedKelurahan->id,
                    'user_id' => $request->user()->id,
                    'perubahan' => $changes,
                ]);
            }
        });

        return redirect()
            ->route('admin.kelurahan.pejabat.index')
            ->with('success', 'Data pejabat Kelurahan berhasil diperbarui.');
    }

    public function updateCamat(Request $request, NikEncryptionService $nikEncryptionService)
    {
        $validated = $request->validate([
            'nama_camat' => ['required', 'string', 'max:255'],
            'nip_camat' => ['required', 'string', 'regex:/\A[0-9]{18}\z/'],
            'nik_camat' => ['nullable', 'string', 'regex:/\A[0-9]{16}\z/'],
        ], [
            'nama_camat.required' => 'Nama camat wajib diisi.',
            'nip_camat.regex' => 'NIP camat harus terdiri dari 18 angka.',
            'nik_camat.regex' => 'NIK camat harus terdiri dari 16 angka.',
        ]);

        $nikCamatPlain = $validated['nik_camat'] ?? null;
        unset($validated['nik_camat']);

        DB::transaction(function () use ($request, $validated, $nikCamatPlain, $nikEncryptionService) {
            $pejabat = PejabatKecamatan::query()->lockForUpdate()->firstOrFail();
            $oldValues = ['nama_camat' => $pejabat->nama_camat, 'nip_camat' => $pejabat->nip_camat];
            $changes = [];

            foreach ($validated as $field => $newValue) {
                if ($oldValues[$field] !== $newValue) {
                    $changes[$field] = ['sebelum' => $oldValues[$field], 'sesudah' => $newValue];
                }
            }

            if ($nikCamatPlain !== null && $nikCamatPlain !== '') {
                $validated['nik_camat'] = $nikEncryptionService->encrypt($nikCamatPlain);
                $changes['nik_camat'] = ['sebelum' => '(diperbarui)', 'sesudah' => '(diperbarui)'];
            }

            $pejabat->update($validated);

            if ($changes !== []) {
                AuditLogDataMaster::create([
                    'kelurahan_id' => null,
                    'user_id' => $request->user()->id,
                    'perubahan' => $changes,
                ]);
            }
        });

        return redirect()
            ->route('admin.kelurahan.pejabat.index')
            ->with('success', 'Data pejabat Camat berhasil diperbarui.');
    }
}
