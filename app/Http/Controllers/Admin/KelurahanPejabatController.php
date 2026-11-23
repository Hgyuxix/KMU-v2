<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLogDataMaster;
use App\Models\Kelurahan;
use App\Models\PejabatKecamatan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class KelurahanPejabatController extends Controller
{
    public function index()
    {
        $kelurahans = Kelurahan::query()->orderBy('nama')->get();
        $pejabatKecamatan = PejabatKecamatan::query()->firstOrFail();

        return view('admin.kelurahan-pejabat.index', compact('kelurahans', 'pejabatKecamatan'));
    }

    public function update(Request $request, Kelurahan $kelurahan)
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
        ], [
            $prefix . '.nama_lurah.required' => 'Nama lurah wajib diisi.',
            $prefix . '.nama_lurah.max' => 'Nama lurah maksimal 255 karakter.',
            $prefix . '.nip_lurah.regex' => 'NIP lurah harus terdiri dari 18 angka.',
        ]);

        $newValues = $validated['pejabat'][$kelurahan->id];
        DB::transaction(function () use ($request, $kelurahan, $newValues) {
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

    public function updateCamat(Request $request)
    {
        $validated = $request->validate([
            'nama_camat' => ['required', 'string', 'max:255'],
            'nip_camat' => ['required', 'string', 'regex:/\A[0-9]{18}\z/'],
        ], [
            'nama_camat.required' => 'Nama camat wajib diisi.',
            'nip_camat.regex' => 'NIP camat harus terdiri dari 18 angka.',
        ]);

        DB::transaction(function () use ($request, $validated) {
            $pejabat = PejabatKecamatan::query()->lockForUpdate()->firstOrFail();
            $oldValues = ['nama_camat' => $pejabat->nama_camat, 'nip_camat' => $pejabat->nip_camat];
            $changes = [];

            foreach ($validated as $field => $newValue) {
                if ($oldValues[$field] !== $newValue) {
                    $changes[$field] = ['sebelum' => $oldValues[$field], 'sesudah' => $newValue];
                }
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
