<?php

namespace Tests\Feature;

use App\Models\Kelurahan;
use App\Models\Layanan;
use App\Models\NomorSuratCounter;
use App\Models\PenerbitanSurat;
use App\Models\Permohonan;
use App\Models\TemplateSurat;
use App\Models\User;
use App\Services\ApprovalStageService;
use App\Services\NikEncryptionService;
use App\Services\NomorSuratService;
use App\Services\SuratGenerator;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class NomorSuratServiceTest extends TestCase
{
    use RefreshDatabase;

    private NomorSuratService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(NomorSuratService::class);
    }

    public function test_alokasi_naik_satu_tiap_alokasi(): void
    {
        Carbon::setTestNow('2026-05-10 10:00:00');

        $p1 = $this->createPermohonan();
        $p2 = $this->createPermohonan();
        $p3 = $this->createPermohonan();

        $nomor1 = $this->service->alokasi($p1);
        $nomor2 = $this->service->alokasi($p2);
        $nomor3 = $this->service->alokasi($p3);

        $this->assertSame('470/0001/KMU/2026', $nomor1);
        $this->assertSame('470/0002/KMU/2026', $nomor2);
        $this->assertSame('470/0003/KMU/2026', $nomor3);

        $this->assertSame('470/0001/KMU/2026', $p1->fresh()->nomor_surat);
        $this->assertSame('470/0002/KMU/2026', $p2->fresh()->nomor_surat);
        $this->assertSame('470/0003/KMU/2026', $p3->fresh()->nomor_surat);

        $counter = NomorSuratCounter::where('tahun', 2026)->first();
        $this->assertNotNull($counter);
        $this->assertSame(3, $counter->nilai_terakhir);
    }

    public function test_reset_saat_tahun_berganti(): void
    {
        Carbon::setTestNow('2026-12-31 23:59:00');
        $p2026 = $this->createPermohonan();
        $nomor2026 = $this->service->alokasi($p2026);
        $this->assertSame('470/0001/KMU/2026', $nomor2026);

        // Pergantian tahun ke 1 Januari 2027
        Carbon::setTestNow('2027-01-01 08:00:00');
        $p2027_1 = $this->createPermohonan();
        $p2027_2 = $this->createPermohonan();

        $nomor2027_1 = $this->service->alokasi($p2027_1);
        $nomor2027_2 = $this->service->alokasi($p2027_2);

        $this->assertSame('470/0001/KMU/2027', $nomor2027_1);
        $this->assertSame('470/0002/KMU/2027', $nomor2027_2);

        $counter2026 = NomorSuratCounter::where('tahun', 2026)->first();
        $counter2027 = NomorSuratCounter::where('tahun', 2027)->first();

        $this->assertSame(1, $counter2026->nilai_terakhir);
        $this->assertSame(2, $counter2027->nilai_terakhir);
    }

    public function test_permohonan_yang_sudah_bernomor_tidak_diubah_dan_tanpa_duplikasi(): void
    {
        Carbon::setTestNow('2026-06-01 09:00:00');
        $p = $this->createPermohonan();

        $firstAllocation = $this->service->alokasi($p);
        $this->assertSame('470/0001/KMU/2026', $firstAllocation);

        // Panggilan kedua pada permohonan yang sama tidak menambah counter
        $secondAllocation = $this->service->alokasi($p);
        $this->assertSame('470/0001/KMU/2026', $secondAllocation);

        $pNext = $this->createPermohonan();
        $nextAllocation = $this->service->alokasi($pNext);
        $this->assertSame('470/0002/KMU/2026', $nextAllocation);

        $this->assertNotSame($firstAllocation, $nextAllocation);
        $this->assertSame(2, NomorSuratCounter::where('tahun', 2026)->value('nilai_terakhir'));
    }

    public function test_inisialisasi_dari_nomor_terbesar_yang_sudah_ada_di_tahun_berjalan(): void
    {
        Carbon::setTestNow('2026-07-01 12:00:00');

        // Simulasi data lama berbasis ID yang sudah ada sebelum tabel counter terisi
        $this->createPermohonanWithNomor('470/0010/KMU/2026');
        $this->createPermohonanWithNomor('470/0099/KMU/2026');
        $this->createPermohonanWithNomor('470/0045/KMU/2026');
        // Nomor tahun lain tidak boleh mempengaruhi tahun 2026
        $this->createPermohonanWithNomor('470/0500/KMU/2025');

        // Pastikan tabel counter masih kosong untuk 2026
        $this->assertNull(NomorSuratCounter::where('tahun', 2026)->first());

        // Alokasi permohonan baru
        $baru = $this->createPermohonan();
        $nomorBaru = $this->service->alokasi($baru);

        // Counter harus diinisialisasi dari 99 dan naik menjadi 100
        $this->assertSame('470/0100/KMU/2026', $nomorBaru);
        $this->assertSame(100, NomorSuratCounter::where('tahun', 2026)->value('nilai_terakhir'));
    }

    public function test_format_di_atas_9999_tidak_terpotong(): void
    {
        Carbon::setTestNow('2026-08-01 10:00:00');

        NomorSuratCounter::create([
            'tahun' => 2026,
            'nilai_terakhir' => 9999,
        ]);

        $p1 = $this->createPermohonan();
        $nomor1 = $this->service->alokasi($p1);
        $this->assertSame('470/10000/KMU/2026', $nomor1);

        $p2 = $this->createPermohonan();
        $nomor2 = $this->service->alokasi($p2);
        $this->assertSame('470/10001/KMU/2026', $nomor2);
    }

    public function test_approval_stage_service_mengalokasikan_nomor_pada_fo_finalisasi_dan_tanpa_tte(): void
    {
        Carbon::setTestNow('2026-09-01 10:00:00');

        $kelurahan = Kelurahan::create(['nama' => 'Kelurahan Uji R15']);
        $layananTte = Layanan::forceCreate([
            'id' => 99,
            'nama' => 'Layanan TTE R15',
            'aktif' => true,
            'alur_tte' => 'lurah_saja',
        ]);
        $layananTanpaTte = Layanan::forceCreate([
            'id' => 100,
            'nama' => 'Layanan Tanpa TTE R15',
            'aktif' => true,
            'alur_tte' => 'tanpa_tte',
        ]);

        $lurah = User::factory()->create([
            'role' => 'lurah',
            'kelurahan_id' => $kelurahan->id,
            'is_active' => true,
        ]);
        $kasi = User::factory()->create([
            'role' => 'kasi_pemerintahan',
            'kelurahan_id' => $kelurahan->id,
            'is_active' => true,
        ]);
        $fo = User::factory()->create([
            'role' => 'fo',
            'kelurahan_id' => $kelurahan->id,
            'is_active' => true,
        ]);

        $workflow = app(ApprovalStageService::class);

        // 1. Alur lurah_saja: saat lurah menyetujui, tahap pindah ke fo_finalisasi dan diberi nomor
        $p1 = Permohonan::create([
            'layanan_id' => $layananTte->id,
            'kelurahan_id' => $kelurahan->id,
            'nama_lengkap' => 'Warga Alur TTE',
            'nik' => app(NikEncryptionService::class)->encrypt('3371010101010001'),
            'tanggal_lahir' => '1990-01-01',
            'rt' => '01',
            'rw' => '01',
            'status' => 'diajukan',
            'current_stage' => 'lurah_review',
        ]);
        $workflow->approve($lurah, $p1);
        $this->assertSame('fo_finalisasi', $p1->fresh()->current_stage);
        $this->assertSame('470/0001/KMU/2026', $p1->fresh()->nomor_surat);

        // FO menyelesaikan permohonan; nomor tidak boleh berubah
        $workflow->markComplete($fo, $p1->fresh());
        $this->assertSame('selesai', $p1->fresh()->status);
        $this->assertSame('470/0001/KMU/2026', $p1->fresh()->nomor_surat);

        // 2. Alur tanpa_tte: saat kasi_pemerintahan menyetujui, langsung selesai dan diberi nomor urut berikutnya
        $p2 = Permohonan::create([
            'layanan_id' => $layananTanpaTte->id,
            'kelurahan_id' => $kelurahan->id,
            'nama_lengkap' => 'Warga Tanpa TTE',
            'nik' => app(NikEncryptionService::class)->encrypt('3371010101010002'),
            'tanggal_lahir' => '1992-02-02',
            'rt' => '01',
            'rw' => '01',
            'status' => 'diajukan',
            'current_stage' => 'kasi_pemerintahan_review',
        ]);
        $workflow->approve($kasi, $p2);
        $this->assertSame('selesai', $p2->fresh()->status);
        $this->assertSame('470/0002/KMU/2026', $p2->fresh()->nomor_surat);
    }

    public function test_nomor_yang_kosong_karena_revisi_tidak_dipakai_ulang(): void
    {
        Carbon::setTestNow('2026-10-01 10:00:00');

        $kelurahan = Kelurahan::create(['nama' => 'Kelurahan Revisi R15']);
        $layanan = Layanan::create([
            'nama' => 'Layanan Revisi R15',
            'aktif' => true,
            'alur_tte' => 'lurah_saja',
        ]);
        $lurah = User::factory()->create([
            'role' => 'lurah',
            'kelurahan_id' => $kelurahan->id,
            'is_active' => true,
        ]);
        $workflow = app(ApprovalStageService::class);

        $p = Permohonan::create([
            'layanan_id' => $layanan->id,
            'kelurahan_id' => $kelurahan->id,
            'nama_lengkap' => 'Warga Kena Revisi',
            'nik' => app(NikEncryptionService::class)->encrypt('3371010101010003'),
            'tanggal_lahir' => '1991-03-03',
            'rt' => '01',
            'rw' => '01',
            'status' => 'diajukan',
            'current_stage' => 'lurah_review',
        ]);

        // Alokasikan nomor surat awal
        $this->service->alokasi($p);
        $this->assertSame('470/0001/KMU/2026', $p->fresh()->nomor_surat);

        // Lurah meminta revisi saat review -> nomor dikosongkan
        $workflow->requestRevision($lurah, $p->fresh(), 'Ada kesalahan lampiran');
        $this->assertNull($p->fresh()->nomor_surat);
        $this->assertSame('revisi', $p->fresh()->status);

        // Permohonan lain diajukan dan disetujui saat ini -> harus dapat nomor 2 (bukan nomor 1 lagi)
        $pLain = Permohonan::create([
            'layanan_id' => $layanan->id,
            'kelurahan_id' => $kelurahan->id,
            'nama_lengkap' => 'Warga Lain',
            'nik' => app(NikEncryptionService::class)->encrypt('3371010101010004'),
            'tanggal_lahir' => '1994-04-04',
            'rt' => '02',
            'rw' => '02',
            'status' => 'diajukan',
            'current_stage' => 'lurah_review',
        ]);
        $workflow->approve($lurah, $pLain);
        $this->assertSame('470/0002/KMU/2026', $pLain->fresh()->nomor_surat);

        // Setelah perbaikan, $p diajukan ulang dan disetujui kembali -> dapat nomor 3 (nomor 1 tidak dipakai ulang)
        $p->fresh()->update([
            'status' => 'diajukan',
            'current_stage' => 'lurah_review',
        ]);
        $workflow->approve($lurah, $p->fresh());
        $this->assertSame('470/0003/KMU/2026', $p->fresh()->nomor_surat);
    }

    public function test_preview_draf_dua_kali_tidak_mengubah_counter_dan_tidak_menerbitkan_surat(): void
    {
        Carbon::setTestNow('2026-05-15 10:00:00');

        $kelurahan = Kelurahan::create(['nama' => 'Kelurahan Draf Test']);
        $fo = User::factory()->create([
            'role' => 'fo',
            'kelurahan_id' => $kelurahan->id,
            'is_active' => true,
        ]);

        $layanan = Layanan::create([
            'nama' => 'Layanan Draf Test',
            'aktif' => true,
            'alur_tte' => 'lurah_saja',
        ]);

        TemplateSurat::create([
            'layanan_id' => $layanan->id,
            'judul' => 'Surat Draf Test',
            'isi_template' => "Nomor: {{ nomor_surat }}\nNama: {{ nama_lengkap }}",
            'aktif' => true,
        ]);

        $permohonan = Permohonan::create([
            'layanan_id' => $layanan->id,
            'kelurahan_id' => $kelurahan->id,
            'nama_lengkap' => 'Warga Draf',
            'tanggal_lahir' => '1990-01-01',
            'nik' => app(NikEncryptionService::class)->encrypt('3371010101990001'),
            'rt' => '01',
            'rw' => '01',
            'status' => 'diajukan',
            'current_stage' => 'fo_ttd_warga',
            'nomor_surat' => null,
        ]);

        $this->assertNull($permohonan->nomor_surat);
        $this->assertSame(0, NomorSuratCounter::count());
        $this->assertSame(0, PenerbitanSurat::count());

        // Preview surat sebelum nomor resmi diterbitkan.
        $response1 = $this->actingAs($fo)
            ->get(route('permohonan.preview', $permohonan));

        $response1->assertOk()
            ->assertSee('Warga Draf')
            ->assertSee('Nomor:');

        $this->assertNull($permohonan->fresh()->nomor_surat);
        $this->assertSame(0, NomorSuratCounter::count());
        $this->assertSame(0, PenerbitanSurat::count());

        // Preview kedua kali tetap tidak menerbitkan nomor.
        $response2 = $this->actingAs($fo)
            ->get(route('permohonan.preview', $permohonan));

        $response2->assertOk()
            ->assertSee('Warga Draf')
            ->assertSee('Nomor:');

        // Pemanggilan langsung SuratGenerator juga tidak menerbitkan nomor.
        $generator = app(SuratGenerator::class);
        $output = $generator->generate($permohonan->fresh());

        $this->assertStringContainsString('Warga Draf', $output);
        $this->assertStringContainsString('Nomor:', $output);

        // Counter tetap tidak berubah dan belum ada penerbitan resmi.
        $this->assertNull($permohonan->fresh()->nomor_surat);
        $this->assertSame(0, NomorSuratCounter::count());
        $this->assertSame(0, PenerbitanSurat::count());
    }

    private function createPermohonan(): Permohonan
    {
        $kelurahan = Kelurahan::firstOrCreate(['nama' => 'Kelurahan Default'], ['nama' => 'Kelurahan Default']);
        $layanan = Layanan::firstOrCreate(
            ['nama' => 'Layanan Default'],
            ['nama' => 'Layanan Default', 'aktif' => true, 'alur_tte' => 'lurah_saja']
        );

        return Permohonan::create([
            'layanan_id' => $layanan->id,
            'kelurahan_id' => $kelurahan->id,
            'nama_lengkap' => 'Warga Tester',
            'nik' => app(NikEncryptionService::class)->encrypt('3371010101010000'),
            'tanggal_lahir' => '1990-01-01',
            'rt' => '01',
            'rw' => '01',
            'status' => 'diajukan',
            'current_stage' => 'fo_finalisasi',
            'nomor_surat' => null,
        ]);
    }

    private function createPermohonanWithNomor(string $nomorSurat): Permohonan
    {
        $kelurahan = Kelurahan::firstOrCreate(['nama' => 'Kelurahan Default'], ['nama' => 'Kelurahan Default']);
        $layanan = Layanan::firstOrCreate(
            ['nama' => 'Layanan Default'],
            ['nama' => 'Layanan Default', 'aktif' => true, 'alur_tte' => 'lurah_saja']
        );

        return Permohonan::create([
            'layanan_id' => $layanan->id,
            'kelurahan_id' => $kelurahan->id,
            'nama_lengkap' => 'Warga Legacy',
            'nik' => app(NikEncryptionService::class)->encrypt('3371010101019999'),
            'tanggal_lahir' => '1990-01-01',
            'rt' => '01',
            'rw' => '01',
            'status' => 'selesai',
            'current_stage' => 'selesai',
            'nomor_surat' => $nomorSurat,
        ]);
    }
}
