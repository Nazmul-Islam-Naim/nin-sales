<?php

namespace App\Domain\Settings;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

class BackupService
{
    private const NAME = '/^(db|uploads)-(\d{8}-\d{6})\.(sql|zip)$/';

    /**
     * Last 7 days, newest first. A backup is db-STAMP.sql plus uploads-STAMP.zip, written in that order,
     * so a stamp missing either file is a half-written backup and is not listed.
     *
     * @return list<array{name:string,type:string,size:int,time:int}>
     */
    public function list(): array
    {
        $dir = storage_path('backups');
        $found = [];
        foreach (is_dir($dir) ? (scandir($dir) ?: []) : [] as $name) {
            if (preg_match(self::NAME, $name, $m) && is_file("$dir/$name") && filemtime("$dir/$name") >= strtotime('-7 days')) {
                $found[$m[2]][] = ['name' => $name, 'type' => $m[1] === 'db' ? 'db' : 'uploads', 'size' => (int) filesize("$dir/$name"), 'time' => (int) filemtime("$dir/$name")];
            }
        }
        $out = [];
        foreach ($found as $files) {
            count($files) === 2 && array_push($out, ...$files);
        }
        usort($out, fn ($a, $b) => [$b['time'], $b['name']] <=> [$a['time'], $a['name']]);

        return $out;
    }

    /** @return array{ok:bool,message:string} */
    public function run(): array
    {
        @set_time_limit(300);
        $before = $this->files();
        try {
            $ok = Artisan::call('backup:run') === 0;
            $message = trim(Artisan::output());
        } catch (Throwable $e) {
            $ok = false;
            $message = $e->getMessage();
        }
        if (! $ok) {
            foreach (array_diff($this->files(), $before) as $f) { // remove what this failed run left behind
                @unlink($f);
            }
        }

        return ['ok' => $ok, 'message' => $message];
    }

    /** Only a name from list() resolves; anything else (traversal, half-written, unknown) is 404. */
    public function path(string $name): string
    {
        foreach ($this->list() as $f) {
            if ($f['name'] === $name) {
                return storage_path("backups/$name");
            }
        }
        throw new NotFoundHttpException;
    }

    public function lastFailed(): bool
    {
        return (bool) Cache::get('backup.failed', false);
    }

    /** @return list<string> */
    private function files(): array
    {
        return glob(storage_path('backups').'/*') ?: [];
    }
}
