<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ImportBatch;
use App\Services\Importer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ImportController extends Controller
{
    public function __construct(private Importer $importer) {}

    public function index(): JsonResponse
    {
        return response()->json(['types' => Importer::COLUMNS, 'data' => ImportBatch::with('user:id,name')->latest('id')->limit(50)->get()->map(fn ($b) => [
            'id' => $b->id, 'type' => $b->type, 'filename' => $b->filename, 'status' => $b->status, 'by' => $b->user?->name, 'created_at' => $b->created_at, 'total' => $b->total_rows, 'errors' => $b->error_rows,
            'duplicates' => $b->duplicate_rows, 'created' => count($b->created_records ?? []), 'updated' => count($b->updated_records ?? []), 'problems' => $b->errors,
        ])]);
    }

    public function preview(Request $r): JsonResponse
    {
        $d = $r->validate(['type' => 'required|in:'.implode(',', array_keys(Importer::COLUMNS)), 'file' => 'required|file|max:10240|extensions:csv,xlsx']);
        $x = $this->importer->preview($d['type'], $r->file('file'), $r->user()->id);
        $b = $x['batch'];

        return response()->json(['id' => $b->id, 'total' => $b->total_rows, 'valid' => $b->valid_rows, 'duplicates' => $b->duplicate_rows, 'errors' => $b->error_rows, 'problems' => $b->errors, 'columns' => $x['columns'], 'sample' => $x['sample']], 201);
    }

    public function commit(Request $r, ImportBatch $batch): JsonResponse
    {
        $d = $r->validate(['duplicates' => 'required|in:skip,update']);
        $b = $this->importer->commit($batch, $d['duplicates']);

        return response()->json(['created' => count($b->created_records), 'updated' => count($b->updated_records), 'errors' => $b->error_rows]);
    }

    public function rollback(ImportBatch $batch): JsonResponse
    {
        $this->importer->rollback($batch);

        return response()->json(['ok' => true]);
    }

    public function export(Request $r, string $type): BinaryFileResponse
    {
        abort_unless(isset(Importer::COLUMNS[$type]), 404);
        $format = $r->input('format') === 'xlsx' ? 'xlsx' : 'csv';

        return response()->download($this->importer->export($type, $format), "$type-".now()->format('Y-m-d').".$format")->deleteFileAfterSend();
    }
}
