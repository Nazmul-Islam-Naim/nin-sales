<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;

class HealthController extends Controller
{
    public function __invoke()
    {
        try {
            DB::select('select 1');
            $db = true;
        } catch (\Throwable) {
            $db = false;
        }

        $storage = is_writable(storage_path());
        $files = glob(storage_path('backups/*')) ?: [];
        $last = $files ? date('c', max(array_map('filemtime', $files))) : null;
        $ok = $db && $storage;

        return response()->json([
            'status' => $ok ? 'ok' : 'fail',
            'app' => true,
            'db' => $db,
            'storage' => $storage,
            'last_backup_at' => $last,
        ], $ok ? 200 : 503);
    }
}
