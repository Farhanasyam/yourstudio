<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    @php
        use App\Models\Report;
        use Carbon\Carbon;

        $storeName = $store['store_name'] ?? 'YOUR STUDIO';
        $storeAddress = $store['store_address'] ?? '';
        $storePhone = $store['store_phone'] ?? '';
        $storeInstagram = $store['store_instagram'] ?? '';

        $data = $report->data ?? [];
        $summary = $data['summary'] ?? [];
        $rows = collect($data['data'] ?? [])->map(fn ($row) => (array) $row)->values();
        $generatedAt = $report->generated_at->copy()->setTimezone('Asia/Jakarta')->locale('id');
        $docNumber = 'LAP/' . $generatedAt->format('Ymd') . '/' . str_pad($report->id, 5, '0', STR_PAD_LEFT);
        $isSales = in_array($report->type, Report::periodTypes());

        $period = $data['period'] ?? null;
        $periodLabel = null;
        if ($period) {
            $periodLabel = $period['label'] ?? (Carbon::parse($period['start_date'])->locale('id')->translatedFormat('j M Y') . ' - ' . Carbon::parse($period['end_date'])->locale('id')->translatedFormat('j M Y'));
        }

        // Guess a format from the key, for values without a configured format (older reports)
        $guess = function (string $key) {
            if (str_contains($key, 'margin')) return 'percent';
            foreach (['revenue', 'sales', 'cost', 'profit', 'price', 'discount', 'value', 'amount', 'average_transaction', 'subtotal'] as $w) {
                if (str_contains($key, $w)) return 'money';
            }
            foreach (['quantity', 'count', 'stock', 'sold', 'items', 'categories', 'cashiers'] as $w) {
                if (str_contains($key, $w)) return 'number';
            }
            return $key === 'date' ? 'day' : 'text';
        };
        $fmt = function ($value, string $format) {
            if ($value === null || $value === '') return '-';
            if (is_array($value)) return $value['name'] ?? json_encode($value);
            return match ($format) {
                'money' => 'Rp ' . number_format((float) $value, 0, ',', '.'),
                'number' => number_format((float) $value, 0, ',', '.'),
                'percent' => number_format((float) $value, 1, ',', '.') . '%',
                'day' => Carbon::parse($value)->locale('id')->translatedFormat('D, d M Y'),
                default => (string) $value,
            };
        };

        // Detail table columns: the configured ones present in the data, else every key of the first row
        $firstRow = $rows->first() ?? [];
        $columns = array_intersect_key(Report::columnsFor($report->type), $firstRow);
        if (!$columns && $firstRow) {
            foreach (array_keys($firstRow) as $key) {
                if (in_array($key, ['id', 'item_id', 'category_id', 'cashier_id', 'description', 'month', 'year'])) continue;
                $columns[$key] = [ucwords(str_replace('_', ' ', $key)), $guess($key), in_array($guess($key), ['money', 'number'])];
            }
        }
        $landscape = count($columns) > 7;

        // Summary: scalar values become tiles, the first four big ones up front
        $labels = Report::summaryLabels();
        $tiles = collect($summary)->reject(fn ($v, $k) => is_array($v) || $v === null || $k === 'error')
            ->map(fn ($v, $k) => [
                'label' => $labels[$k][0] ?? ucwords(str_replace('_', ' ', $k)),
                'value' => $fmt($v, $labels[$k][1] ?? $guess($k)),
                'negative' => is_numeric($v) && $v < 0,
            ]);
        $primaryKeys = collect(['net_sales', 'gross_profit', 'transaction_count', 'items_sold', 'total_sales', 'total_revenue', 'total_stock_value', 'total_items', 'total_low_stock_items', 'total_quantity_sold'])
            ->filter(fn ($k) => $tiles->has($k))->take(4);
        if ($primaryKeys->isEmpty()) $primaryKeys = $tiles->keys()->take(4);
        $primaryTiles = $primaryKeys->mapWithKeys(fn ($k) => [$k => $tiles[$k]]);
        $otherTiles = $tiles->except($primaryKeys->all());

        // Highlights: saved with the new sales reports, derived from nested summary values for the others
        $highlights = collect($data['highlights'] ?? []);
        $nestedLabels = [
            'best_day' => 'Hari Terbaik', 'best_month' => 'Bulan Terbaik', 'top_selling_item' => 'Barang Terlaris',
            'top_performer' => 'Kasir Terbaik', 'top_category' => 'Kategori Terlaris', 'top_profit_item' => 'Barang Paling Menguntungkan',
        ];
        foreach ($summary as $key => $value) {
            if (!is_array($value)) continue;
            $name = $value['name'] ?? (isset($value['date']) ? Carbon::parse($value['date'])->locale('id')->translatedFormat('j F Y')
                : (isset($value['year'], $value['month']) ? Carbon::create($value['year'], $value['month'])->locale('id')->translatedFormat('F Y') : null));
            if (!$name) continue;
            $highlights->push([
                'label' => $nestedLabels[$key] ?? ucwords(str_replace('_', ' ', $key)),
                'value' => $name . (isset($value['sku']) ? ' (' . $value['sku'] . ')' : ''),
                'amount' => $value['gross_profit'] ?? $value['total_revenue'] ?? $value['total_sales'] ?? null,
            ]);
        }

        $payments = collect($data['payments'] ?? []);
        $paymentTotal = max((float) $payments->sum('net_sales'), 0.01);
        $topItems = collect($data['top_items'] ?? []);

        $notes = [
            Report::TYPE_DAILY_SALES => 'Rincian memuat setiap transaksi selesai pada periode ini.',
            Report::TYPE_MONTHLY_SALES => 'Rincian memuat setiap hari dalam bulan ini, termasuk hari tanpa penjualan.',
            Report::TYPE_YEARLY_SALES => 'Rincian memuat setiap bulan dalam tahun ini, termasuk bulan tanpa penjualan.',
        ];
        $section = 'A';
        $nextSection = function () use (&$section) { return $section++; };
    @endphp
    <title>{{ $report->name }} - {{ $storeName }}</title>
    <link rel="icon" type="image/png" href="{{ asset('img/yourstudio.png') }}">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --brand: #5b3a17;
            --accent: #f4645f;
            --ink: #2b2b2b;
            --muted: #7a7a7a;
            --line: #e8e2da;
            --soft: #faf6f1;
            --good: #2e9e5b;
            --bad: #d63939;
            --page: {{ $landscape ? '297mm' : '210mm' }};
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Inter', -apple-system, 'Segoe UI', sans-serif;
            font-size: 12px;
            color: var(--ink);
            background: #efe9e2;
            padding: 24px 16px 48px;
        }
        .toolbar {
            max-width: var(--page);
            margin: 0 auto 16px;
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            align-items: center;
        }
        .toolbar .spacer { flex: 1; }
        .toolbar a, .toolbar button {
            border: 1px solid var(--line);
            background: #fff;
            color: var(--brand);
            border-radius: 8px;
            padding: 9px 13px;
            font: 600 13px 'Inter', sans-serif;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        .toolbar .btn-print { background: var(--brand); border-color: var(--brand); color: #fff; }

        .doc {
            max-width: var(--page);
            min-height: {{ $landscape ? '210mm' : '297mm' }};
            margin: 0 auto;
            background: #fff;
            padding: 14mm 14mm 12mm;
            box-shadow: 0 10px 30px rgba(0,0,0,.08);
            position: relative;
            display: flex;
            flex-direction: column;
        }
        .doc::before {
            content: '';
            position: absolute;
            top: 0; left: 0; right: 0;
            height: 6px;
            background: linear-gradient(90deg, var(--brand), var(--accent));
        }

        /* Letterhead (kop surat) */
        .kop { display: flex; align-items: center; gap: 18px; padding-bottom: 12px; }
        .kop img { width: 84px; height: 84px; object-fit: contain; flex-shrink: 0; }
        .kop .store { flex: 1; min-width: 0; }
        .kop .store-name { font-size: 22px; font-weight: 800; color: var(--brand); letter-spacing: 1.5px; text-transform: uppercase; }
        .kop .store-info { color: var(--muted); font-size: 11.5px; line-height: 1.6; margin-top: 2px; }
        .kop .doc-no { text-align: right; font-size: 11px; color: var(--muted); line-height: 1.6; flex-shrink: 0; }
        .kop .doc-no strong { color: var(--ink); font-weight: 700; }
        .kop-rule { border-top: 3px solid var(--brand); border-bottom: 1px solid var(--brand); height: 5px; margin-bottom: 18px; }

        .title { text-align: center; margin-bottom: 16px; }
        .title h1 { font-size: 17px; font-weight: 800; letter-spacing: 2px; text-transform: uppercase; color: var(--ink); }
        .title .period { margin-top: 4px; font-size: 13px; font-weight: 600; color: var(--brand); }

        .meta { display: grid; grid-template-columns: repeat(4, 1fr); gap: 0; border: 1px solid var(--line); border-radius: 8px; margin-bottom: 20px; overflow: hidden; }
        .meta div { padding: 8px 12px; border-right: 1px solid var(--line); }
        .meta div:last-child { border-right: 0; }
        .meta span { display: block; font-size: 10px; text-transform: uppercase; letter-spacing: .8px; color: var(--muted); margin-bottom: 2px; }
        .meta strong { font-size: 12px; font-weight: 600; }

        h2 { font-size: 12px; font-weight: 800; text-transform: uppercase; letter-spacing: 1px; color: var(--brand); margin: 4px 0 10px; display: flex; align-items: center; gap: 8px; }
        h2::after { content: ''; flex: 1; height: 1px; background: var(--line); }
        .section { margin-bottom: 20px; break-inside: avoid; }
        .section.table-section { break-inside: auto; }

        .kpis { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; }
        .kpi { border: 1px solid var(--line); border-radius: 8px; padding: 10px 12px; background: #fff; }
        .kpi:first-child { background: var(--brand); border-color: var(--brand); color: #fff; }
        .kpi span { display: block; font-size: 10px; text-transform: uppercase; letter-spacing: .6px; opacity: .75; margin-bottom: 4px; }
        .kpi strong { font-size: 16px; font-weight: 800; white-space: nowrap; }
        .facts { display: grid; grid-template-columns: repeat(3, 1fr); gap: 0 24px; margin-top: 12px; }
        .fact { display: flex; justify-content: space-between; gap: 12px; padding: 6px 0; border-bottom: 1px dashed var(--line); }
        .fact span { color: var(--muted); }
        .fact strong { font-weight: 600; white-space: nowrap; }
        .neg { color: var(--bad) !important; }

        .highlights { display: grid; grid-template-columns: repeat(2, 1fr); gap: 10px; margin-top: 12px; }
        .highlight { background: var(--soft); border-left: 3px solid var(--accent); border-radius: 0 6px 6px 0; padding: 8px 12px; }
        .highlight span { display: block; font-size: 10px; text-transform: uppercase; letter-spacing: .6px; color: var(--accent); font-weight: 700; }
        .highlight strong { font-weight: 700; }
        .highlight em { font-style: normal; color: var(--muted); margin-left: 6px; white-space: nowrap; }

        .table-wrap { overflow-x: auto; }
        table.grid { width: 100%; border-collapse: collapse; font-size: 11px; }
        table.grid th {
            background: var(--brand);
            color: #fff;
            font-size: 10px;
            text-transform: uppercase;
            letter-spacing: .4px;
            padding: 8px 8px;
            text-align: left;
            white-space: nowrap;
        }
        table.grid td { padding: 6px 8px; border-bottom: 1px solid var(--line); vertical-align: top; }
        table.grid tbody tr:nth-child(even) td { background: var(--soft); }
        table.grid tbody tr.empty td { color: #b5aca3; }
        table.grid tfoot td { font-weight: 800; border-top: 2px solid var(--brand); border-bottom: 0; padding-top: 8px; background: #fff; }
        table.grid thead { display: table-header-group; }
        table.grid tr { break-inside: avoid; }
        .num, .nowrap { white-space: nowrap; }
        .num { text-align: right !important; }
        .no { width: 32px; color: var(--muted); }

        .two-col { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
        .bar { height: 5px; background: var(--line); border-radius: 3px; margin-top: 4px; overflow: hidden; }
        .bar i { display: block; height: 100%; background: var(--accent); }

        .empty-state { text-align: center; padding: 28px; border: 1px dashed var(--line); border-radius: 8px; color: var(--muted); }
        .alert { background: #fdecec; color: var(--bad); padding: 10px 12px; border-radius: 6px; margin-bottom: 16px; }

        .notes { font-size: 10.5px; color: var(--muted); line-height: 1.6; margin-bottom: 20px; }
        .notes strong { color: var(--ink); }

        .signatures { display: flex; justify-content: space-between; gap: 24px; margin-top: 8px; break-inside: avoid; }
        .signatures > div { text-align: center; min-width: 200px; }
        .signatures .space { height: 64px; }
        .signatures .name { border-top: 1px solid var(--ink); padding-top: 4px; font-weight: 700; display: inline-block; min-width: 180px; }
        .signatures .role { color: var(--muted); font-size: 11px; }

        .footer { margin-top: auto; padding-top: 20px; display: flex; justify-content: space-between; gap: 12px; color: var(--muted); font-size: 10px; border-top: 1px solid var(--line); margin-top: 24px; }

        @media (max-width: 720px) {
            body { padding: 12px 0 32px; }
            .toolbar { padding: 0 16px; }
            .doc { padding: 24px 16px; min-height: 0; }
            .kop { flex-wrap: wrap; }
            .kop img { width: 64px; height: 64px; }
            .kop .doc-no { text-align: left; width: 100%; }
            .meta, .kpis { grid-template-columns: repeat(2, 1fr); }
            .meta div:nth-child(2) { border-right: 0; }
            .meta div:nth-child(-n+2) { border-bottom: 1px solid var(--line); }
            .facts, .highlights, .two-col { grid-template-columns: 1fr; }
            .signatures { flex-direction: column; align-items: center; }
        }

        @page { size: A4 {{ $landscape ? 'landscape' : 'portrait' }}; margin: 10mm; }
        @media print {
            body { background: #fff; padding: 0; }
            .no-print { display: none !important; }
            .doc { box-shadow: none; max-width: none; min-height: 0; padding: 0; }
            .doc::before { display: none; }
            .table-wrap { overflow: visible; }
            * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        }

        /* While the PDF is being rendered: the A4 content area (page minus 10mm margins), laid out like print */
        .toolbar .btn-pdf { background: var(--accent); border-color: var(--accent); color: #fff; }
        .toolbar button:disabled { opacity: .6; cursor: wait; }
        body.pdf-export .doc { box-shadow: none; width: {{ $landscape ? '277mm' : '190mm' }}; max-width: none; min-height: 0; margin: 0; padding: 0; }
        body.pdf-export .doc::before { display: none; }
        body.pdf-export .table-wrap { overflow: visible; }
        /* Keep the desktop layout in the PDF even when downloading from a phone (undo the max-width: 720px rules) */
        body.pdf-export .kop { flex-wrap: nowrap; }
        body.pdf-export .kop img { width: 84px; height: 84px; }
        body.pdf-export .kop .doc-no { text-align: right; width: auto; }
        body.pdf-export .meta, body.pdf-export .kpis { grid-template-columns: repeat(4, 1fr); }
        body.pdf-export .meta div { border-bottom: 0; border-right: 1px solid var(--line); }
        body.pdf-export .meta div:last-child { border-right: 0; }
        body.pdf-export .facts { grid-template-columns: repeat(3, 1fr); }
        body.pdf-export .highlights { grid-template-columns: 1fr 1fr; }
        /* html2pdf moves whole blocks to the next page, which breaks a side-by-side grid: stack them */
        body.pdf-export .two-col { display: block; }
        body.pdf-export .signatures { flex-direction: row; align-items: stretch; }
    </style>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11" defer></script>
    <script src="/assets/js/swal-helpers.js" defer></script>
    <script>
        // SweetAlert comes from a CDN: when it did not load (e.g. offline), use the browser's dialog
        function notify(message, type) {
            if (window.Swal && window.swalNotify) swalNotify(message, type || 'info');
            else alert(message);
        }
    </script>
    <style>@media print { .swal2-container { display: none !important; } }</style>
</head>
<body>
    <div class="toolbar no-print">
        <a href="{{ route('reports.index') }}"><i class="fas fa-arrow-left"></i> Kembali</a>
        <span class="spacer"></span>
        <a href="{{ route('reports.create', ['type' => $report->type]) }}"><i class="fas fa-plus"></i> Laporan Baru</a>
        @if($rows->isNotEmpty())
        <button type="button" onclick="exportTableToCSV()"><i class="fas fa-file-csv"></i> Export CSV</button>
        @endif
        <button type="button" class="btn-pdf" id="downloadPdfBtn" onclick="downloadPdf()" title="Download laporan sebagai file PDF">
            <i class="fas fa-file-pdf"></i> Download PDF
        </button>
        <button type="button" class="btn-print" onclick="window.print()" title="Cetak laporan">
            <i class="fas fa-print"></i> Cetak
        </button>
    </div>

    <div class="doc">
        <header class="kop">
            <img src="{{ asset('img/yourstudio.png') }}" alt="{{ $storeName }}">
            <div class="store">
                <div class="store-name">{{ $storeName }}</div>
                <div class="store-info">
                    @if($storeAddress !== ''){{ $storeAddress }}<br>@endif
                    @if($storePhone !== '')Telp. {{ $storePhone }}@endif
                    @if($storePhone !== '' && $storeInstagram !== '') &nbsp;&middot;&nbsp; @endif
                    @if($storeInstagram !== '')Instagram {{ $storeInstagram }}@endif
                </div>
            </div>
            <div class="doc-no">
                No. Dokumen<br><strong>{{ $docNumber }}</strong>
            </div>
        </header>
        <div class="kop-rule"></div>

        <div class="title">
            <h1>{{ $report->typeLabel() }}</h1>
            @if($periodLabel)
            <div class="period">Periode: {{ $periodLabel }}</div>
            @else
            <div class="period">Posisi per {{ $generatedAt->translatedFormat('j F Y, H:i') }} WIB</div>
            @endif
        </div>

        <div class="meta">
            <div><span>Nama Laporan</span><strong>{{ $report->name }}</strong></div>
            <div><span>Periode</span><strong>{{ $periodLabel ?? 'Stok saat ini' }}</strong></div>
            <div><span>Dibuat Oleh</span><strong>{{ $report->generatedBy->name ?? '-' }}</strong></div>
            <div><span>Tanggal Dibuat</span><strong>{{ $generatedAt->translatedFormat('j M Y, H:i') }} WIB</strong></div>
        </div>

        @if(isset($summary['error']))
        <div class="alert"><i class="fas fa-triangle-exclamation"></i> {{ $summary['error'] }}</div>
        @endif

        {{-- Summary --}}
        @if($tiles->isNotEmpty())
        <section class="section">
            <h2>{{ $nextSection() }}. Ringkasan</h2>
            <div class="kpis">
                @foreach($primaryTiles as $tile)
                <div class="kpi"><span>{{ $tile['label'] }}</span><strong class="{{ $tile['negative'] ? 'neg' : '' }}">{{ $tile['value'] }}</strong></div>
                @endforeach
            </div>
            @if($otherTiles->isNotEmpty())
            <div class="facts">
                @foreach($otherTiles as $tile)
                <div class="fact"><span>{{ $tile['label'] }}</span><strong class="{{ $tile['negative'] ? 'neg' : '' }}">{{ $tile['value'] }}</strong></div>
                @endforeach
            </div>
            @endif
            @if($highlights->isNotEmpty())
            <div class="highlights">
                @foreach($highlights as $h)
                <div class="highlight">
                    <span>{{ $h['label'] }}</span>
                    <strong>{{ $h['value'] }}</strong>
                    @if($h['amount'] !== null)<em>{{ $fmt($h['amount'], 'money') }}</em>@endif
                </div>
                @endforeach
            </div>
            @endif
        </section>
        @endif

        {{-- Detail --}}
        <section class="section table-section">
            <h2>{{ $nextSection() }}. Rincian</h2>
            @if($rows->isEmpty())
            <div class="empty-state">
                <i class="fas fa-inbox fa-2x" style="margin-bottom:8px"></i>
                <div>Tidak ada data untuk periode dan jenis laporan ini.</div>
            </div>
            @else
            <div class="table-wrap">
                <table class="grid" id="dataTable">
                    <thead>
                        <tr>
                            <th class="no">No</th>
                            @foreach($columns as [$label, $format])
                            <th class="{{ in_array($format, ['money', 'number', 'percent']) ? 'num' : '' }}">{{ $label }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($rows as $i => $row)
                        @php $emptyRow = $isSales && array_key_exists('transaction_count', $row) && (int) $row['transaction_count'] === 0; @endphp
                        <tr class="{{ $emptyRow ? 'empty' : '' }}">
                            <td class="no">{{ $i + 1 }}</td>
                            @foreach($columns as $key => [$label, $format])
                            @php
                                $value = $row[$key] ?? null;
                                $isNumber = in_array($format, ['money', 'number', 'percent']);
                            @endphp
                            <td class="{{ $isNumber ? 'num' : '' }} {{ $format === 'day' ? 'nowrap' : '' }} {{ is_numeric($value) && $value < 0 ? 'neg' : '' }}">{{ $emptyRow && $isNumber ? '–' : $fmt($value, $format) }}</td>
                            @endforeach
                        </tr>
                        @endforeach
                    </tbody>
                    @if(collect($columns)->contains(fn ($c) => $c[2] ?? false))
                    <tfoot>
                        <tr>
                            <td></td>
                            @php $labelPlaced = false; @endphp
                            @foreach($columns as $key => [$label, $format, $sum])
                            @if($sum)
                            @php $total = $rows->sum(fn ($r) => (float) ($r[$key] ?? 0)); @endphp
                            <td class="num {{ $total < 0 ? 'neg' : '' }}">{{ $fmt($total, $format) }}</td>
                            @else
                            <td>{{ $labelPlaced ? '' : 'TOTAL' }}</td>
                            @php $labelPlaced = true; @endphp
                            @endif
                            @endforeach
                        </tr>
                    </tfoot>
                    @endif
                </table>
            </div>
            @endif
        </section>

        {{-- Sales reports: payment methods and best sellers --}}
        @if($payments->isNotEmpty() || $topItems->isNotEmpty())
        <div class="two-col">
            @if($payments->isNotEmpty())
            <section class="section">
                <h2>{{ $nextSection() }}. Metode Pembayaran</h2>
                <table class="grid">
                    <thead><tr><th>Metode</th><th class="num">Transaksi</th><th class="num">Penjualan Bersih</th></tr></thead>
                    <tbody>
                        @foreach($payments as $p)
                        <tr>
                            <td>
                                {{ $p['method'] }} <span style="color:var(--muted)">({{ number_format($p['net_sales'] / $paymentTotal * 100, 1, ',', '.') }}%)</span>
                                <div class="bar"><i style="width: {{ max(0, min(100, $p['net_sales'] / $paymentTotal * 100)) }}%"></i></div>
                            </td>
                            <td class="num">{{ $fmt($p['transaction_count'], 'number') }}</td>
                            <td class="num">{{ $fmt($p['net_sales'], 'money') }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </section>
            @endif
            @if($topItems->isNotEmpty())
            <section class="section">
                <h2>{{ $nextSection() }}. Barang Terlaris</h2>
                <table class="grid">
                    <thead><tr><th class="no">No</th><th>Barang</th><th class="num">Qty</th><th class="num">Penjualan</th></tr></thead>
                    <tbody>
                        @foreach($topItems as $i => $item)
                        <tr>
                            <td class="no">{{ $i + 1 }}</td>
                            <td>{{ $item['item_name'] }} <span style="color:var(--muted)">{{ $item['item_sku'] !== '-' ? '· ' . $item['item_sku'] : '' }}</span></td>
                            <td class="num">{{ $fmt($item['quantity'], 'number') }}</td>
                            <td class="num">{{ $fmt($item['revenue'], 'money') }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </section>
            @endif
        </div>
        @endif

        <div class="notes">
            <strong>Catatan:</strong>
            @if($isSales || in_array($report->type, [Report::TYPE_PROFIT_ANALYSIS]))
                Hanya transaksi berstatus selesai yang dihitung; transaksi dibatalkan tidak termasuk.
                Penjualan Bersih = Penjualan Kotor &minus; Diskon. Laba Kotor = Penjualan Bersih &minus; HPP (harga beli barang saat terjual).
                {{ $notes[$report->type] ?? '' }}
            @else
                Data diambil dari sistem pada {{ $generatedAt->translatedFormat('j F Y, H:i') }} WIB dan menggambarkan kondisi saat laporan dibuat.
            @endif
        </div>

        <div class="signatures">
            <div>
                <div>Dibuat oleh,</div>
                <div class="space"></div>
                <div class="name">{{ $report->generatedBy->name ?? '....................' }}</div>
                <div class="role">Administrator</div>
            </div>
            <div>
                <div>{{ $generatedAt->translatedFormat('j F Y') }}<br>Mengetahui,</div>
                <div class="space" style="height:46px"></div>
                <div class="name">&nbsp;</div>
                <div class="role">Pimpinan {{ $storeName }}</div>
            </div>
        </div>

        <footer class="footer">
            <span>{{ $docNumber }} &middot; {{ $report->typeLabel() }}</span>
            <span>Dokumen ini dibuat otomatis oleh sistem {{ $storeName }} &middot; Dicetak {{ now()->locale('id')->translatedFormat('j M Y, H:i') }} WIB</span>
        </footer>
    </div>

    <script>
        // Download as PDF, rendered in the browser with html2pdf.js (loaded on first click only)
        const PDF_FILENAME = @json(preg_replace('/[^A-Za-z0-9\-]+/', '-', $report->name) . '.pdf');
        let html2pdfLoading = null;

        function loadHtml2Pdf() {
            if (window.html2pdf) return Promise.resolve();
            if (!html2pdfLoading) {
                html2pdfLoading = new Promise(function (resolve, reject) {
                    const script = document.createElement('script');
                    script.src = 'https://cdn.jsdelivr.net/npm/html2pdf.js@0.10.2/dist/html2pdf.bundle.min.js';
                    script.onload = resolve;
                    script.onerror = function () { html2pdfLoading = null; reject(new Error('load failed')); };
                    document.head.appendChild(script);
                });
            }
            return html2pdfLoading;
        }

        function downloadPdf() {
            const btn = document.getElementById('downloadPdfBtn');
            const label = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Membuat PDF...';

            const scrollBack = window.scrollY;
            loadHtml2Pdf()
                .then(function () {
                    document.body.classList.add('pdf-export');
                    // html2canvas measures from the top of the page: a scrolled page shifts the capture
                    window.scrollTo(0, 0);
                    return html2pdf().set({
                        margin: 10,
                        filename: PDF_FILENAME,
                        image: { type: 'jpeg', quality: 0.98 },
                        html2canvas: { scale: 2, useCORS: true, backgroundColor: '#ffffff', scrollX: 0, scrollY: 0 },
                        jsPDF: { unit: 'mm', format: 'a4', orientation: @json($landscape ? 'landscape' : 'portrait') },
                        // Long tables continue on the next page without cutting a row, card or the signatures in half
                        pagebreak: { mode: ['css', 'legacy'], avoid: ['tr', '.kpi', '.fact', '.highlight', '.kop', '.meta', '.two-col .section', '.notes', '.signatures'] }
                    }).from(document.querySelector('.doc')).save();
                })
                .catch(function (error) {
                    console.error('PDF error:', error);
                    notify('PDF gagal dibuat (periksa koneksi internet). Sebagai gantinya, klik "Cetak" lalu pilih "Save as PDF".', 'error');
                })
                .finally(function () {
                    document.body.classList.remove('pdf-export');
                    window.scrollTo(0, scrollBack);
                    btn.disabled = false;
                    btn.innerHTML = label;
                });
        }

        function exportTableToCSV() {
            const table = document.getElementById('dataTable');
            if (!table) return;
            const csv = Array.from(table.querySelectorAll('tr')).map(function (row) {
                return Array.from(row.querySelectorAll('th, td'))
                    .map(function (cell) { return '"' + cell.innerText.trim().replace(/"/g, '""') + '"'; })
                    .join(',');
            });
            // BOM so Excel opens the file as UTF-8
            const blob = new Blob(['﻿' + csv.join('\n')], { type: 'text/csv;charset=utf-8;' });
            const link = document.createElement('a');
            link.href = URL.createObjectURL(blob);
            link.download = @json(preg_replace('/[^A-Za-z0-9\-]+/', '-', $report->name) . '.csv');
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
        }
    </script>
</body>
</html>
