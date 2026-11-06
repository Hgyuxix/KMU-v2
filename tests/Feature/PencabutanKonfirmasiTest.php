<?php

namespace Tests\Feature;

use App\Models\Kelurahan;
use App\Models\Layanan;
use App\Models\Permohonan;
use App\Models\PenerbitanSurat;
use App\Models\PencabutanSurat;
use App\Models\User;
use App\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PencabutanKonfirmasiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $session = $this->app->make('session');
        $session->start();
        $session->put('_token', 'test-token');

        $this->withCookie('XSRF-TOKEN', 'test-token');
        $this->withHeaders(['X-XSRF-TOKEN' => 'test-token']);
    }

    private function kelurahan($nama = 'Kelurahan Test'): Kelurahan
    {
        return Kelurahan::create(['nama' => $nama]);
    }

    private function layanan(Kelurahan $kelurahan, string $nama = 'Layanan Pencabutan'): Layanan
    {
        return Layanan::create([
            'nama' => $nama,
            'aktif' => true,
            'alur_tte' => 'lurah_saja',
        ]);
    }

    private function pejabatUser(): User
    {
        return User::create([
            'name' => 'Pejabat Test',
            'email' => 'pejabat@example.com',
            'password' => bcrypt('password'),
            'role' => 'kasi_pemerintahan',
            'is_active' => true,
        ]);
    }

    private function nonPejabatUser(): User
    {
        return User::create([
            'name' => 'Non Pejabat',
            'email' => 'nonpejabat@example.com',
            'password' => bcrypt('password'),
            'role' => 'fo',
            'kelurahan_id' => 1,
            'is_active' => true,
        ]);
    }

    private function permohonan(Layanan $layanan, Kelurahan $kelurahan, string $nomorSurat = null): Permohonan
    {
        \App\Models\TemplateSurat::create([
            'layanan_id' => $layanan->id,
            'judul' => 'Surat Test',
            'isi_template' => 'Surat untuk {{ nama_lengkap }}',
            'aktif' => true,
        ]);

        return Permohonan::create([
            'layanan_id' => $layanan->id,
            'kelurahan_id' => $kelurahan->id,
            'nama_lengkap' => 'Warga Test',
            'tanggal_lahir' => '1990-01-01',
            'nik' => 'NIK-TEST-123',
            'rt' => '01',
            'rw' => '02',
            'data_surat' => ['alamat' => 'Alamat Test'],
            'status' => 'selesai',
            'current_stage' => 'selesai',
            'nomor_surat' => $nomorSurat,
        ]);
    }

    private function penerbitanAktif(Permohonan $permohonan, string $nomorSurat = '470/0001/KMU/2026'): PenerbitanSurat
    {
        return PenerbitanSurat::create([
            'permohonan_id' => $permohonan->id,
            'nomor_surat' => $nomorSurat,
            'verification_token' => 'veriftokkonfirmasi000001',
            'status' => 'aktif',
            'tanggal_terbit' => now()->toDateString(),
            'is_tte' => false,
            'diterbitkan_oleh' => null,
        ]);
    }

    private function createPencabutanMenunggu(PenerbitanSurat $penerbitan, User $user): PencabutanSurat
    {
        return PencabutanSurat::create([
            'penerbitan_surat_id' => $penerbitan->id,
            'diajukan_oleh' => $user->id,
            'alasan' => 'Alasan pengajuan pencabutan.',
            'diajukan_at' => now(),
            'status' => 'menunggu_konfirmasi',
            'status_sebelumnya' => 'aktif',
        ]);
    }

    public function test_pejabat_berwenang_konfirmasi_salah_penerbitan_dicabut(): void
    {
        $kelurahan = $this->kelurahan('Kelurahan Konfirmasi');
        $layanan = $this->layanan($kelurahan);
        $permohonan = $this->permohonan($layanan, $kelurahan, '470/0001/KMU/2026');
        $penerbitan = $this->penerbitanAktif($permohonan, '470/0001/KMU/2026');
        $penerbitan->update(['status' => 'suspend']);
        $user = $this->foUser($kelurahan);
        $pencabutan = $this->createPencabutanMenunggu($penerbitan, $user);
        $pejabat = $this->pejabatUser();

        $response = $this->actingAs($pejabat)
            ->post(route('pencabutan.konfirmasi', $pencabutan), [
                '_token' => 'test-token',
                'hasil' => 'salah',
                'catatan' => 'Ditolak karena alasan tidak valid.',
            ]);

        $response->assertRedirect(route('workflow.index'));
        $response->assertSessionHas('success');

        $this->assertSame('dicabut', $penerbitan->fresh()->status);
        $this->assertSame('salah', $pencabutan->fresh()->status);
        $this->assertSame($pejabat->id, $pencabutan->fresh()->dikonfirmasi_oleh);
        $this->assertNotNull($pencabutan->fresh()->dikonfirmasi_at);
        $this->assertSame('Ditolak karena alasan tidak valid.', $pencabutan->fresh()->catatan_konfirmasi);

        $this->assertDatabaseHas('audit_logs', [
            'permohonan_id' => $permohonan->id,
            'user_id' => $pejabat->id,
            'aksi' => 'pencabutan_dikonfirmasi_salah',
            'status_sebelum' => 'suspend',
            'status_sesudah' => 'dicabut',
        ]);
    }

    public function test_pejabat_berwenang_konfirmasi_tidak_salah_penerbitan_kembali_aktif(): void
    {
        $kelurahan = $this->kelurahan('Kelurahan Konfirmasi 2');
        $layanan = $this->layanan($kelurahan, 'Layanan Konfirmasi 2');
        $permohonan = $this->permohonan($layanan, $kelurahan, '470/0003/KMU/2026');
        $penerbitan = $this->penerbitanAktif($permohonan, '470/0003/KMU/2026');
        $penerbitan->update(['status' => 'suspend']);
        $user = $this->foUser($kelurahan);
        $pencabutan = $this->createPencabutanMenunggu($penerbitan, $user);
        $pejabat = $this->pejabatUser();

        $response = $this->actingAs($pejabat)
            ->post(route('pencabutan.konfirmasi', $pencabutan), [
                '_token' => 'test-token',
                'hasil' => 'tidak_salah',
                'catatan' => 'Pencabutan tidak valid, kembali ke aktif.',
            ]);

        $response->assertRedirect(route('workflow.index'));
        $response->assertSessionHas('success');

        $this->assertSame('aktif', $penerbitan->fresh()->status);
        $this->assertSame('tidak_salah', $pencabutan->fresh()->status);
        $this->assertSame($pejabat->id, $pencabutan->fresh()->dikonfirmasi_oleh);
        $this->assertNotNull($pencabutan->fresh()->dikonfirmasi_at);
        $this->assertSame('Pencabutan tidak valid, kembali ke aktif.', $pencabutan->fresh()->catatan_konfirmasi);

        $this->assertDatabaseHas('audit_logs', [
            'permohonan_id' => $permohonan->id,
            'user_id' => $pejabat->id,
            'aksi' => 'pencabutan_dikonfirmasi_tidak_salah',
            'status_sebelum' => 'suspend',
            'status_sesudah' => 'aktif',
        ]);
    }

    public function test_pengguna_bukan_pejabat_ditolak_konfirmasi(): void
    {
        $kelurahan = $this->kelurahan();
        $layanan = $this->layanan($kelurahan);
        $permohonan = $this->permohonan($layanan, $kelurahan, '470/0004/KMU/2026');
        $penerbitan = $this->penerbitanAktif($permohonan, '470/0004/KMU/2026');
        $penerbitan->update(['status' => 'suspend']);
        $user = $this->foUser($kelurahan);
        $pencabutan = $this->createPencabutanMenunggu($penerbitan, $user);
        $nonPejabat = $this->nonPejabatUser();

        $response = $this->actingAs($nonPejabat)
            ->post(route('pencabutan.konfirmasi', $pencabutan), [
                '_token' => 'test-token',
                'hasil' => 'salah',
                'catatan' => 'Coba konfirmasi sebagai non-pejabat.',
            ]);

        $this->assertTrue(
            in_array($response->getStatusCode(), [403, 302]),
            'Expected 403 or 302, got ' . $response->getStatusCode()
        );

        $this->assertSame('menunggu_konfirmasi', $pencabutan->fresh()->status);
        $this->assertSame('suspend', $penerbitan->fresh()->status);
    }

    public function test_konfirmasi_dobel_ditolak(): void
    {
        $kelurahan = $this->kelurahan();
        $layanan = $this->layanan($kelurahan);
        $permohonan = $this->permohonan($layanan, $kelurahan, '470/0005/KMU/2026');
        $penerbitan = $this->penerbitanAktif($permohonan, '470/0005/KMU/2026');
        $penerbitan->update(['status' => 'suspend']);
        $user = $this->foUser($kelurahan);
        $pencabutan = $this->createPencabutanMenunggu($penerbitan, $user);
        $pejabat = $this->pejabatUser();

        $this->actingAs($pejabat)
            ->post(route('pencabutan.konfirmasi', $pencabutan), [
                '_token' => 'test-token',
                'hasil' => 'salah',
                'catatan' => 'Konfirmasi pertama.',
            ]);

        $this->assertSame('salah', $pencabutan->fresh()->status);
        $this->assertSame('dicabut', $penerbitan->fresh()->status);

        $response = $this->actingAs($pejabat)
            ->post(route('pencabutan.konfirmasi', $pencabutan), [
                '_token' => 'test-token',
                'hasil' => 'tidak_salah',
                'catatan' => 'Konfirmasi kedua.',
            ]);

        $response->assertSessionHasErrors();
        $this->assertSame('salah', $pencabutan->fresh()->status);
        $this->assertSame('dicabut', $penerbitan->fresh()->status);
    }

    public function test_halaman_publik_setelah_dicabut_menampilkan_sudah_dicabut(): void
    {
        $kelurahan = $this->kelurahan('Kelurahan Publik');
        $layanan = $this->layanan($kelurahan, 'Layanan Publik');
        $permohonan = $this->permohonan($layanan, $kelurahan, '470/0006/KMU/2026');
        $penerbitan = $this->penerbitanAktif($permohonan, '470/0006/KMU/2026');
        $penerbitan->update(['status' => 'suspend']);
        $user = $this->foUser($kelurahan);
        $pencabutan = $this->createPencabutanMenunggu($penerbitan, $user);
        $pejabat = $this->pejabatUser();

        $this->actingAs($pejabat)
            ->post(route('pencabutan.konfirmasi', $pencabutan), [
                '_token' => 'test-token',
                'hasil' => 'salah',
                'catatan' => 'Konfirmasi untuk tes halaman publik.',
            ]);

        $this->assertSame('dicabut', $penerbitan->fresh()->status);

        $response = $this->get(route('verifikasi.show', $penerbitan->verification_token));
        $response->assertStatus(200);
        $response->assertSee('Surat telah dicabut');
    }

    public function test_audit_log_konfirmasi_tertangkap_lengkap(): void
    {
        $kelurahan = $this->kelurahan('Kelurahan Audit');
        $layanan = $this->layanan($kelurahan, 'Layanan Audit');
        $permohonan = $this->permohonan($layanan, $kelurahan, '470/0007/KMU/2026');
        $penerbitan = $this->penerbitanAktif($permohonan, '470/0007/KMU/2026');
        $penerbitan->update(['status' => 'suspend']);
        $user = $this->foUser($kelurahan);
        $pencabutan = $this->createPencabutanMenunggu($penerbitan, $user);
        $pejabat = $this->pejabatUser();

        $this->actingAs($pejabat)
            ->post(route('pencabutan.konfirmasi', $pencabutan), [
                '_token' => 'test-token',
                'hasil' => 'salah',
                'catatan' => 'Alasan audit log konfirmasi.',
            ]);

        $audit = AuditLog::where('permohonan_id', $permohonan->id)
            ->where('aksi', 'pencabutan_dikonfirmasi_salah')
            ->first();

        $this->assertNotNull($audit);
        $this->assertSame($pejabat->id, $audit->user_id);
        $this->assertSame('suspend', $audit->status_sebelum);
        $this->assertSame('dicabut', $audit->status_sesudah);
        $this->assertStringContainsString('Alasan audit log konfirmasi.', $audit->catatan);
        $this->assertNotNull($audit->created_at);
    }

    public function test_hasil_konfirmasi_tidak_valid_ditolak(): void
    {
        $kelurahan = $this->kelurahan();
        $layanan = $this->layanan($kelurahan);
        $permohonan = $this->permohonan($layanan, $kelurahan, '470/0008/KMU/2026');
        $penerbitan = $this->penerbitanAktif($permohonan, '470/0008/KMU/2026');
        $penerbitan->update(['status' => 'suspend']);
        $user = $this->foUser($kelurahan);
        $pencabutan = $this->createPencabutanMenunggu($penerbitan, $user);
        $pejabat = $this->pejabatUser();

        $response = $this->actingAs($pejabat)
            ->post(route('pencabutan.konfirmasi', $pencabutan), [
                '_token' => 'test-token',
                'hasil' => 'tidak_valid',
                'catatan' => 'Hasil tidak valid.',
            ]);

        $response->assertSessionHasErrors('hasil');
        $this->assertSame('menunggu_konfirmasi', $pencabutan->fresh()->status);
    }

    private function foUser(Kelurahan $kelurahan): User
    {
        return User::create([
            'name' => 'FO Test',
            'email' => 'fo-test-' . uniqid() . '@example.com',
            'password' => bcrypt('password'),
            'role' => 'fo',
            'kelurahan_id' => $kelurahan->id,
            'is_active' => true,
        ]);
    }
}