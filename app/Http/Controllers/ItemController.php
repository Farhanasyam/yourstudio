<?php

namespace App\Http\Controllers;

use App\Models\Barcode;
use App\Models\Item;
use App\Models\ItemStock;
use App\Models\Category;
use App\Models\Supplier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ItemController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $query = Item::with(['category', 'supplier']);
        
        // Search functionality
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%")
                  ->orWhere('sku', 'like', "%{$search}%")
                  ->orWhere('barcode', 'like', "%{$search}%")
                  ->orWhereHas('category', function($categoryQuery) use ($search) {
                      $categoryQuery->where('name', 'like', "%{$search}%");
                  })
                  ->orWhereHas('supplier', function($supplierQuery) use ($search) {
                      $supplierQuery->where('name', 'like', "%{$search}%");
                  })
                  // Supplier it was bought from in Stock In, and extra barcodes
                  ->orWhereHas('stockInDetails.stockIn.supplier', function($supplierQuery) use ($search) {
                      $supplierQuery->where('name', 'like', "%{$search}%");
                  })
                  ->orWhereHas('allBarcodes', function($barcodeQuery) use ($search) {
                      $barcodeQuery->where('barcode_value', 'like', "%{$search}%");
                  });
            });
        }
        
        // Filter by category
        if ($request->filled('category_id')) {
            $query->where('category_id', $request->category_id);
        }
        
        // Filter by supplier: the item's own supplier or any supplier it was bought from in Stock In
        if ($request->filled('supplier_id')) {
            $supplierId = $request->supplier_id;
            $query->where(function ($q) use ($supplierId) {
                $q->where('supplier_id', $supplierId)
                  ->orWhereHas('stockInDetails.stockIn', fn ($s) => $s->where('supplier_id', $supplierId));
            });
        }
        
        // Filter by stock status
        if ($request->filled('stock_status')) {
            switch ($request->stock_status) {
                case 'in_stock':
                    $query->where('stock_quantity', '>', 0);
                    break;
                case 'out_of_stock':
                    $query->where('stock_quantity', '<=', 0);
                    break;
                case 'low_stock':
                    $query->whereRaw('stock_quantity <= minimum_stock');
                    break;
            }
        }
        
        // Filter by price range
        if ($request->filled('price_min')) {
            $query->where('selling_price', '>=', $request->price_min);
        }
        if ($request->filled('price_max')) {
            $query->where('selling_price', '<=', $request->price_max);
        }
        
        // Filter by active status: hanya jika user pilih Active (1) atau Inactive (0). All Status = jangan filter.
        if ($request->filled('is_active')) {
            $query->where('is_active', (int) $request->input('is_active'));
        }
        
        $items = $query->orderBy('name')->paginate(15)->withQueryString();
        
        // Get categories and suppliers for filters
        $categories = Category::orderBy('name')->get();
        $suppliers = Supplier::orderBy('name')->get();
        
        if ($request->ajax()) {
            return response()->json([
                'html' => view('pages.items.partials.table', compact('items'))->render(),
                'pagination' => view('pages.items.partials.pagination-footer', compact('items'))->render(),
            ]);
        }
        
        return view('pages.items.index', compact('items', 'categories', 'suppliers'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $categories = Category::orderBy('name')->get();
        $suppliers = Supplier::orderBy('name')->get();
        return view('pages.items.create', compact('categories', 'suppliers'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $request->merge(['barcode_value' => trim((string) $request->barcode_value)]);
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'sku' => 'nullable|string|max:100|unique:items', // empty: the Item model makes one
            'description' => 'nullable|string',
            'category_id' => 'required|exists:categories,id',
            'supplier_id' => 'nullable|exists:suppliers,id',
            'purchase_price' => 'required|numeric|min:0',
            'selling_price' => 'required|numeric|min:0',
            'stock_quantity' => 'required|integer|min:0',
            'minimum_stock' => 'nullable|integer|min:0',
            'unit' => 'nullable|string|max:50',
            'barcode_value' => ['nullable', 'string', 'max:100', 'regex:/^[\x20-\x7E]+$/', function ($attribute, $value, $fail) {
                if (Barcode::valueTaken($value)) {
                    $fail("Barcode {$value} sudah dipakai barang lain.");
                }
            }],
        ], [
            'barcode_value.regex' => 'Kode barcode hanya boleh huruf, angka dan tanda baca biasa.',
        ]);

        $barcode = $data['barcode_value'] ?? null;
        unset($data['barcode_value']);
        $data['minimum_stock'] ??= 0;
        $data['unit'] ??= 'pcs';

        $item = DB::transaction(function () use ($data, $barcode) {
            $item = Item::create($data);
            $value = $barcode ?: Barcode::generateValue($item->id);
            Barcode::create([
                'item_id' => $item->id,
                'barcode_value' => $value,
                'barcode_type' => Barcode::detectType($value),
                'is_active' => true,
                'created_by' => Auth::id(),
                'is_printed' => false,
            ]);
            return $item;
        });

        if ($request->expectsJson()) { // added from within Stok Masuk
            return response()->json(['item' => ItemStock::pickerItems([], $item->id)->first()], 201);
        }

        // The detail page offers the next step: print the label, or add another item
        return redirect()->route('items.show', $item)->with('success', "{$item->name} sudah ditambahkan dan bisa langsung dijual di kasir.");
    }

    /**
     * Display the specified resource.
     */
    public function show(Item $item)
    {
        $item->load(['category', 'supplier', 'allBarcodes']);
        return view('pages.items.show', compact('item'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Item $item)
    {
        $categories = Category::orderBy('name')->get();
        $suppliers = Supplier::orderBy('name')->get();
        return view('pages.items.edit', compact('item', 'categories', 'suppliers'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Item $item)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'sku' => 'required|string|max:100|unique:items,sku,' . $item->id,
            'description' => 'nullable|string',
            'category_id' => 'required|exists:categories,id',
            'supplier_id' => 'nullable|exists:suppliers,id',
            // Only the owner sees (and so can change) the harga beli here; admins change it via Stok Masuk
            'purchase_price' => Auth::user()->canViewCost() ? 'required|numeric|min:0' : 'nullable',
            'selling_price' => 'required|numeric|min:0',
            'stock_quantity' => 'required|integer', // may be minus already (oversold); checked below
            'original_stock_quantity' => 'nullable|integer',
            'minimum_stock' => 'required|integer|min:0',
            'unit' => 'required|string|max:50',
        ]);

        if ($validator->fails()) {
            return redirect()->back()->withErrors($validator)->withInput();
        }

        $data = $request->except(['stock_quantity', 'original_stock_quantity']);
        if (!Auth::user()->canViewCost()) {
            unset($data['purchase_price']); // ignored for admins (see validation)
        }
        if ($request->has('is_active')) {
            $data['is_active'] = $request->boolean('is_active');
        }

        // The form shows the stock of when it was opened; sales may have happened since. Apply only
        // the change the user typed, to the current stock, so those sales aren't undone.
        // (Without original_stock_quantity, e.g. an old open form, the typed stock is taken as is.)
        $typed = (int) $request->stock_quantity;
        $shown = $request->filled('original_stock_quantity') ? (int) $request->original_stock_quantity : null;

        $error = DB::transaction(function () use ($item, $data, $typed, $shown) {
            $locked = Item::lockForUpdate()->findOrFail($item->id);
            $locked->fill($data);
            $newStock = $shown === null ? $typed : $locked->stock_quantity + ($typed - $shown);
            // Stock that is already minus may stay as it is or go up, only not further down
            if ($newStock < 0 && $newStock < $locked->stock_quantity) {
                return "Stok tidak bisa menjadi {$newStock}: stok sekarang {$locked->stock_quantity}.";
            }
            $locked->stock_quantity = $newStock;
            $locked->stockMovementAs('item_edit', null, 'Stok diubah lewat form Edit Barang')->save();
            return null;
        });

        if ($error) {
            return redirect()->back()->withInput()->with('error', $error);
        }

        return redirect()->route('items.index')->with('success', 'Barang berhasil diperbarui.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Item $item)
    {
        // Foreign keys cascade, so deleting an item with history would silently wipe
        // sales / stock records. Only allow deleting items that were never used.
        // (Also transfers, gudang / online stock and Shopee orders: their records would go or lose the item.)
        $hasHistory = DB::table('transaction_items')->where('item_id', $item->id)->exists()
            || $item->stockInDetails()->exists()
            || $item->stockAdjustments()->exists()
            || DB::table('stock_transfers')->where('item_id', $item->id)->exists()
            || DB::table('location_stock_movements')->where('item_id', $item->id)->exists()
            || DB::table('item_stocks')->where('item_id', $item->id)->where('quantity', '!=', 0)->exists()
            || DB::table('shopee_order_items')->where('item_id', $item->id)->exists();

        if ($hasHistory) {
            return redirect()->route('items.index')
                ->with('error', 'Barang tidak dapat dihapus karena sudah memiliki riwayat transaksi atau stok. Nonaktifkan lewat Edit.');
        }

        $item->delete();

        return redirect()->route('items.index')->with('success', 'Barang berhasil dihapus.');
    }

    /**
     * Show the import form
     */
    public function showImport()
    {
        return view('pages.items.import');
    }

    /**
     * Test import functionality with sample data
     */
    public function testImport()
    {
        try {
            // Create test data
            $testData = [
                ['Test Category', 'Test Product 1', 'Variant A', '10000', 'TEST-001'],
                ['Test Category', 'Test Product 2', 'Variant B', '20000', 'TEST-002'],
            ];
            
            $result = $this->processImportData($testData, 10000);
            
            return response()->json([
                'success' => true,
                'message' => "Test import: {$result['success']} items created, {$result['errors']} errors",
                'data' => $result
            ]);
            
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Test import failed: ' . $e->getMessage()
            ]);
        }
    }

    /**
     * Import items from Excel file
     */
    public function import(Request $request)
    {
        $validator = Validator::make($request->all(), [
            // .xls (Excel 97-2003) is a binary format the built-in parser can't read
            'excel_file' => 'required|file|mimes:xlsx,csv,txt|max:10240', // 10MB max
            'default_purchase_price' => 'required|numeric|min:0',
        ], [
            'excel_file.mimes' => 'Format file harus .xlsx atau .csv. Untuk file .xls, buka di Excel lalu Save As .xlsx.',
        ]);

        if ($validator->fails()) {
            return redirect()->back()->withErrors($validator)->withInput();
        }

        try {
            $file = $request->file('excel_file');
            $fileName = time() . '_' . $file->getClientOriginalName();
            $filePath = $file->storeAs('imports', $fileName, 'public');
            $fullPath = storage_path('app/public/' . $filePath);

            // Parse Excel file based on extension
            $extension = strtolower($file->getClientOriginalExtension());
            if ($extension !== 'xlsx') {
                $data = $this->parseCsv($fullPath);
            } else {
                $data = $this->parseExcel($fullPath);
            }

            if (empty($data)) {
                Storage::disk('public')->delete($filePath);
                return redirect()->back()->with('error', 'Tidak ada data di file. Pastikan ada baris barang di bawah baris judul kolom.');
            }

            // Debug: Log the parsed data count
            \Log::info('Import: Parsed ' . count($data) . ' rows from file: ' . $file->getClientOriginalName());

            $defaultPurchasePrice = $request->input('default_purchase_price', 10000);
            $result = $this->processImportData($data, $defaultPurchasePrice);

            // Clean up uploaded file
            Storage::disk('public')->delete($filePath);

            $done = $result['success'] + $result['updated'] + $result['unchanged'];
            if ($done + $result['errors'] === 0) {
                return redirect()->back()->with('error', 'Tidak ada barang yang diimpor: kolom Kategori atau Nama Produk kosong di semua baris. Periksa urutan kolomnya.');
            }

            $message = "Import selesai: {$result['success']} barang baru, {$result['updated']} harga diperbarui, {$result['unchanged']} sudah ada dan tidak berubah.";
            if ($result['skipped'] > 0) {
                $message .= " {$result['skipped']} baris dilewati karena kategori atau nama kosong.";
            }

            if ($result['errors'] > 0) {
                $message .= " {$result['errors']} baris gagal.";
                if (!empty($result['error_details'])) {
                    $errorDetails = implode("\n", array_slice($result['error_details'], 0, 5)); // Show first 5 errors
                    if (count($result['error_details']) > 5) {
                        $errorDetails .= "\n... dan " . (count($result['error_details']) - 5) . " kesalahan lain";
                    }
                    session()->flash('error_details', $errorDetails);
                }
                return redirect()->route('items.index')->with('warning', $message);
            }

            return redirect()->route('items.index')->with($result['skipped'] > 0 ? 'warning' : 'success', $message);

        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Gagal mengimpor file: ' . $e->getMessage());
        }
    }

    /**
     * Parse CSV file
     */
    private function parseCsv($filePath)
    {
        $data = [];
        if (($handle = fopen($filePath, 'r')) !== FALSE) {
            // Set locale for proper CSV parsing
            setlocale(LC_ALL, 'en_US.UTF-8');
            
            // Excel with Indonesian settings separates columns with ; so take whichever the header uses most
            $firstLine = (string) fgets($handle);
            $delimiter = collect([',', ';', "\t"])->sortByDesc(fn ($char) => substr_count($firstLine, $char))->first();
            rewind($handle);

            fgetcsv($handle, null, $delimiter); // Skip header row
            $rowNumber = 1;
            
            while (($row = fgetcsv($handle, null, $delimiter)) !== FALSE) {
                $rowNumber++;
                
                // Skip empty rows
                if (empty(array_filter($row))) {
                    continue;
                }
                
                // Ensure we have at least 5 columns, pad with empty strings if needed
                while (count($row) < 5) {
                    $row[] = '';
                }
                
                // Clean each cell data
                $cleanRow = [];
                foreach ($row as $cell) {
                    $cleanRow[] = trim(str_replace(['"', "'"], '', $cell));
                }
                
                $data[] = $cleanRow;
            }
            fclose($handle);
        }
        return $data;
    }

    /**
     * Parse Excel file (XLSX/XLS) using built-in PHP functions
     */
    private function parseExcel($filePath)
    {
        $data = [];
        
        // Simple Excel parsing using XMLReader for XLSX files
        if (strtolower(pathinfo($filePath, PATHINFO_EXTENSION)) === 'xlsx') {
            $zip = new \ZipArchive();
            if ($zip->open($filePath) === TRUE) {
                $worksheetData = $zip->getFromName('xl/worksheets/sheet1.xml');
                $sharedStringsData = $zip->getFromName('xl/sharedStrings.xml');
                $zip->close();

                // Parse shared strings
                $sharedStrings = [];
                if ($sharedStringsData) {
                    $xml = simplexml_load_string($sharedStringsData);
                    if ($xml) {
                        foreach ($xml->si as $si) {
                            // Rich-text cells store their text in several <r><t> runs instead of one <t>
                            $text = (string)$si->t;
                            foreach ($si->r as $run) {
                                $text .= (string)$run->t;
                            }
                            $sharedStrings[] = $text;
                        }
                    }
                }

                // Parse worksheet data
                if ($worksheetData) {
                    $xml = simplexml_load_string($worksheetData);
                    if ($xml) {
                        $rows = [];
                        foreach ($xml->sheetData->row as $row) {
                            $rowData = array_fill(0, 5, '');
                            foreach ($row->c as $cell) {
                                $value = '';
                                if ((string)$cell['t'] === 's') {
                                    // Shared string reference
                                    $index = (int)$cell->v;
                                    $value = isset($sharedStrings[$index]) ? $sharedStrings[$index] : '';
                                } elseif ((string)$cell['t'] === 'inlineStr') {
                                    $value = (string)$cell->is->t;
                                } else {
                                    $value = (string)$cell->v;
                                }
                                // Empty cells are omitted from the XML, so place each value by its
                                // column letter (A1, C1, ...) instead of by position
                                $rowData[$this->columnIndex((string)$cell['r'], count($rowData))] = $value;
                            }
                            ksort($rowData);
                            $rows[] = array_values($rowData);
                        }
                        
                        // Skip header row and filter rows with sufficient data
                        for ($i = 1; $i < count($rows); $i++) {
                            if (count($rows[$i]) >= 5) {
                                $data[] = $rows[$i];
                            }
                        }
                    }
                }
            }
        }

        return $data;
    }

    /**
     * Convert a cell reference like "C12" to a zero-based column index (C => 2).
     */
    private function columnIndex(string $cellRef, int $fallback): int
    {
        if (!preg_match('/^([A-Z]+)/', $cellRef, $m)) {
            return $fallback;
        }
        $index = 0;
        foreach (str_split($m[1]) as $char) {
            $index = $index * 26 + (ord($char) - 64);
        }
        return $index - 1;
    }

    /**
     * Process imported data and create items
     */
    private function processImportData($data, $defaultPurchasePrice = 10000)
    {
        $successCount = 0;
        $errorCount = 0;
        $updatedCount = 0;
        $unchangedCount = 0;
        $skippedCount = 0;
        $errors = [];
        // Variants may share one SKU Master in the file; they get -1, -2, ... after it
        $skuRows = array_count_values(array_map(fn ($row) => mb_strtolower(trim($row[4] ?? '')), $data));
        
        foreach ($data as $rowIndex => $row) {
            DB::beginTransaction();
            
            try {
                // Expected columns: Kategori Produk, Nama Produk, Nama Varian, Harga Produk, SKU Master
                $categoryName = trim($row[0] ?? '');
                $productName = trim($row[1] ?? '');
                $variantName = trim($row[2] ?? '');
                $productPrice = trim($row[3] ?? '');
                $skuMaster = trim($row[4] ?? '');

                // Skip empty rows
                if (empty($productName) || empty($categoryName)) {
                    $skippedCount++;
                    DB::rollback();
                    continue;
                }

                // Find or create category
                $category = Category::where('name', $categoryName)->first();
                if (!$category) {
                    // Truncate category name if too long
                    $truncatedName = strlen($categoryName) > 255 ? substr($categoryName, 0, 255) : $categoryName;
                    
                    // Generate unique code for new category
                    $code = $this->generateCategoryCode($categoryName);
                    
                    $category = Category::create([
                        'name' => $truncatedName,
                        'description' => 'Auto-created from import',
                        'code' => $code,
                    ]);
                }

                // Combine product name and variant if variant exists
                $fullName = $productName;
                if (!empty($variantName)) {
                    $fullName .= ' - ' . $variantName;
                }

                // Clean and convert price
                $price = $this->cleanPrice($productPrice);
                
                // Validate price
                if ($price <= 0) {
                    $errors[] = "Row " . ($rowIndex + 2) . ": Invalid price format";
                    $errorCount++;
                    DB::rollback();
                    continue;
                }
                
                // Importing a file again must not create the items twice: only their selling price follows the file
                $existing = $this->findImported($skuMaster, $fullName, $category->id);
                if ($existing) {
                    if ((float) $existing->selling_price === round($price, 2)) {
                        $unchangedCount++;
                    } else {
                        $existing->update(['selling_price' => $price]);
                        $updatedCount++;
                    }
                    DB::commit();
                    continue;
                }
                $sameSku = $skuMaster === '' ? null : Item::where('sku', $skuMaster)->first();
                if ($sameSku && $skuRows[mb_strtolower($skuMaster)] === 1) {
                    $errors[] = "Row " . ($rowIndex + 2) . ": SKU {$skuMaster} sudah dipakai barang \"{$sameSku->name}\"";
                    $errorCount++;
                    DB::rollback();
                    continue;
                }

                // Generate SKU if not provided
                if (empty($skuMaster)) {
                    $skuMaster = 'SKU-' . strtoupper(substr(uniqid(), -8));
                }

                // Check if SKU already exists and make it unique
                $originalSku = $skuMaster;
                $counter = 1;
                while (Item::where('sku', $skuMaster)->exists()) {
                    $skuMaster = $originalSku . '-' . $counter;
                    $counter++;
                }

                // Validate required fields
                if (strlen($fullName) > 255) {
                    $errors[] = "Row " . ($rowIndex + 2) . ": Product name too long";
                    $errorCount++;
                    DB::rollback();
                    continue;
                }

                if (strlen($skuMaster) > 100) {
                    $errors[] = "Row " . ($rowIndex + 2) . ": SKU too long";
                    $errorCount++;
                    DB::rollback();
                    continue;
                }

                // Create item
                $item = Item::create([
                    'name' => $fullName,
                    'sku' => $skuMaster,
                    'description' => !empty($variantName) ? "Variant: {$variantName}" : null,
                    'category_id' => $category->id,
                    'purchase_price' => $defaultPurchasePrice, // Default purchase price dari form
                    'selling_price' => $price,
                    'stock_quantity' => 0,
                    'minimum_stock' => 1,
                    'unit' => 'pcs',
                    'is_active' => true,
                ]);

                if ($item) {
                    $successCount++;
                    DB::commit();
                } else {
                    $errors[] = "Row " . ($rowIndex + 2) . ": Failed to create item";
                    $errorCount++;
                    DB::rollback();
                }

            } catch (\Exception $e) {
                DB::rollback();
                $errors[] = "Row " . ($rowIndex + 2) . ": " . $e->getMessage();
                $errorCount++;
            }
        }

        return [
            'success' => $successCount,
            'updated' => $updatedCount,
            'unchanged' => $unchangedCount,
            'skipped' => $skippedCount,
            'errors' => $errorCount,
            'error_details' => $errors
        ];
    }

    /**
     * The item an earlier import made from this row: same name, and the same SKU (or SKU-1, SKU-2, ...
     * given to variants). Rows without a SKU got a random one, so those match on name and category.
     */
    private function findImported(string $sku, string $name, int $categoryId): ?Item
    {
        $query = Item::where('name', $name)->orderBy('id');
        if ($sku === '') {
            return $query->where('category_id', $categoryId)->first();
        }

        return $query->get()->first(fn ($item) => preg_match('/^' . preg_quote($sku, '/') . '(-\d+)?$/iu', $item->sku));
    }

    /**
     * Clean price string and convert to number
     * Supports Indonesian format: 15.000, 1.500.000, 1.500.000,50
     * Supports English format: 15000, 1500000, 1500000.50
     */
    private function cleanPrice($priceString)
    {
        if (empty($priceString)) {
            return 0;
        }
        
        // Remove currency symbols, spaces, and other non-numeric characters except comma and dot
        $cleanPrice = preg_replace('/[^\d,.]/', '', $priceString);
        
        // Handle Indonesian number format (15.000, 1.500.000, 1.500.000,50)
        if (substr_count($cleanPrice, '.') > 1) {
            // Format: 1.500.000,50 or 1.500.000
            // Remove dots (thousands separator) and convert comma to dot for decimal
            $cleanPrice = str_replace('.', '', $cleanPrice);
            $cleanPrice = str_replace(',', '.', $cleanPrice);
        } elseif (substr_count($cleanPrice, '.') === 1 && substr_count($cleanPrice, ',') === 1) {
            // The last separator is the decimal one: 1.500,50 (Indonesian) or 1,500.50 (English)
            if (strpos($cleanPrice, ',') > strpos($cleanPrice, '.')) {
                $cleanPrice = str_replace(',', '.', str_replace('.', '', $cleanPrice));
            } else {
                $cleanPrice = str_replace(',', '', $cleanPrice);
            }
        } elseif (substr_count($cleanPrice, '.') === 1 && substr_count($cleanPrice, ',') === 0) {
            // Format: 15000.50 or 15.000 (need to check if it's decimal or thousands separator)
            $parts = explode('.', $cleanPrice);
            if (strlen($parts[1]) <= 2) {
                // Likely decimal format (15000.50)
                // Keep as is
            } else {
                // Likely thousands separator format (15.000)
                $cleanPrice = str_replace('.', '', $cleanPrice);
            }
        } elseif (substr_count($cleanPrice, ',') > 1) {
            // English format with comma as thousands separator (1,500,000)
            $cleanPrice = str_replace(',', '', $cleanPrice);
        } elseif (substr_count($cleanPrice, ',') === 1 && substr_count($cleanPrice, '.') === 0) {
            // 15,000 (thousands, English Excel) or 15000,50 (decimal)
            $cleanPrice = preg_match('/,\d{3}$/', $cleanPrice)
                ? str_replace(',', '', $cleanPrice)
                : str_replace(',', '.', $cleanPrice);
        }
        
        return (float) $cleanPrice;
    }

    /**
     * Test cleanPrice function with different formats
     */
    public function testCleanPrice()
    {
        $testCases = [
            '15.000' => 15000,
            '1.500.000' => 1500000,
            '1.500.000,50' => 1500000.50,
            '15000' => 15000,
            '1500000' => 1500000,
            '15000.50' => 15000.50,
            '15,000' => 15000,
            '1,500,000' => 1500000,
            '15000,50' => 15000.50,
            'Rp 15.000' => 15000,
            'Rp 1.500.000' => 1500000,
            '15.000 rupiah' => 15000,
        ];

        $results = [];
        foreach ($testCases as $input => $expected) {
            $actual = $this->cleanPrice($input);
            $results[] = [
                'input' => $input,
                'expected' => $expected,
                'actual' => $actual,
                'correct' => $actual == $expected
            ];
        }

        return response()->json([
            'success' => true,
            'test_results' => $results
        ]);
    }

    /**
     * Generate unique code for category
     */
    private function generateCategoryCode($categoryName)
    {
        // Remove non-alphabetic characters and get first letters of words
        $words = explode(' ', $categoryName);
        $code = '';
        
        foreach ($words as $word) {
            $cleanWord = preg_replace('/[^A-Za-z]/', '', $word);
            if (!empty($cleanWord)) {
                $code .= strtoupper(substr($cleanWord, 0, 1));
            }
        }
        
        // If code is less than 3 characters, pad with first letters
        if (strlen($code) < 3) {
            $cleanName = preg_replace('/[^A-Za-z]/', '', $categoryName);
            $code = strtoupper(substr($cleanName, 0, 3));
        }
        
        // If still less than 3, pad with 'X'
        $code = str_pad($code, 3, 'X');
        
        // Add random number to make it unique
        $baseCode = substr($code, 0, 3);
        $finalCode = $baseCode . rand(10, 99);
        
        // Ensure uniqueness
        while (Category::where('code', $finalCode)->exists()) {
            $finalCode = $baseCode . rand(10, 99);
        }
        
        return $finalCode;
    }
}