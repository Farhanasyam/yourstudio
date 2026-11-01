<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Barcode;
use App\Models\Item;
use App\Services\SqlImport;
use App\Services\SqlImportException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Import an .sql file of item data (Super Admin), e.g. the price list in database/sql.
 * See SqlImport for what a file may do.
 */
class SqlImportController extends Controller
{
    public function index()
    {
        return view('pages.sql-import.index', [
            'files' => $this->bundledFiles(),
            'tables' => SqlImport::TABLES,
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'sql_file' => 'required|file|max:2048',
            'dry_run' => 'nullable|boolean',
        ], [
            'sql_file.required' => 'Pilih file .sql yang akan diimpor.',
            'sql_file.max' => 'File terlalu besar (maksimal 2 MB).',
        ]);

        $file = $request->file('sql_file');
        if (!in_array(strtolower($file->getClientOriginalExtension()), ['sql', 'txt'], true)) {
            return back()->with('error', 'File harus berakhiran .sql');
        }
        $name = $file->getClientOriginalName();
        $dryRun = $request->boolean('dry_run');

        $before = $dryRun ? null : $this->itemSnapshot();

        try {
            $result = SqlImport::run((string) file_get_contents($file->getRealPath()), $dryRun);
        } catch (SqlImportException $e) {
            return back()->with('error', "Tidak ada yang diubah. {$e->getMessage()}")
                ->with('import_statement', $e->statement ? mb_substr($e->statement, 0, 500) : null);
        }

        $barcodes = $dryRun ? 0 : $this->giveBarcodes();
        if (!$dryRun) {
            AuditLog::record('sql_import', "Import SQL {$name}: {$result['statements']} perintah", null, null, $result['changes']);
            $this->auditItemChanges($before, $name);
        }

        return redirect()->route('sql-import.index')
            ->with('success', $dryRun
                ? "Uji coba {$name} berhasil: semua perintah bisa dijalankan. Belum ada yang disimpan."
                : "{$name} berhasil diimpor.")
            ->with('import_result', $result + ['file' => $name, 'dry_run' => $dryRun, 'barcodes' => $barcodes]);
    }

    /** Download one of the SQL files that come with the app (database/sql) */
    public function download(string $file)
    {
        $path = $this->bundledFiles()[$file] ?? abort(404);
        return response()->download($path, $file, ['Content-Type' => 'application/sql']);
    }

    /** Item fields an import may change, as they are now: [id => [field => value]] */
    private function itemSnapshot(): array
    {
        return DB::table('items')
            ->get(['id', 'name', 'sku', 'category_id', 'supplier_id', 'purchase_price', 'selling_price', 'minimum_stock', 'unit', 'is_active', 'description', 'barcode'])
            ->mapWithKeys(fn ($row) => [$row->id => array_diff_key((array) $row, ['id' => 0])])
            ->all();
    }

    /**
     * SQL changes the rows directly, so the items' own audit entries aren't written:
     * write one per item added or changed, like editing it on the Items page would.
     */
    private function auditItemChanges(array $before, string $file): void
    {
        $after = $this->itemSnapshot();
        $items = Item::whereIn('id', array_keys($after))->get()->keyBy('id');

        foreach ($after as $id => $now) {
            $was = $before[$id] ?? null;
            if ($was === null) {
                AuditLog::record('created', "Ditambah lewat Import SQL {$file}", $items[$id], null, $now);
                continue;
            }
            $changed = array_keys(array_filter($now, fn ($value, $key) => (string) $value !== (string) $was[$key], ARRAY_FILTER_USE_BOTH));
            if ($changed) {
                AuditLog::record('updated', "Diubah lewat Import SQL {$file}", $items[$id],
                    array_intersect_key($was, array_flip($changed)), array_intersect_key($now, array_flip($changed)));
            }
        }
    }

    /** Items added by the import get an in-store EAN-13, like "Buat Barcode" on the Barcode page */
    private function giveBarcodes(): int
    {
        $ids = Item::hasBarcode(false)->pluck('id');
        foreach ($ids as $id) {
            Barcode::create([
                'item_id' => $id,
                'barcode_value' => Barcode::generateValue($id),
                'barcode_type' => 'EAN13',
                'is_active' => true,
                'created_by' => Auth::id(),
                'is_printed' => false,
            ]);
        }
        return $ids->count();
    }

    /** @return array<string, string> file name => path */
    private function bundledFiles(): array
    {
        $files = [];
        foreach (glob(database_path('sql/*.sql')) ?: [] as $path) {
            $files[basename($path)] = $path;
        }
        return $files;
    }
}
