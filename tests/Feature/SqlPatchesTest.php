<?php

namespace Tests\Feature;

use PDO;
use Tests\TestCase;

class SqlPatchesTest extends TestCase
{
    public function test_template_patch_updates_only_the_old_text_and_is_idempotent(): void
    {
        $database = $this->createSqliteDatabase();
        $patch = file_get_contents(base_path('database/patches/2026-11-template-layanan7.sql'));
        $reference = json_decode(
            file_get_contents(base_path('database/reference/template_surats.json')),
            true,
            flags: JSON_THROW_ON_ERROR
        );
        $templates = array_values(array_filter(
            $reference,
            static fn (array $template): bool => $template['layanan_id'] === 7
        ));

        $this->assertCount(1, $templates);
        $expectedText = $this->legacyTemplateText($templates[0]['isi_template']);
        $oldText = $this->extractOldTemplateText($patch);

        $insert = $database->prepare(
            'INSERT INTO template_surats (id, layanan_id, judul, isi_template)
             VALUES (7, 7, :judul, :isi_template)'
        );
        $insert->execute([
            'judul' => $templates[0]['judul'],
            'isi_template' => $oldText,
        ]);

        $database->exec($patch);
        $this->assertSame($expectedText, $this->templateText($database));

        $database->exec($patch);
        $this->assertSame($expectedText, $this->templateText($database));

        $differentText = 'Template yang telah diubah di database';
        $update = $database->prepare(
            'UPDATE template_surats SET isi_template = :isi_template WHERE layanan_id = 7'
        );
        $update->execute(['isi_template' => $differentText]);

        $database->exec($patch);
        $this->assertSame($differentText, $this->templateText($database));
    }

    public function test_registration_patch_updates_six_templates_and_is_idempotent_after_service_seven_patch(): void
    {
        $database = $this->createSqliteDatabase();
        $templates = $this->targetTemplates();
        $this->insertTemplates($database, $templates);

        $database->exec(file_get_contents(base_path('database/patches/2026-11-template-layanan7.sql')));
        $beforePatch = (int) $database->query('SELECT total_changes()')->fetchColumn();
        $patch = file_get_contents(base_path('database/patches/2026-12-patch-nomor-registrasi.sql'));
        $database->exec($patch);

        $this->assertSame(
            6,
            (int) $database->query('SELECT total_changes()')->fetchColumn() - $beforePatch
        );

        foreach ($templates as $template) {
            $expectedText = str_replace(
                'Tanggal : {{ tanggal }}',
                "Tanggal : {{ tanggal }}\nNo. Registrasi Kelurahan : {{ nomor_registrasi_kelurahan }}\nTanggal Registrasi : {{ tanggal_registrasi_kelurahan }}",
                $this->legacyTemplateText($template['isi_template']),
                $replacementCount
            );
            $this->assertSame(1, $replacementCount);

            $statement = $database->prepare(
                'SELECT isi_template FROM template_surats WHERE layanan_id = :layanan_id'
            );
            $statement->execute(['layanan_id' => $template['layanan_id']]);
            $this->assertSame($expectedText, $statement->fetchColumn());
        }

        $beforeSecondPatch = (int) $database->query('SELECT total_changes()')->fetchColumn();
        $database->exec($patch);
        $this->assertSame(
            0,
            (int) $database->query('SELECT total_changes()')->fetchColumn() - $beforeSecondPatch
        );
    }

    public function test_registration_patch_leaves_modified_template_text_unchanged(): void
    {
        $database = $this->createSqliteDatabase();
        $templates = $this->targetTemplates();
        $this->insertTemplates($database, $templates);
        $database->exec(file_get_contents(base_path('database/patches/2026-11-template-layanan7.sql')));

        $modifiedText = str_replace(
            'Nomor : {{ nomor_surat }}',
            'Nomor Surat : {{ nomor_surat }}',
            $this->legacyTemplateText($templates[5]['isi_template'])
        );
        $update = $database->prepare(
            'UPDATE template_surats SET isi_template = :isi_template WHERE layanan_id = 11'
        );
        $update->execute(['isi_template' => $modifiedText]);

        $beforePatch = (int) $database->query('SELECT total_changes()')->fetchColumn();
        $database->exec(file_get_contents(base_path('database/patches/2026-12-patch-nomor-registrasi.sql')));

        $this->assertSame(
            5,
            (int) $database->query('SELECT total_changes()')->fetchColumn() - $beforePatch
        );
        $statement = $database->prepare(
            'SELECT isi_template FROM template_surats WHERE layanan_id = 11'
        );
        $statement->execute();
        $this->assertSame($modifiedText, $statement->fetchColumn());
    }

    public function test_slot_patch_is_idempotent_and_enables_signature_for_requirement_113(): void
    {
        $database = $this->createSqliteDatabase();
        $database->exec(
            "INSERT INTO persyaratans (id, layanan_id, nama, butuh_ttd_warga)
             VALUES (113, 7, 'Persyaratan awal', 0)"
        );
        $patch = file_get_contents(base_path('database/patches/2026-11-slot-ttd.sql'));

        $database->exec($patch);
        $database->exec($patch);

        $count = $database->prepare(
            'SELECT COUNT(*) FROM persyaratans
             WHERE layanan_id = :layanan_id
               AND nama = :nama'
        );

        foreach ([2, 10, 14] as $layananId) {
            $count->execute([
                'layanan_id' => $layananId,
                'nama' => 'Surat bertanda tangan dan bermaterai (hasil scan)',
            ]);
            $this->assertSame(1, (int) $count->fetchColumn());
        }

        $signatureFlag = $database->query(
            'SELECT butuh_ttd_warga FROM persyaratans WHERE id = 113 AND layanan_id = 7'
        )->fetchColumn();
        $this->assertSame(1, (int) $signatureFlag);
    }

    public function test_sql_patch_files_do_not_contain_carriage_returns(): void
    {
        foreach ([
            '2026-11-template-layanan7.sql',
            '2026-11-slot-ttd.sql',
            '2026-12-patch-nomor-registrasi.sql',
        ] as $filename) {
            $contents = file_get_contents(base_path('database/patches/' . $filename));

            $this->assertStringNotContainsString("\r", $contents, $filename);
        }
    }

    private function createSqliteDatabase(): PDO
    {
        $database = new PDO('sqlite::memory:');
        $database->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $database->exec(
            'CREATE TABLE persyaratans (
                id INTEGER PRIMARY KEY,
                layanan_id INTEGER NOT NULL,
                nama TEXT NOT NULL,
                wajib INTEGER NOT NULL DEFAULT 1,
                created_at TEXT,
                updated_at TEXT,
                tipe_file TEXT,
                maks_size INTEGER,
                butuh_ttd_warga INTEGER NOT NULL DEFAULT 0,
                jumlah_file INTEGER NOT NULL DEFAULT 1,
                multiple INTEGER NOT NULL DEFAULT 0,
                aktif INTEGER NOT NULL DEFAULT 1
            );
            CREATE TABLE template_surats (
                id INTEGER PRIMARY KEY,
                layanan_id INTEGER NOT NULL,
                judul TEXT NOT NULL,
                isi_template TEXT NOT NULL,
                aktif INTEGER NOT NULL DEFAULT 1,
                created_at TEXT,
                updated_at TEXT
            )'
        );

        return $database;
    }

    private function targetTemplates(): array
    {
        $reference = json_decode(
            file_get_contents(base_path('database/reference/template_surats.json')),
            true,
            flags: JSON_THROW_ON_ERROR
        );

        return array_values(array_filter(
            $reference,
            static fn (array $template): bool => in_array(
                $template['layanan_id'],
                [1, 4, 5, 6, 7, 11],
                true
            )
        ));
    }

    private function insertTemplates(PDO $database, array $templates): void
    {
        $insert = $database->prepare(
            'INSERT INTO template_surats (id, layanan_id, judul, isi_template)
             VALUES (:id, :layanan_id, :judul, :isi_template)'
        );

        foreach ($templates as $template) {
            $insert->execute([
                'id' => $template['id'],
                'layanan_id' => $template['layanan_id'],
                'judul' => $template['judul'],
                'isi_template' => $this->legacyTemplateText($template['isi_template']),
            ]);
        }
    }

    private function legacyTemplateText(string $template): string
    {
        return str_replace(
            "\nNo. Registrasi Kelurahan : {{ nomor_registrasi_kelurahan }}\nTanggal Registrasi : {{ tanggal_registrasi_kelurahan }}",
            '',
            $template
        );
    }

    private function extractOldTemplateText(string $patch): string
    {
        $matched = preg_match("/AND isi_template = '([^']*)';\\s*$/sD", $patch, $matches);

        $this->assertSame(1, $matched, 'The template patch must contain its old template text.');

        return $matches[1];
    }

    private function templateText(PDO $database): string
    {
        return (string) $database->query(
            'SELECT isi_template FROM template_surats WHERE layanan_id = 7'
        )->fetchColumn();
    }
}
