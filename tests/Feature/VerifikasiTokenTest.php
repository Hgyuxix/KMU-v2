<?php

namespace Tests\Feature;

use App\Models\Kelurahan;
use App\Models\Layanan;
use App\Models\Permohonan;
use App\Models\PenerbitanSurat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class VerifikasiTokenTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_number_issuance_creates_a_random_verification_token(): void
    {
        $permohonan = $this->permohonan();
        $number = app(\App\Services\NomorSuratService::class)->alokasi($permohonan);

        $token = $permohonan->fresh()->verifikasi_token;
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{24}$/', $token);
        $this->assertNotSame((string) $permohonan->id, $token);
        $this->assertNotSame($number, $token);
    }

    public function test_token_tidak_berubah_saat_nomor_surat_dikosongkan_dan_diisi_lagi(): void
    {
        $permohonan = $this->permohonan();
        $permohonan->update(['nomor_surat' => '470/0011/KMU/2026']);
        $oldToken = $permohonan->fresh()->verifikasi_token;

        // Mengosongkan nomor_surat tidak boleh menghapus atau mengubah token.
        $permohonan->update(['nomor_surat' => null]);
        $this->assertNotNull($permohonan->fresh()->verifikasi_token
            ?? $permohonan->fresh()->penerbitanSurats()->first()?->verification_token);
        $this->assertSame($oldToken, $permohonan->fresh()->verifikasi_token, 'Token tidak boleh berubah saat nomor_surat dikosongkan');

        // Mengisi kembali nomor_surat tidak boleh mengganti token.
        $permohonan->update(['nomor_surat' => '470/0011/KMU/2027']);
        $newToken = $permohonan->fresh()->verifikasi_token;
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{24}$/', $newToken);
        $this->assertSame($oldToken, $newToken, 'Token tidak boleh diregenerasi saat nomor_surat diisi kembali');
    }

    public function test_penerbitan_suspend_atau_dicabut_tidak_digantikan_saat_nomor_surat_diisi(): void
    {
        foreach (['suspend', 'dicabut'] as $status) {
            $permohonan = $this->permohonan();
            // Belum ada penerbitan sama sekali.

            $penerbitan = PenerbitanSurat::create([
                'permohonan_id' => $permohonan->id,
                'nomor_surat' => null,
                'verification_token' => 'tok-' . $status . '-1234567890123456',
                'status' => $status,
                'is_tte' => false,
            ]);
            $tokenSebelum = $penerbitan->verification_token;

            // Isi nomor_surat: observer harus menemukan penerbitan yang sudah
            // ada (status apa pun), memperbarui nomor_surat, dan TIDAK membuat
            // penerbitan baru atau mengubah token.
            $nomorSurat = '470/0011/KMU/2028-' . $status;
            $permohonan->update(['nomor_surat' => $nomorSurat]);

            $this->assertCount(1, $permohonan->fresh()->penerbitanSurats, "Status {$status}: jumlah penerbitan harus tetap 1");
            $this->assertSame($tokenSebelum, $permohonan->fresh()->penerbitanSurats()->first()->verification_token, "Status {$status}: token tidak boleh berubah");
        }
    }

    public function test_aktif_status_tampilkan_ringkasan_minimal_dan_header_keamanan(): void
    {
        $permohonan = $this->permohonan();
        $penerbitan = PenerbitanSurat::create([
            'permohonan_id' => $permohonan->id,
            'nomor_surat' => '470/0001/KMU/2026',
            'verification_token' => 'tokaktif0000000000000000',
            'status' => 'aktif',
            'tanggal_terbit' => now()->toDateString(),
            'is_tte' => false,
        ]);

        $response = $this->get(route('verifikasi.show', $penerbitan->verification_token))
            ->assertStatus(200);

        $response->assertSee($penerbitan->nomor_surat);
        $response->assertSee($permohonan->layanan->nama);
        $response->assertSee('Kecamatan Magelang Utara');
        $response->assertSee('Tanggal Terbit');
        $response->assertSee('Status Hukum');

        $content = strtolower($response->getContent());
        foreach (['nama', 'nik', 'alamat', 'kelurahan'] as $kata) {
            $this->assertStringNotContainsString($kata, $content, "Data pribadi '$kata' tidak boleh muncul di halaman verifikasi publik.");
        }

        $response->assertHeaderContains('cache-control', 'no-store');
        $response->assertHeaderContains('referrer-policy', 'no-referrer');
    }

    public function test_suspend_status_tampilkan_sedang_dalam_peninjauan(): void
    {
        $permohonan = $this->permohonan();
        $penerbitan = PenerbitanSurat::create([
            'permohonan_id' => $permohonan->id,
            'nomor_surat' => '470/0002/KMU/2026',
            'verification_token' => 'toksuspend00000000000000',
            'status' => 'suspend',
            'is_tte' => false,
        ]);

        $this->get(route('verifikasi.show', $penerbitan->verification_token))
            ->assertStatus(200)
            ->assertSee('Surat sedang dalam peninjauan');

        $content = strtolower($this->get(route('verifikasi.show', $penerbitan->verification_token))->getContent());
        foreach (['nama', 'nik', 'alamat', 'kelurahan'] as $kata) {
            $this->assertStringNotContainsString($kata, $content);
        }
    }

    public function test_dicabut_status_tampilkan_sudah_dicabut_dengan_tanggal(): void
    {
        $permohonan = $this->permohonan();
        $penerbitan = PenerbitanSurat::create([
            'permohonan_id' => $permohonan->id,
            'nomor_surat' => '470/0003/KMU/2026',
            'verification_token' => 'tokdicabut00000000000000',
            'status' => 'dicabut',
            'tanggal_terbit' => now()->toDateString(),
            'is_tte' => false,
        ]);

        $this->get(route('verifikasi.show', $penerbitan->verification_token))
            ->assertStatus(200)
            ->assertSee('Surat telah dicabut');

        $content = strtolower($this->get(route('verifikasi.show', $penerbitan->verification_token))->getContent());
        foreach (['nama', 'nik', 'alamat', 'kelurahan'] as $kata) {
            $this->assertStringNotContainsString($kata, $content);
        }
    }

    public function test_digantikan_status_tampilkan_pengganti_dan_link_token(): void
    {
        $permohonan = $this->permohonan();
        $replacement = PenerbitanSurat::create([
            'permohonan_id' => $permohonan->id,
            'nomor_surat' => '470/0004/KMU/2026',
            'verification_token' => 'tokreplacement0000000000',
            'status' => 'aktif',
            'is_tte' => false,
        ]);
        $lama = PenerbitanSurat::create([
            'permohonan_id' => $permohonan->id,
            'nomor_surat' => '470/0005/KMU/2026',
            'verification_token' => 'tokdigcilama000000000000',
            'status' => 'digantikan',
            'digantikan_oleh_id' => $replacement->id,
            'is_tte' => false,
        ]);

        $response = $this->get(route('verifikasi.show', $lama->verification_token))
            ->assertStatus(200)
            ->assertSee('Digantikan oleh surat nomor')
            ->assertSee($replacement->nomor_surat);

        // Token lama tetap aktif (200), tidak dialihkan; tautan ke token pengganti tersedia.
        $this->assertStringContainsString(
            route('verifikasi.show', $replacement->verification_token),
            $response->getContent()
        );

        $content = strtolower($response->getContent());
        foreach (['nama', 'nik', 'alamat', 'kelurahan'] as $kata) {
            $this->assertStringNotContainsString($kata, $content);
        }
    }

    public function test_semua_status_publik_tidak_mengandung_data_pribadi_warga(): void
    {
        foreach (['aktif', 'suspend', 'dicabut', 'digantikan'] as $status) {
            $permohonan = $this->permohonan();
            $replacement = null;

            if ($status === 'digantikan') {
                $replacement = PenerbitanSurat::create([
                    'permohonan_id' => $permohonan->id,
                    'nomor_surat' => '470/0010/KMU/2026',
                    'verification_token' => Str::random(24),
                    'status' => 'aktif',
                    'is_tte' => false,
                ]);
            }

            $penerbitan = PenerbitanSurat::create([
                'permohonan_id' => $permohonan->id,
                'nomor_surat' => '470/0009/KMU/2026',
                'verification_token' => Str::random(24),
                'status' => $status,
                'digantikan_oleh_id' => $replacement?->id,
                'tanggal_terbit' => now()->toDateString(),
                'is_tte' => false,
            ]);

            $response = $this->get(route('verifikasi.show', $penerbitan->verification_token))
                ->assertOk()
                ->assertSee($penerbitan->nomor_surat)
                ->assertSee($permohonan->layanan->nama)
                ->assertSee('Tanggal Terbit')
                ->assertSee('Instansi')
                ->assertSee('Status Hukum')
                ->assertHeader('Content-Type', 'text/html; charset=UTF-8');

            foreach ([
                'Warga Ringkasan',
                'NIK-RAHASIA-FIXTURE',
                'ALAMAT-RAHASIA-FIXTURE',
                'Kelurahan Token',
            ] as $privateValue) {
                $response->assertDontSee($privateValue);
            }
        }
    }

    public function test_token_tidak_dikenal_mengembalikan_404_generik(): void
    {
        $response = $this->get(route('verifikasi.show', 'tokentosidakdikenal00000'))
            ->assertStatus(404);

        $content = strtolower($response->getContent());
        foreach (['nama', 'nik', 'alamat', 'kelurahan'] as $kata) {
            $this->assertStringNotContainsString($kata, $content);
        }
    }

    public function test_token_malformed_mengembalikan_404_generik(): void
    {
        $response = $this->get('/verifikasi/!!!')->assertStatus(404);

        $content = strtolower($response->getContent());
        foreach (['nama', 'nik', 'alamat', 'kelurahan'] as $kata) {
            $this->assertStringNotContainsString($kata, $content);
        }
    }

    public function test_url_nomor_surat_legacy_mengembalikan_404_sama(): void
    {
        $response = $this->get('/verifikasi/470/0001/KMU/2026')->assertStatus(404);

        $content = strtolower($response->getContent());
        foreach (['nama', 'nik', 'alamat', 'kelurahan'] as $kata) {
            $this->assertStringNotContainsString($kata, $content);
        }
    }

    public function test_token_generation_retries_when_a_candidate_already_exists(): void
    {
        $existing = $this->permohonan();
        $existing->update(['nomor_surat' => '470/0017/KMU/2026']);
        $existingToken = $existing->fresh()->verifikasi_token;
        $newApplication = $this->permohonan();

        Str::createRandomStringsUsingSequence([
            $existingToken,
            str_repeat('b', 24),
        ]);

        try {
            $newApplication->update(['nomor_surat' => '470/0018/KMU/2026']);
        } finally {
            Str::createRandomStringsNormally();
        }

        $this->assertSame(str_repeat('b', 24), $newApplication->fresh()->verifikasi_token);
    }

    public function test_valid_token_shows_minimal_summary_and_security_headers(): void
    {
        $permohonan = $this->permohonan();
        $permohonan->update(['nomor_surat' => '470/0012/KMU/2026']);
        $penerbitan = $permohonan->fresh()->penerbitanSurats()->firstOrFail();

        $response = $this->get(route('verifikasi.show', $permohonan->fresh()->verifikasi_token))
            ->assertOk()
            ->assertSee('470/0012/KMU/2026')
            ->assertSee('Layanan Verifikasi Token')
            ->assertSee('Tanggal Terbit')
            ->assertSee($penerbitan->tanggal_terbit->locale('id')->translatedFormat('d F Y'))
            ->assertSee('Instansi')
            ->assertSee('Kecamatan Magelang Utara')
            ->assertSee('Status Hukum')
            ->assertSee('aktif')
            ->assertSee('Sah');

        foreach ([
            'Warga Ringkasan',
            'NIK-RAHASIA-FIXTURE',
            'ALAMAT-RAHASIA-FIXTURE',
            'Kelurahan Token',
        ] as $privateValue) {
            $response->assertDontSee($privateValue);
        }

        $response->assertSee('<meta name="robots" content="noindex,nofollow">', false)
            ->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertStringContainsString(
            'no-store',
            (string) $response->headers->get('Cache-Control')
        );
    }

    public function test_approved_and_finalization_statuses_keep_their_current_public_behavior(): void
    {
        $approved = $this->permohonan();
        $approved->update([
            'nomor_surat' => '470/0019/KMU/2026',
            'status' => 'disetujui',
        ]);
        $approvedPenerbitan = $approved->fresh()->penerbitanSurats()->firstOrFail();
        $approvedResponse = $this->get(route('verifikasi.show', $approved->verifikasi_token))
            ->assertOk()
            ->assertSee('470/0019/KMU/2026')
            ->assertSee('Layanan Verifikasi Token')
            ->assertSee('Tanggal Terbit')
            ->assertSee($approvedPenerbitan->tanggal_terbit->locale('id')->translatedFormat('d F Y'))
            ->assertSee('Instansi')
            ->assertSee('Kecamatan Magelang Utara')
            ->assertSee('Status Hukum')
            ->assertSee('aktif')
            ->assertSee('Sah');

        $finalization = $this->permohonan();
        $finalization->update([
            'nomor_surat' => '470/0020/KMU/2026',
            'status' => 'diajukan',
            'current_stage' => 'fo_finalisasi',
        ]);
        $finalizationPenerbitan = $finalization->fresh()->penerbitanSurats()->firstOrFail();
        $finalizationResponse = $this->get(route('verifikasi.show', $finalization->verifikasi_token))
            ->assertOk()
            ->assertSee('470/0020/KMU/2026')
            ->assertSee('Layanan Verifikasi Token')
            ->assertSee('Tanggal Terbit')
            ->assertSee($finalizationPenerbitan->tanggal_terbit->locale('id')->translatedFormat('d F Y'))
            ->assertSee('Instansi')
            ->assertSee('Kecamatan Magelang Utara')
            ->assertSee('Status Hukum')
            ->assertSee('aktif')
            ->assertSee('Sah');

        foreach ([$approvedResponse, $finalizationResponse] as $response) {
            foreach ([
                'Warga Ringkasan',
                'NIK-RAHASIA-FIXTURE',
                'ALAMAT-RAHASIA-FIXTURE',
                'Kelurahan Token',
            ] as $privateValue) {
                $response->assertDontSee($privateValue);
            }
        }
    }

    public function test_unknown_malformed_and_legacy_number_urls_return_identical_404(): void
    {
        $urls = [
            '/verifikasi/AAAAAAAAAAAAAAAAAAAAAAAA',
            '/verifikasi/short-token',
            '/verifikasi/470/0013/KMU/2026',
        ];
        $responses = [];

        foreach ($urls as $url) {
            $response = $this->get($url)
                ->assertNotFound()
                ->assertSeeText('Tidak ditemukan atau sudah tidak berlaku')
                ->assertHeader('Referrer-Policy', 'no-referrer');
            $this->assertStringContainsString(
                'no-store',
                (string) $response->headers->get('Cache-Control')
            );
            $responses[] = $response->getContent();
        }

        $this->assertSame(
            array_fill(0, count($urls), 'Tidak ditemukan atau sudah tidak berlaku'),
            $responses
        );
    }

    public function test_suspended_revoked_and_replaced_issuance_tokens_remain_verifiable(): void
    {
        $statusLabels = [
            'suspend' => 'Dalam Peninjauan',
            'dicabut' => 'Dicabut',
            'digantikan' => 'Digantikan',
        ];

        foreach ($statusLabels as $status => $label) {
            $permohonan = $this->permohonan();
            $replacement = $status === 'digantikan'
                ? PenerbitanSurat::create([
                    'permohonan_id' => $permohonan->id,
                    'nomor_surat' => '470/0099/KMU/2026',
                    'verification_token' => Str::random(24),
                    'status' => 'aktif',
                    'is_tte' => false,
                ])
                : null;

            $penerbitan = PenerbitanSurat::create([
                'permohonan_id' => $permohonan->id,
                'nomor_surat' => '470/0013/KMU/2026',
                'verification_token' => Str::random(24),
                'status' => $status,
                'digantikan_oleh_id' => $replacement?->id,
                'tanggal_terbit' => now()->toDateString(),
                'is_tte' => false,
            ]);

            $this->get(route('verifikasi.show', $penerbitan->verification_token))
                ->assertOk()
                ->assertSee($label)
                ->assertSee($status)
                ->assertSee('470/0013/KMU/2026');
        }
    }

    public function test_verification_route_is_rate_limited_per_ip(): void
    {
        $permohonan = $this->permohonan();
        $permohonan->update(['nomor_surat' => '470/0014/KMU/2026']);
        $url = route('verifikasi.show', $permohonan->fresh()->verifikasi_token);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.24']);

        for ($request = 0; $request < 30; $request++) {
            $this->get($url)->assertOk();
        }

        $this->get($url)->assertTooManyRequests();
    }

    public function test_preview_qr_requires_a_numbered_issuance_and_uses_its_token(): void
    {
        config(['app.nik_encryption_key' => base64_encode(str_repeat('k', 32))]);
        $permohonan = $this->permohonan();
        $permohonan->load('layanan.templateSurat');
        $permohonan->update([
            'nik' => app(\App\Services\NikEncryptionService::class)
                ->encrypt('3371010101800001'),
        ]);
        $user = \App\Models\User::factory()->create([
            'role' => 'fo',
            'kelurahan_id' => $permohonan->kelurahan_id,
            'is_active' => true,
        ]);

        $draftPreview = $this->actingAs($user)
            ->get(route('permohonan.preview', $permohonan))
            ->assertOk();
        $this->assertStringNotContainsString('tte-qr-lurah', $draftPreview->getContent());

        // Siapkan master data Lurah agar blok tanda tangan TTE dapat dirender.
        $permohonan->kelurahan->update([
            'nama_lurah' => 'Lurah QR Test',
            'nip_lurah' => str_repeat('1', 18),
        ]);

        $permohonan->update([
            'nomor_surat' => '470/0015/KMU/2026',
            'nik' => app(\App\Services\NikEncryptionService::class)
                ->encrypt('3371010101800001'),
        ]);
        $permohonan->refresh();
        $issuedToken = $permohonan->penerbitanSurats()->firstOrFail()->verification_token;

        $response = $this->actingAs($user)
            ->get(route('permohonan.preview', $permohonan))
            ->assertOk();

        $qrScript = $response->getContent();
        preg_match('/const verificationUrl = (.+);/', $qrScript, $matches);
        $verificationUrl = json_decode($matches[1] ?? '', true);
        $this->assertIsString($verificationUrl);
        $this->assertSame(
            '/verifikasi/' . $issuedToken,
            parse_url($verificationUrl, PHP_URL_PATH)
        );
        $this->assertStringNotContainsString($permohonan->nomor_surat, $verificationUrl);

        $permohonan->update(['nomor_surat' => null]);
        $numberlessApplicationWithIssuedLetter = $this->actingAs($user)
            ->get(route('permohonan.preview', $permohonan))
            ->assertOk();
        $this->assertStringContainsString(
            'tte-qr-lurah',
            $numberlessApplicationWithIssuedLetter->getContent()
        );
        preg_match(
            '/const verificationUrl = (.+);/',
            $numberlessApplicationWithIssuedLetter->getContent(),
            $emptyPreviewMatches
        );
        $emptyPreviewUrl = json_decode($emptyPreviewMatches[1] ?? '', true);
        $this->assertSame(
            '/verifikasi/' . $issuedToken,
            parse_url($emptyPreviewUrl, PHP_URL_PATH)
        );
    }

    public function test_backfill_migration_assigns_unique_tokens_only_to_numbered_rows(): void
    {
        $numbered = $this->permohonan();
        $secondNumbered = $this->permohonan();
        $unnumbered = $this->permohonan();

        $migration = require base_path(
            'database/migrations/2026_11_04_000000_add_verifikasi_token_to_permohonans_table.php'
        );
        $migration->down();

        DB::table('permohonans')
            ->where('id', $numbered->id)
            ->update(['nomor_surat' => '470/0016/KMU/2026']);
        DB::table('permohonans')
            ->where('id', $secondNumbered->id)
            ->update(['nomor_surat' => '470/0021/KMU/2026']);
        DB::table('permohonans')
            ->where('id', $unnumbered->id)
            ->update(['nomor_surat' => null]);

        Str::createRandomStringsUsingSequence([
            str_repeat('a', 24),
            str_repeat('a', 24),
            str_repeat('b', 24),
        ]);

        try {
            $migration->up();
        } finally {
            Str::createRandomStringsNormally();
        }

        $token = DB::table('permohonans')
            ->where('id', $numbered->id)
            ->value('verifikasi_token');
        $secondToken = DB::table('permohonans')
            ->where('id', $secondNumbered->id)
            ->value('verifikasi_token');

        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{24}$/', $token);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{24}$/', $secondToken);
        $this->assertNotSame($token, $secondToken);
        $this->assertNull(DB::table('permohonans')
            ->where('id', $unnumbered->id)
            ->value('verifikasi_token'));
        $this->assertSame(
            1,
            DB::table('permohonans')
                ->whereNotNull('verifikasi_token')
                ->where('verifikasi_token', $token)
                ->count()
        );
    }

    private function permohonan(): Permohonan
    {
        $kelurahan = Kelurahan::create(['nama' => 'Kelurahan Token']);
        $layanan = Layanan::create([
            'nama' => 'Layanan Verifikasi Token',
            'aktif' => true,
            'alur_tte' => 'lurah_saja',
        ]);
        \App\Models\TemplateSurat::create([
            'layanan_id' => $layanan->id,
            'judul' => 'Surat Token',
            'isi_template' => 'Surat untuk {{ nama_lengkap }}',
            'aktif' => true,
        ]);

        return Permohonan::create([
            'layanan_id' => $layanan->id,
            'kelurahan_id' => $kelurahan->id,
            'nama_lengkap' => 'Warga Ringkasan',
            'tanggal_lahir' => '1990-01-01',
            'nik' => 'NIK-RAHASIA-FIXTURE',
            'rt' => '01',
            'rw' => '02',
            'data_surat' => [
                'alamat' => 'ALAMAT-RAHASIA-FIXTURE',
            ],
            'status' => 'selesai',
            'current_stage' => 'selesai',
        ]);
    }
}
