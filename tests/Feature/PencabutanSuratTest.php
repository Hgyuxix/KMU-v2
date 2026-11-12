<?php

namespace Tests\Feature;

use App\Models\Kelurahan;
use App\Models\Layanan;
use App\Models\Permohonan;
use App\Models\PenerbitanSurat;
use App\Models\PencabutanSurat;
use App\Models\User;
use App\Models\AuditLog;
use App\Services\PencabutanSuratService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PencabutanSuratTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function kelurahan($nama = 'Kelurahan Test'): Kelurahan
    {
        return Kelurahan::create(['nama' => $nama]);
    }

    private function layanan(
        Kelurahan $kelurahan,
        string $nama = 'Layanan Pencabutan',
        string $alurTte = 'lurah_saja'
    ): Layanan
    {
        return Layanan::create([
            'nama' => $nama,
            'aktif' => true,
            'alur_tte' => $alurTte,
        ]);
    }

    private function foUser(Kelurahan $kelurahan): User
    {
        return User::create([
            'name' => 'FO Test',
            'email' => 'fo-test@example.com',
            'password' => bcrypt('password'),
            'role' => 'fo',
            'kelurahan_id' => $kelurahan->id,
            'is_active' => true,
        ]);
    }

    private function nonFoUser(): User
    {
        return User::create([
            'name' => 'Non FO',
            'email' => 'nonfo@example.com',
            'password' => bcrypt('password'),
            'role' => 'kecamatan',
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
            'verification_token' => 'veriftokpencabutan000001',
            'status' => 'aktif',
            'tanggal_terbit' => now()->toDateString(),
            'is_tte' => false,
            'diterbitkan_oleh' => null,
        ]);
    }

    private function service(): PencabutanSuratService
    {
        return app(PencabutanSuratService::class);
    }

    public function test_fo_berwenang_mengajukan_pencabutan_sukses(): void
    {
        $kelurahan = $this->kelurahan('Kelurahan Pencabutan');
        $layanan = $this->layanan($kelurahan);
        $permohonan = $this->permohonan($layanan, $kelurahan, '470/0001/KMU/2026');
        $penerbitan = $this->penerbitanAktif($permohonan, '470/0001/KMU/2026');
        $user = $this->foUser($kelurahan);

        $pencabutan = $this->service()->ajukanPencabutan($penerbitan, $user, 'Surat dicetak salah dan perlu dicabut.');

        $this->assertSame('suspend', $penerbitan->fresh()->status);
        $this->assertSame('menunggu_konfirmasi', $pencabutan->status);
        $this->assertSame($user->id, $pencabutan->diajukan_oleh);
        $this->assertSame('Surat dicetak salah dan perlu dicabut.', $pencabutan->alasan);
        $this->assertSame('aktif', $pencabutan->status_sebelumnya);
        $this->assertNotNull($pencabutan->diajukan_at);

        $this->assertDatabaseHas('audit_logs', [
            'permohonan_id' => $permohonan->id,
            'user_id' => $user->id,
            'aksi' => 'pencabutan_diajukan',
            'status_sebelum' => 'aktif',
            'status_sesudah' => 'suspend',
        ]);
    }

    public function test_alur_tanpa_tte_menyembunyikan_form_dan_menolak_pengajuan_fo_di_server(): void
    {
        $kelurahan = $this->kelurahan('Kelurahan Tanpa TTE');
        $layanan = $this->layanan($kelurahan, 'Layanan Tanpa TTE', 'tanpa_tte');
        $permohonan = $this->permohonan($layanan, $kelurahan, '470/0010/KMU/2026');
        $permohonan->update(['current_stage' => 'fo_finalisasi']);
        $penerbitan = $this->penerbitanAktif($permohonan, '470/0010/KMU/2026');
        $fo = $this->foUser($kelurahan);

        $this->actingAs($fo)
            ->get(route('kelurahan.index'))
            ->assertOk()
            ->assertSee('Pencabutan tidak tersedia untuk layanan tanpa TTE.')
            ->assertDontSee('Ajukan Pencabutan →');

        $this->actingAs($fo)
            ->post(route('kelurahan.pengajuan.pencabutan', $permohonan), [
                'alasan' => 'Pengajuan langsung yang harus ditolak.',
            ])
            ->assertForbidden();

        $this->assertSame('aktif', $penerbitan->fresh()->status);
        $this->assertDatabaseMissing('pencabutan_surats', [
            'penerbitan_surat_id' => $penerbitan->id,
        ]);
    }

    public function test_riwayat_penerbitan_dan_pencabutan_hanya_terlihat_di_dashboard_kecamatan(): void
    {
        $kelurahan = $this->kelurahan('Kelurahan Riwayat');
        $layanan = $this->layanan($kelurahan, 'Layanan Riwayat');
        $permohonan = $this->permohonan($layanan, $kelurahan);
        $penerbitan = $this->penerbitanAktif($permohonan);
        $pengaju = $this->foUser($kelurahan);
        $pejabat = $this->nonFoUser();

        $penerbitan->update(['status' => 'dicabut']);
        PencabutanSurat::create([
            'penerbitan_surat_id' => $penerbitan->id,
            'diajukan_oleh' => $pengaju->id,
            'alasan' => 'Alasan internal tidak ditampilkan dalam riwayat.',
            'diajukan_at' => '2026-11-05 09:00:00',
            'status' => 'salah',
            'dikonfirmasi_oleh' => $pejabat->id,
            'dikonfirmasi_at' => '2026-11-05 10:00:00',
            'catatan_konfirmasi' => 'Catatan internal tidak ditampilkan.',
            'status_sebelumnya' => 'aktif',
        ]);

        $this->actingAs($pejabat)
            ->get(route('dashboard.pengajuan.show', $permohonan))
            ->assertOk()
            ->assertSee('Riwayat Penerbitan Surat')
            ->assertSee($penerbitan->nomor_surat)
            ->assertSee('Aktif')
            ->assertSee('Dicabut')
            ->assertSee('05/11/2026')
            ->assertDontSee('Alasan internal tidak ditampilkan')
            ->assertDontSee('Catatan internal tidak ditampilkan');

        $this->actingAs($pengaju)
            ->get(route('dashboard.pengajuan.show', $permohonan))
            ->assertStatus(302);
    }

    public function test_user_bukan_fo_ditolak(): void
    {
        $kelurahan = $this->kelurahan();
        $layanan = $this->layanan($kelurahan);
        $permohonan = $this->permohonan($layanan, $kelurahan, '470/0002/KMU/2026');
        $penerbitan = $this->penerbitanAktif($permohonan, '470/0002/KMU/2026');
        $user = $this->nonFoUser();

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);

        $this->service()->ajukanPencabutan($penerbitan, $user, 'Coba pencabutan.');

        $this->assertSame('aktif', $penerbitan->fresh()->status);
        $this->assertDatabaseMissing('pencabutan_surats', [
            'penerbitan_surat_id' => $penerbitan->id,
        ]);
    }
    public function test_fo_dari_kelurahan_lain_ditolak(): void
    {
        $kelurahanA = $this->kelurahan('Kelurahan A');
        $kelurahanB = $this->kelurahan('Kelurahan B');
        $layanan = $this->layanan($kelurahanA);
        $permohonan = $this->permohonan($layanan, $kelurahanA, '470/0003/KMU/2026');
        $penerbitan = $this->penerbitanAktif($permohonan, '470/0003/KMU/2026');
        $userKelurahanB = $this->foUser($kelurahanB);

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);

        $this->service()->ajukanPencabutan($penerbitan, $userKelurahanB, 'Coba dari kelurahan lain.');

        $this->assertSame('aktif', $penerbitan->fresh()->status);
    }

    public function test_dobel_pengajuan_menunggu_konfirmasi_ditolak(): void
    {
        $kelurahan = $this->kelurahan();
        $layanan = $this->layanan($kelurahan);
        $permohonan = $this->permohonan($layanan, $kelurahan, '470/0004/KMU/2026');
        $penerbitan = $this->penerbitanAktif($permohonan, '470/0004/KMU/2026');
        $user = $this->foUser($kelurahan);

        PencabutanSurat::create([
            'penerbitan_surat_id' => $penerbitan->id,
            'diajukan_oleh' => $user->id,
            'alasan' => 'Pengajuan pertama.',
            'diajukan_at' => now(),
            'status' => 'menunggu_konfirmasi',
            'status_sebelumnya' => 'aktif',
        ]);

        $this->expectException(\Illuminate\Validation\ValidationException::class);

        $this->service()->ajukanPencabutan($penerbitan, $user, 'Pengajuan kedua.');

        $this->assertSame('suspend', $penerbitan->fresh()->status);
        $this->assertCount(1, PencabutanSurat::where('penerbitan_surat_id', $penerbitan->id)->get());
    }

    public function test_pencabutan_pada_penerbitan_suspend_ditolak(): void
    {
        $kelurahan = $this->kelurahan();
        $layanan = $this->layanan($kelurahan);
        $permohonan = $this->permohonan($layanan, $kelurahan, '470/0005/KMU/2026');
        $penerbitan = PenerbitanSurat::create([
            'permohonan_id' => $permohonan->id,
            'nomor_surat' => '470/0005/KMU/2026',
            'verification_token' => 'tok-pencabutan-suspend-000001',
            'status' => 'suspend',
            'tanggal_terbit' => now()->toDateString(),
            'is_tte' => false,
            'diterbitkan_oleh' => null,
        ]);
        $user = $this->foUser($kelurahan);

        $this->expectException(\Illuminate\Validation\ValidationException::class);

        $this->service()->ajukanPencabutan($penerbitan, $user, 'Coba pencabutan pada suspend.');

        $this->assertSame('suspend', $penerbitan->fresh()->status);
        $this->assertDatabaseMissing('pencabutan_surats', [
            'penerbitan_surat_id' => $penerbitan->id,
            'status' => 'menunggu_konfirmasi',
        ]);
    }

    public function test_audit_log_tertangkap_dengan_lengkap(): void
    {
        $kelurahan = $this->kelurahan('Kelurahan Audit');
        $layanan = $this->layanan($kelurahan, 'Layanan Audit');
        $permohonan = $this->permohonan($layanan, $kelurahan, '470/0006/KMU/2026');
        $penerbitan = $this->penerbitanAktif($permohonan, '470/0006/KMU/2026');
        $user = $this->foUser($kelurahan);

        $this->service()->ajukanPencabutan($penerbitan, $user, 'Alasan audit log test.');

        $audit = AuditLog::where('permohonan_id', $permohonan->id)
            ->where('aksi', 'pencabutan_diajukan')
            ->first();

        $this->assertNotNull($audit);
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame('aktif', $audit->status_sebelum);
        $this->assertSame('suspend', $audit->status_sesudah);
        $this->assertStringContainsString('Alasan audit log test.', $audit->catatan);
        $this->assertNotNull($audit->created_at);
    }

    public function test_halaman_publik_setelah_suspend_menampilkan_peninjauan(): void
    {
        $kelurahan = $this->kelurahan('Kelurahan Publik');
        $layanan = $this->layanan($kelurahan, 'Layanan Publik');
        $permohonan = $this->permohonan($layanan, $kelurahan, '470/0007/KMU/2026');
        $penerbitan = $this->penerbitanAktif($permohonan, '470/0007/KMU/2026');
        $user = $this->foUser($kelurahan);

        $this->service()->ajukanPencabutan($penerbitan, $user, 'Pencabutan untuk tes halaman publik.');

        $this->assertSame('suspend', $penerbitan->fresh()->status);

        $response = $this->get(route('verifikasi.show', $penerbitan->verification_token));
        $response->assertStatus(200);
        $response->assertSee('Surat sedang dalam peninjauan');
    }

    public function test_alasan_kosong_ditolak(): void
    {
        $kelurahan = $this->kelurahan();
        $layanan = $this->layanan($kelurahan);
        $permohonan = $this->permohonan($layanan, $kelurahan, '470/0008/KMU/2026');
        $penerbitan = $this->penerbitanAktif($permohonan, '470/0008/KMU/2026');
        $user = $this->foUser($kelurahan);

        $this->expectException(\Illuminate\Validation\ValidationException::class);

        $this->service()->ajukanPencabutan($penerbitan, $user, '');

        $this->assertSame('aktif', $penerbitan->fresh()->status);
        $this->assertDatabaseMissing('pencabutan_surats', [
            'penerbitan_surat_id' => $penerbitan->id,
        ]);
    }

    public function test_pencabutan_via_controller_route_dapat_diakses(): void
    {
        $kelurahan = $this->kelurahan();
        $layanan = $this->layanan($kelurahan);
        $permohonan = $this->permohonan($layanan, $kelurahan, '470/0009/KMU/2026');
        $penerbitan = $this->penerbitanAktif($permohonan, '470/0009/KMU/2026');
        $user = $this->foUser($kelurahan);

        $routeNames = collect($this->app->make('router')->getRoutes())->map(fn ($r) => $r->getName());
        $this->assertTrue(
            $routeNames->contains('kelurahan.pengajuan.pencabutan'),
            'Route kelurahan.pengajuan.pencabutan harus terdaftar.'
        );
    }
}