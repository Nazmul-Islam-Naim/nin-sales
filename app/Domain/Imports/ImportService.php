<?php

namespace App\Domain\Imports;

use App\Models\ImportLog;
use App\Models\User;
use App\Support\AuditAction;
use App\Support\AuditService;
use App\Support\Numeric;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Upload -> preview (saves no business data) -> apply (one transaction through the normal services). Existing records are never changed. */
class ImportService
{
    public const MAX_BYTES = 5 * 1024 * 1024;

    /** In the recommended order of use. */
    public const TYPES = [
        'products' => ProductsImporter::class, 'opening_stock' => OpeningStockImporter::class,
        'retailers' => RetailersImporter::class, 'retailer_due' => RetailerDueImporter::class,
        'suppliers' => SuppliersImporter::class, 'supplier_due' => SupplierDueImporter::class,
    ];

    private const FOLDER = 'imports';

    public function __construct(private SheetReader $reader, private SheetWriter $writer, private AuditService $audit) {}

    /** The importer, after checking that this user may load this kind of data. */
    public function importer(string $type, User $by): Importer
    {
        Gate::forUser($by)->authorize('import.run');
        $class = self::TYPES[$type] ?? throw new ImportException('imports.errors.type');
        $importer = app($class);
        Gate::forUser($by)->authorize($importer->permission());

        return $importer;
    }

    /** @return array<string, Importer> only the types this user may import */
    public function available(User $by): array
    {
        Gate::forUser($by)->authorize('import.run');

        return array_filter(array_map(fn (string $class) => app($class), self::TYPES), fn (Importer $i) => Gate::forUser($by)->allows($i->permission()));
    }

    public function preview(string $type, UploadedFile $file, User $by): ImportPreview
    {
        $importer = $this->importer($type, $by);
        if ($blocked = $importer->blockedBy()) {
            throw new ImportException($blocked);
        }
        $ext = strtolower($file->getClientOriginalExtension());
        if (! in_array($ext, ['xlsx', 'csv'], true)) {
            throw new ImportException('imports.errors.file_type');
        }
        if ($file->getSize() > self::MAX_BYTES) {
            throw new ImportException('imports.errors.file_size');
        }
        $path = self::FOLDER.'/'.Str::random(40).'.'.$ext;
        if (! Storage::disk('local')->put($path, (string) file_get_contents($file->getRealPath()))) {
            throw new ImportException('imports.errors.store_failed');
        }
        $errors = null;
        try {
            $rows = $this->check($importer, $path, $by);
            if ($rows === []) {
                throw new ImportException('imports.errors.no_rows');
            }
            $errors = $this->errorReport($importer, $rows);
            $valid = count(array_filter($rows, fn (RowCheck $r) => $r->ok()));
            $log = ImportLog::create([
                'import_type' => $type, 'file_name' => mb_substr(basename(str_replace('\\', '/', $file->getClientOriginalName())), -150), 'file_path' => $path, 'error_file_path' => $errors,
                'total_rows' => count($rows), 'success_rows' => $valid, 'failed_rows' => count($rows) - $valid, 'status' => 'previewed', 'created_by' => $by->id,
            ]);
        } catch (Throwable $e) {
            Storage::disk('local')->delete(array_filter([$path, $errors]));
            throw $e;
        }

        return new ImportPreview($log, $rows);
    }

    /** Re-reads and re-checks the stored file, then saves every valid row or nothing at all. */
    public function apply(int $logId, User $by): ImportLog
    {
        $type = ImportLog::findOrFail($logId)->import_type;
        $importer = $this->importer($type, $by);
        set_time_limit(600);
        ignore_user_abort(true); // a dropped connection must not decide the outcome; the history shows it
        $newErrors = null;
        $oldErrors = null;
        $claimed = false;
        $row = null;
        try {
            $log = DB::transaction(function () use ($logId, $importer, $by, &$newErrors, &$oldErrors, &$claimed, &$row) {
                $log = ImportLog::lockForUpdate()->findOrFail($logId); // a second click waits here and is then refused
                if ($log->created_by !== $by->id || $log->status !== 'previewed') {
                    throw new ImportException('imports.errors.not_pending');
                }
                $claimed = true;
                $rows = $this->check($importer, (string) $log->file_path, $by);
                $valid = array_filter($rows, fn (RowCheck $r) => $r->ok());
                foreach ($valid as $r) {
                    $row = $r->row;
                    $importer->apply($r->data, $by, $log->id);
                }
                $row = null;
                $oldErrors = $log->error_file_path;
                $newErrors = $this->errorReport($importer, $rows);
                $log->update(['status' => 'completed', 'total_rows' => count($rows), 'success_rows' => count($valid), 'failed_rows' => count($rows) - count($valid), 'error_file_path' => $newErrors]);
                $this->audit->record(AuditAction::IMPORT_COMPLETED, $log, [], [
                    'type' => $log->import_type, 'file' => $log->file_name, 'total' => $log->total_rows, 'success' => $log->success_rows, 'failed' => $log->failed_rows, 'import_log_id' => $log->id,
                ]);

                return $log;
            });
        } catch (Throwable $e) {
            $newErrors && Storage::disk('local')->delete($newErrors);
            if (! $claimed) {
                throw $e;
            }
            ImportLog::whereKey($logId)->update(['status' => 'failed', 'success_rows' => 0]);
            $reason = match (true) {
                $e instanceof ValidationException => collect($e->errors())->flatten()->first(),
                $e instanceof ImportException => __($e->getMessage(), $e->params),
                default => null,
            };
            $reason === null && report($e);
            throw new ImportException($row !== null && $reason !== null ? 'imports.errors.failed_row' : 'imports.errors.failed', ['row' => Numeric::format((string) $row), 'reason' => (string) $reason], $e);
        }
        $oldErrors && Storage::disk('local')->delete($oldErrors);

        return $log;
    }

    /** @param array{type?: string, status?: string} $filters */
    public function history(array $filters, User $by, int $perPage = 50): LengthAwarePaginator
    {
        Gate::forUser($by)->authorize('import.view');

        return ImportLog::with('user')
            ->when($filters['type'] ?? '', fn ($q, $v) => $q->where('import_type', $v))
            ->when($filters['status'] ?? '', fn ($q, $v) => $q->where('status', $v))
            ->orderByDesc('id')->paginate($perPage);
    }

    /** Writes a fresh template with live dropdown values to a temporary file and returns its path. */
    public function template(string $type, User $by): string
    {
        $importer = $this->importer($type, $by);
        $columns = $importer->columns();
        $headers = array_keys($columns);
        $guide = [[__('imports.guide.column'), __('imports.guide.required'), __('imports.guide.note'), __('imports.guide.example')]];
        foreach ($columns as $name => [$required, $example]) {
            $guide[] = [$name, __($required ? 'imports.guide.yes' : 'imports.guide.no'), __('imports.notes.'.$type.'.'.$name), $example];
        }
        $lists = array_filter($importer->lists());
        $used = array_keys($lists);
        $table = [$used];
        for ($i = 0, $n = max([0, ...array_map('count', array_values($lists))]); $i < $n; $i++) {
            $table[] = array_map(fn (string $c) => $lists[$c][$i] ?? '', $used);
        }
        $formulas = [];
        foreach ($used as $i => $c) {
            $l = $this->writer->letter($i);
            $formulas[array_search($c, $headers, true)] = "lists!\$$l\$2:\$$l\$".(count($lists[$c]) + 1);
        }
        ksort($formulas);
        $sheets = [
            ['name' => 'data', 'rows' => [$headers], 'header' => array_map(fn (array $c) => $c[0] ? SheetWriter::REQUIRED : SheetWriter::OPTIONAL, array_values($columns)), 'lists' => $formulas],
            ['name' => 'guide', 'rows' => $guide, 'header' => array_fill(0, 4, SheetWriter::OPTIONAL), 'widths' => [20, 12, 70, 20]],
        ];
        if ($used) {
            $sheets[] = ['name' => 'lists', 'rows' => $table, 'header' => array_fill(0, count($used), SheetWriter::OPTIONAL)];
        }
        $path = (string) tempnam(sys_get_temp_dir(), 'imp');
        $this->writer->write($path, $sheets);

        return $path;
    }

    /** @return list<RowCheck> */
    private function check(Importer $importer, string $path, User $by): array
    {
        $raw = $this->reader->read(Storage::disk('local')->path($path), pathinfo($path, PATHINFO_EXTENSION), array_keys($importer->columns()));
        $importer->prepare($by);

        return array_map(fn (int $n) => $importer->check($n, $raw[$n]), array_keys($raw));
    }

    /**
     * Rejected rows with their reasons; null when every row is fine.
     *
     * @param  list<RowCheck>  $rows
     */
    private function errorReport(Importer $importer, array $rows): ?string
    {
        $bad = array_filter($rows, fn (RowCheck $r) => ! $r->ok());
        if (! $bad) {
            return null;
        }
        $headers = array_keys($importer->columns());
        $sheet = [[__('imports.fields.row'), __('imports.fields.reason'), ...$headers]];
        foreach ($bad as $r) {
            $sheet[] = [$r->row, implode('; ', $r->errors), ...array_map(fn (string $h) => $r->raw[$h], $headers)];
        }
        $path = self::FOLDER.'/'.Str::random(40).'.xlsx';
        Storage::disk('local')->makeDirectory(self::FOLDER);
        $this->writer->write(Storage::disk('local')->path($path), [['name' => 'errors', 'rows' => $sheet, 'header' => array_fill(0, count($sheet[0]), SheetWriter::OPTIONAL), 'widths' => [8, 60]]]);

        return $path;
    }
}
