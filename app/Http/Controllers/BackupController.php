<?php

namespace App\Http\Controllers;

use App\Domain\Settings\BackupService;
use App\Support\AuditAction;
use App\Support\AuditService;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BackupController extends Controller
{
    public function download(BackupService $backups, AuditService $audit, string $name): BinaryFileResponse
    {
        $path = $backups->path($name); // 404 for anything not listed

        DB::transaction(fn () => $audit->record(AuditAction::BACKUP_DOWNLOADED, null, [], ['name' => $name, 'size' => filesize($path)]));

        return response()->download($path, $name);
    }
}
