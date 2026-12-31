<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;
use ZipArchive;

class BackupRun extends Command
{
    protected $signature = 'backup:run';

    protected $description = 'DB dump + zip of uploads and receipts into storage/backups, keep 7 days';

    public function handle(): int
    {
        try {
            $dir = storage_path('backups');
            @mkdir($dir, 0775, true);
            $stamp = date('Ymd-His');
            $sql = "$dir/db-$stamp.sql";

            $this->dump($sql);
            $this->zipUploads("$dir/uploads-$stamp.zip");

            foreach (glob("$dir/*") ?: [] as $f) {
                if (is_file($f) && filemtime($f) < strtotime('-7 days')) {
                    unlink($f);
                }
            }
            Cache::forget('backup.failed');
            Log::info("backup:run ok $stamp");
            $this->info("Backup written to $dir");

            return self::SUCCESS;
        } catch (\Throwable $e) {
            Cache::forever('backup.failed', true);
            Log::error('backup:run failed: '.$e->getMessage());
            $this->error('Backup failed: '.$e->getMessage());

            return self::FAILURE;
        }
    }

    private function dump(string $file): void
    {
        $c = config('database.connections.'.config('database.default'));
        if (($c['driver'] ?? '') === 'mysql' && $this->hasMysqldump()) {
            $p = new Process(['mysqldump', '-h', $c['host'], '-P', (string) $c['port'], '-u', $c['username'],
                '--result-file='.$file, $c['database']], null, ['MYSQL_PWD' => (string) $c['password']]);
            $p->run();
            if ($p->isSuccessful()) {
                return;
            }
            Log::warning('mysqldump failed, using PHP fallback: '.$p->getErrorOutput());
        }
        $this->phpDump($file);
    }

    private function hasMysqldump(): bool
    {
        $p = new Process(['mysqldump', '--version']);
        try {
            $p->run();
        } catch (\Throwable) {
            return false;
        }

        return $p->isSuccessful();
    }

    // ponytail: data-only INSERT export (no schema), restore via migrations + import
    private function phpDump(string $file): void
    {
        $pdo = DB::connection()->getPdo();
        $h = fopen($file, 'w');
        foreach (DB::connection()->getSchemaBuilder()->getTableListing() as $t) {
            $name = last(explode('.', $t));
            fwrite($h, "-- table $name\n");
            foreach (DB::table($name)->cursor() as $row) {
                $vals = array_map(fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), (array) $row);
                fwrite($h, "INSERT INTO `$name` VALUES (".implode(',', $vals).");\n");
            }
        }
        fclose($h);
    }

    private function zipUploads(string $file): void
    {
        $zip = new ZipArchive;
        if ($zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('cannot create zip');
        }
        $zip->addEmptyDir('uploads'); // ensures a zip is written even when empty
        // Public uploads and the private expense receipts. Other private files (Livewire temp uploads) stay out.
        foreach (['uploads' => storage_path('app/uploads'), 'receipts' => storage_path('app/private/receipts')] as $folder => $src) {
            if (! is_dir($src)) {
                continue;
            }
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS)) as $f) {
                $zip->addFile($f->getPathname(), $folder.'/'.str_replace('\\', '/', substr($f->getPathname(), strlen($src) + 1)));
            }
        }
        $zip->close();
    }
}
