<?php

namespace App\Http\Controllers;

use App\Domain\Imports\ImportException;
use App\Domain\Imports\ImportService;
use App\Models\ImportLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The only way out for import files; they live on the private disk. */
class ImportFileController extends Controller
{
    public function template(Request $request, string $type, ImportService $imports): BinaryFileResponse
    {
        try {
            $path = $imports->template($type, $request->user());
        } catch (ImportException) {
            abort(404);
        }

        return response()->download($path, $type.'.xlsx')->deleteFileAfterSend();
    }

    public function errors(ImportLog $import): StreamedResponse
    {
        Gate::authorize('import.view');
        $disk = Storage::disk('local');
        abort_unless($import->error_file_path && $disk->exists($import->error_file_path), 404);

        return $disk->download($import->error_file_path, 'import-'.$import->id.'-errors.xlsx');
    }
}
