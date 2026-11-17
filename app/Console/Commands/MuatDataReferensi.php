<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use JsonException;

class MuatDataReferensi extends Command
{
    private const TABLES = [
        'kelurahans',
        'layanans',
        'persyaratans',
        'template_surats',
    ];

    protected $signature = 'kmu:muat-data-referensi
                            {--directory= : Direktori berisi file JSON referensi}';

    protected $description = 'Muat data referensi JSON satu kali ke database kosong.';

    public function handle(): int
    {
        if ($this->hasExistingReferenceData()) {
            $this->error('Data referensi tidak dimuat: keempat tabel harus kosong.');

            return self::FAILURE;
        }

        try {
            $rows = $this->readReferenceFiles();
        } catch (InvalidArgumentException|JsonException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $imported = DB::transaction(function () use ($rows): bool {
            if ($this->hasExistingReferenceData()) {
                return false;
            }

            foreach (self::TABLES as $table) {
                foreach ($rows[$table] as $row) {
                    DB::table($table)->insert($row);
                }
            }

            return true;
        });

        if (! $imported) {
            $this->error('Data referensi tidak dimuat: keempat tabel harus kosong.');

            return self::FAILURE;
        }

        foreach (self::TABLES as $table) {
            $this->line($table.': '.count($rows[$table]).' baris');
        }

        $this->info('Data referensi berhasil dimuat.');

        return self::SUCCESS;
    }

    private function hasExistingReferenceData(): bool
    {
        foreach (self::TABLES as $table) {
            if (DB::table($table)->exists()) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    private function readReferenceFiles(): array
    {
        $directory = $this->option('directory') ?: database_path('reference');
        $rows = [];

        foreach (self::TABLES as $table) {
            $path = rtrim($directory, DIRECTORY_SEPARATOR)
                .DIRECTORY_SEPARATOR
                .$table
                .'.json';

            if (! is_file($path) || (! is_readable($path) && @fopen($path, 'r') === false)) {
                throw new InvalidArgumentException("File referensi tidak ditemukan atau tidak dapat dibaca: {$path}");
            }

            $contents = file_get_contents($path);

            if ($contents === false) {
                throw new InvalidArgumentException("File referensi tidak dapat dibaca: {$path}");
            }

            $decoded = json_decode(
                $contents,
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            if (! is_array($decoded) || ! array_is_list($decoded)) {
                throw new InvalidArgumentException("Format file referensi harus berupa array JSON: {$path}");
            }

            $allowedColumns = Schema::getColumnListing($table);

            foreach ($decoded as $index => $row) {
                if (! is_array($row) || array_is_list($row) || ! isset($row['id']) || ! is_int($row['id']) || $row['id'] < 1) {
                    throw new InvalidArgumentException('Baris '.($index + 1)." tidak valid pada {$path}.");
                }

                if (array_diff(array_keys($row), $allowedColumns) !== []) {
                    throw new InvalidArgumentException('Kolom tidak dikenal pada baris '.($index + 1)." di {$path}.");
                }

                foreach ($row as $value) {
                    if (! is_scalar($value) && $value !== null) {
                        throw new InvalidArgumentException('Nilai kolom tidak valid pada baris '.($index + 1)." di {$path}.");
                    }
                }
            }

            $rows[$table] = $decoded;
        }

        return $rows;
    }
}
