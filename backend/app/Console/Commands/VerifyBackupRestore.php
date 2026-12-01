<?php

namespace App\Console\Commands;

use App\Models\PlatformSetting;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use ZipArchive;

/**
 * Backup restoration test (Stage 3): proves the latest backup can actually be
 * restored. Decrypts + unzips it, imports the SQL dump into a scratch database
 * (OMS_RESTORE_CHECK_DATABASE), compares row counts with the live database and
 * checks the stored files are present. The result is recorded for the
 * System health page. The live database is never touched.
 */
class VerifyBackupRestore extends Command
{
    protected $signature = 'oms:backup-verify-restore
        {--strict : Row counts must match exactly (use right after a backup)}
        {--keep : Keep the restored scratch database for inspection}';

    protected $description = 'Restore the latest backup into a scratch database and verify it';

    public function handle(): int
    {
        $disk = Storage::disk(config('backup.backup.destination.disks')[0] ?? 'backups');
        $zips = collect($disk->allFiles())->filter(fn ($f) => str_ends_with($f, '.zip'))->sortByDesc(fn ($f) => $disk->lastModified($f))->values();

        if ($zips->isEmpty()) {
            return $this->finish(false, 'No backup found. Run `php artisan backup:run` first.');
        }

        $zipPath = $disk->path($zips->first());
        $work = storage_path('app/backup-restore-check');
        File::deleteDirectory($work);
        File::ensureDirectoryExists($work);

        try {
            // 1. Open (and decrypt) the archive.
            $zip = new ZipArchive;
            if ($zip->open($zipPath) !== true) {
                return $this->finish(false, "Cannot open {$zipPath}.");
            }
            if ($password = config('backup.backup.password')) {
                $zip->setPassword($password);
            }
            if (! $zip->extractTo($work)) {
                return $this->finish(false, 'Cannot extract the archive (wrong BACKUP_ARCHIVE_PASSWORD?).');
            }
            $fileCount = $zip->numFiles;
            $zip->close();

            // 2. Find and decompress the database dump.
            $dump = collect(File::allFiles($work))->first(fn ($f) => preg_match('/\.sql(\.gz)?$/', $f->getFilename()));
            if (! $dump) {
                return $this->finish(false, 'The backup contains no database dump.');
            }
            $sqlFile = $dump->getPathname();
            if (str_ends_with($sqlFile, '.gz')) {
                $plain = substr($sqlFile, 0, -3);
                $in = gzopen($sqlFile, 'rb');
                $out = fopen($plain, 'wb');
                while (! gzeof($in)) {
                    fwrite($out, gzread($in, 1 << 20));
                }
                gzclose($in);
                fclose($out);
                $sqlFile = $plain;
            }

            // 3. Import into the scratch database.
            $scratch = (string) config('oms.restore_check_database');
            $live = config('database.connections.mysql');
            $this->resetScratch($scratch);

            $bin = rtrim((string) config('oms.mysql_bin_path'), '/\\');
            $mysql = $bin !== '' ? $bin.DIRECTORY_SEPARATOR.'mysql' : 'mysql';
            $process = new Process([$mysql, '--host='.$live['host'], '--port='.$live['port'], '--user='.$live['username'], '--default-character-set=utf8mb4', $scratch],
                null, ['MYSQL_PWD' => (string) $live['password']], fopen($sqlFile, 'rb'), 900);
            $process->run();
            if (! $process->isSuccessful()) {
                return $this->finish(false, 'Import failed: '.trim($process->getErrorOutput()));
            }

            // 4. Compare every table's row count with the live database.
            config(['database.connections.restore_check' => array_merge($live, ['database' => $scratch])]);
            DB::purge('restore_check');
            $rows = [];
            $problems = [];
            foreach (DB::connection('mysql')->select('SHOW TABLES') as $t) {
                $table = array_values((array) $t)[0];
                $liveCount = DB::connection('mysql')->table($table)->count();
                $restored = DB::connection('restore_check')->getSchemaBuilder()->hasTable($table)
                    ? DB::connection('restore_check')->table($table)->count() : null;
                $rows[] = [$table, $liveCount, $restored ?? 'MISSING'];

                if ($restored === null) {
                    $problems[] = "table {$table} missing";
                } elseif ($this->option('strict') && $restored !== $liveCount && ! in_array($table, ['sessions', 'cache', 'cache_locks', 'activity_logs', 'jobs'], true)) {
                    $problems[] = "{$table}: live {$liveCount}, restored {$restored}";
                }
            }
            $this->table(['Table', 'Live rows', 'Restored rows'], $rows);

            // 5. Files: the archive must contain the stored application files.
            $hasFiles = File::isDirectory($work.'/storage/app');
            if (! $hasFiles) {
                $problems[] = 'storage/app files missing from the archive';
            }

            return $problems === []
                ? $this->finish(true, 'Restore verified: '.basename($zipPath).", {$fileCount} files, ".count($rows).' tables.')
                : $this->finish(false, 'Restore check found problems: '.implode('; ', $problems));
        } finally {
            File::deleteDirectory($work);
            if (! $this->option('keep')) {
                $this->resetScratch((string) config('oms.restore_check_database'));
            }
        }
    }

    /** Drops every table in the scratch database (never the live one). */
    private function resetScratch(string $scratch): void
    {
        if ($scratch === '' || $scratch === config('database.connections.mysql.database')) {
            throw new \RuntimeException('Refusing to use the live database as the restore-check database.');
        }

        config(['database.connections.restore_check' => array_merge(config('database.connections.mysql'), ['database' => $scratch])]);
        DB::purge('restore_check');
        $conn = DB::connection('restore_check');
        $conn->statement('SET FOREIGN_KEY_CHECKS=0');
        foreach ($conn->select('SHOW TABLES') as $t) {
            $conn->statement('DROP TABLE IF EXISTS `'.array_values((array) $t)[0].'`');
        }
        $conn->statement('SET FOREIGN_KEY_CHECKS=1');
    }

    private function finish(bool $ok, string $message): int
    {
        PlatformSetting::put('last_restore_check', json_encode(['ok' => $ok, 'message' => $message, 'at' => now()->toIso8601String()]));
        $ok ? $this->info($message) : $this->error($message);

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
