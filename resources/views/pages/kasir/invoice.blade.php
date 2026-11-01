<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $invoice['invoice_title'] }} - {{ $invoiceNumber }}</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @php
        $storeName = $store['store_name'] ?? 'YOUR STUDIO';
        $storeAddress = $store['store_address'] ?? '';
        $storePhone = $store['store_phone'] ?? '';
        $storeInstagram = $store['store_instagram'] ?? '';
        $rp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
        $paymentLabels = ['cash' => 'Tunai', 'card' => 'Kartu Debit/Kredit', 'transfer' => 'Transfer Bank', 'qris' => 'QRIS'];
        $date = $transaction->transaction_date->copy()->setTimezone('Asia/Jakarta');
    @endphp
    <style>
        :root {
            --brand: #5b3a17;
            --accent: #f4645f;
            --ink: #2b2b2b;
            --muted: #7a7a7a;
            --line: #e8e2da;
            --soft: #faf6f1;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Inter', -apple-system, 'Segoe UI', sans-serif;
            font-size: 13px;
            color: var(--ink);
            background: #efe9e2;
            padding: 24px 16px 48px;
        }
        .toolbar {
            max-width: 210mm;
            margin: 0 auto 16px;
            display: flex;
            gap: 8px;
            justify-content: flex-end;
            flex-wrap: wrap;
        }
        .toolbar button, .toolbar a {
            border: 0;
            border-radius: 8px;
            padding: 10px 13px;
            font: 600 13px 'Inter', sans-serif;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        .btn-print { background: var(--brand); color: #fff; }
        .btn-back { background: #fff; color: var(--brand); border: 1px solid var(--line) !important; }

        .invoice {
            max-width: 210mm;
            min-height: 297mm;
            margin: 0 auto;
            background: #fff;
            padding: 16mm 16mm 12mm;
            box-shadow: 0 10px 30px rgba(0,0,0,.08);
            position: relative;
            display: flex;
            flex-direction: column;
        }
        .invoice::before {
            content: '';
            position: absolute;
            top: 0; left: 0; right: 0;
            height: 6px;
            background: linear-gradient(90deg, var(--brand), var(--accent));
        }

        .head {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 24px;
            padding-bottom: 20px;
            border-bottom: 2px solid var(--line);
        }
        .brand { display: flex; gap: 16px; align-items: center; flex: 1; min-width: 0; }
        .brand img { width: 96px; height: 96px; object-fit: contain; }
        .store-name { font-size: 20px; font-weight: 800; color: var(--brand); letter-spacing: .5px; }
        .store-info { color: var(--muted); font-size: 12px; line-height: 1.6; margin-top: 4px; max-width: 280px; }
        .title-block { text-align: right; flex-shrink: 0; }
        .title { font-size: 32px; font-weight: 800; color: var(--brand); letter-spacing: 3px; line-height: 1; }
        .meta { margin-top: 12px; font-size: 12px; border-collapse: collapse; margin-left: auto; }
        .meta td { padding: 2px 0 2px 12px; text-align: right; white-space: nowrap; vertical-align: top; }
        .meta td:first-child { color: var(--muted); white-space: nowrap; }
        .meta td:last-child { font-weight: 600; }
        .paid-badge {
            display: inline-block;
            margin-top: 10px;
            padding: 4px 12px;
            border: 2px solid #2e9e5b;
            color: #2e9e5b;
            border-radius: 6px;
            font-weight: 800;
            font-size: 12px;
            letter-spacing: 2px;
        }

        .paid-badge.cancelled { border-color: #d63939; color: #d63939; }

        .parties {
            display: flex;
            gap: 24px;
            margin: 20px 0 12px;
        }
        .party { flex: 1; }
        .label {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 1px;
            color: var(--accent);
            margin-bottom: 6px;
        }
        /* Looks like plain text (same as the payment method next to it); an underline only while editing */
        .customer-input {
            width: 100%;
            border: 0;
            border-bottom: 1px solid transparent;
            padding: 6px 0 2px;
            font: 600 14px 'Inter', sans-serif;
            color: var(--ink);
            background: none;
        }
        .customer-input:hover { border-bottom-color: var(--line); }
        .customer-input:focus { outline: none; border-bottom-color: var(--accent); }
        .customer-input::placeholder { color: #b5aca3; font-weight: 500; }
        /* No customer name: the whole "Ditagihkan Kepada" block is hidden (screen, print and PDF) */
        .customer-empty:not(.editing) { display: none; }
        .btn-customer { background: #fff; color: var(--brand); border: 1px solid var(--line) !important; }

        .intro { color: var(--ink); margin: 8px 0 14px; line-height: 1.6; }

        table.items { width: 100%; border-collapse: collapse; }
        table.items th {
            background: var(--brand);
            color: #fff;
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: .5px;
            padding: 10px 12px;
            text-align: left;
        }
        table.items th:first-child { border-radius: 6px 0 0 6px; }
        table.items th:last-child { border-radius: 0 6px 6px 0; }
        table.items td { padding: 10px 12px; border-bottom: 1px solid var(--line); vertical-align: top; }
        table.items tbody tr:nth-child(even) td { background: var(--soft); }
        .num { text-align: right !important; white-space: nowrap; }
        .center { text-align: center !important; }

        .summary {
            display: flex;
            justify-content: space-between;
            gap: 24px;
            margin-top: 18px;
        }
        .blocks { flex: 1; display: flex; flex-direction: column; gap: 14px; }
        .block { background: var(--soft); border-left: 3px solid var(--accent); padding: 10px 12px; border-radius: 0 6px 6px 0; line-height: 1.6; }
        .totals { width: 280px; border-collapse: collapse; align-self: flex-start; }
        .totals td { padding: 6px 0; }
        .totals td:last-child { text-align: right; font-weight: 600; }
        .totals .grand td {
            border-top: 2px solid var(--brand);
            padding-top: 10px;
            font-size: 16px;
            font-weight: 800;
            color: var(--brand);
        }
        .totals .muted td { color: var(--muted); font-size: 12px; }

        /* LUNAS / BELUM LUNAS: both are rendered, the .is-unpaid class on .invoice picks one */
        .paid-badge.unpaid { border-color: #e8590c; color: #e8590c; }
        .invoice.is-unpaid .paid-only,
        .invoice:not(.is-unpaid) .unpaid-only { display: none; }
        .totals .due td { color: #e8590c; font-weight: 800; }

        /* Bottom row: payment info on the left, signature on the right */
        .bottom-row {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            gap: 24px;
            margin-top: 32px;
        }
        .pay-info { line-height: 1.7; font-size: 13px; }
        .pay-info .pay-title { font-weight: 800; color: var(--brand); font-size: 14px; margin-bottom: 2px; text-transform: uppercase; letter-spacing: .5px; }
        .pay-info .pay-body { font-weight: 600; color: var(--ink); }

        .status-select {
            border: 1px solid var(--line);
            border-radius: 8px;
            padding: 9px 8px;
            font: 600 13px 'Inter', sans-serif;
            color: var(--brand);
            background: #fff;
            cursor: pointer;
        }

        .signature {
            display: flex;
            justify-content: flex-end;
            margin-left: auto;
        }
        .signature > div { text-align: center; min-width: 200px; }
        .signature .space { height: 64px; }
        .signature .name { padding-top: 6px; font-weight: 700; }

        .footer {
            margin-top: auto;
            padding-top: 24px;
            text-align: center;
            color: var(--muted);
            font-size: 12px;
            line-height: 1.6;
        }
        .footer .thanks { color: var(--brand); font-weight: 600; font-size: 13px; }

        @media (max-width: 640px) {
            .invoice { padding: 24px 16px; min-height: 0; }
            .head, .parties, .summary, .bottom-row { flex-direction: column; }
            .bottom-row { align-items: stretch; }
            .title-block { text-align: left; }
            .meta { margin-left: 0; }
            .meta td { text-align: left; padding: 2px 12px 2px 0; }
            .totals { width: 100%; }
            table.items th, table.items td { padding: 8px 6px; }
        }

        @page { size: A4; margin: 0; }
        @media print {
            body { background: #fff; padding: 0; }
            .no-print { display: none !important; }
            .invoice { box-shadow: none; max-width: none; min-height: 297mm; }
            .customer-input { border: 0; background: none; padding: 6px 0 0; }
            .customer-empty { display: none !important; }
            * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        }

        /* While the PDF is being rendered: look like the printed page */
        .btn-pdf { background: var(--accent); color: #fff; }
        .toolbar button:disabled { opacity: .6; cursor: wait; }
        body.pdf-export .invoice { box-shadow: none; width: 210mm; max-width: 210mm; min-height: 296mm; margin: 0; padding: 16mm 16mm 12mm; }
        body.pdf-export .customer-input { border: 0; background: none; padding: 6px 0 0; }
        body.pdf-export .customer-empty { display: none !important; }
        body.pdf-export table.items tr { page-break-inside: avoid; }
        /* Keep the A4 desktop layout in the PDF even when downloading from a phone (undo the max-width: 640px rules) */
        body.pdf-export .head,
        body.pdf-export .parties,
        body.pdf-export .summary,
        body.pdf-export .bottom-row { flex-direction: row; }
        body.pdf-export .bottom-row { align-items: flex-end; }
        body.pdf-export .title-block { text-align: right; }
        body.pdf-export .meta { margin-left: auto; }
        body.pdf-export .meta td { text-align: right; padding: 2px 0 2px 12px; }
        body.pdf-export .totals { width: 280px; }
        body.pdf-export table.items th,
        body.pdf-export table.items td { padding: 10px 12px; }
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
        <a href="{{ url()->previous() !== url()->current() ? url()->previous() : route('transaction-history.index') }}" class="btn-back">
            <i class="fas fa-arrow-left"></i> Kembali
        </a>
        <button type="button" class="btn-customer" id="editCustomerBtn" onclick="editCustomer()">
            <i class="fas fa-user-edit"></i> <span>{{ $transaction->customer_name ? 'Ubah' : 'Tambah' }} Pelanggan</span>
        </button>
        @if($transaction->status !== 'cancelled')
        <select class="status-select" id="paymentMethodSelect" aria-label="Metode pembayaran">
            @foreach(['cash' => 'Tunai', 'transfer' => 'Transfer', 'qris' => 'QRIS', 'card' => 'Kartu'] as $method => $label)
            <option value="{{ $method }}" {{ $transaction->payment_method === $method ? 'selected' : '' }}>Bayar: {{ $label }}</option>
            @endforeach
        </select>
        <select class="status-select" id="paymentStatusSelect" aria-label="Status pembayaran invoice">
            <option value="paid" {{ $transaction->payment_status !== 'unpaid' ? 'selected' : '' }}>Status: Lunas</option>
            <option value="unpaid" {{ $transaction->payment_status === 'unpaid' ? 'selected' : '' }}>Status: Belum Lunas</option>
        </select>
        @endif
        <button type="button" class="btn-pdf" id="downloadPdfBtn" onclick="downloadPdf()" title="Download invoice sebagai PDF">
            <i class="fas fa-file-pdf"></i> PDF
        </button>
        <button type="button" class="btn-print" onclick="window.print()" title="Cetak invoice">
            <i class="fas fa-print"></i> Cetak
        </button>
    </div>

    <div class="invoice{{ $transaction->payment_status === 'unpaid' && $transaction->status !== 'cancelled' ? ' is-unpaid' : '' }}">
        <div class="head">
            <div class="brand">
                <img src="{{ asset('img/yourstudio.png') }}" alt="{{ $storeName }}">
                <div>
                    <div class="store-name">{{ $storeName }}</div>
                    <div class="store-info">
                        @if($storeAddress !== ''){{ $storeAddress }}<br>@endif
                        @if($storePhone !== '')Telp. {{ $storePhone }}<br>@endif
                        @if($storeInstagram !== '')<i class="fab fa-instagram"></i> {{ $storeInstagram }}@endif
                    </div>
                </div>
            </div>
            <div class="title-block">
                <div class="title">{{ $invoice['invoice_title'] }}</div>
                <table class="meta">
                    <tr><td>No. Invoice</td><td>{{ $invoiceNumber }}</td></tr>
                    <tr><td>Tanggal</td><td>{{ $date->format('d-m-Y H:i') }} WIB</td></tr>
                    <tr><td>No. Transaksi</td><td>{{ $transaction->transaction_code }}</td></tr>
                    @if($invoice['invoice_show_cashier'])
                    <tr><td>Kasir</td><td>{{ $transaction->cashier->name ?? '-' }}</td></tr>
                    @endif
                </table>
                @if($transaction->status === 'completed')
                <div class="paid-badge paid-only">LUNAS</div>
                <div class="paid-badge unpaid unpaid-only">BELUM LUNAS</div>
                @elseif($transaction->status === 'cancelled')
                <div class="paid-badge cancelled">DIBATALKAN</div>
                @endif
            </div>
        </div>

        <div class="parties">
            <div class="party{{ $transaction->customer_name ? '' : ' customer-empty' }}" id="customerBlock">
                <div class="label">Ditagihkan Kepada</div>
                <input type="text" class="customer-input" id="customerName" placeholder="Ketik nama pelanggan" maxlength="100" autocomplete="off" value="{{ $transaction->customer_name }}">
            </div>
            <div class="party">
                <div class="label">Metode Pembayaran</div>
                <div style="font-weight:600;font-size:14px;padding-top:6px" id="paymentMethodText">{{ $paymentLabels[$transaction->payment_method] ?? strtoupper($transaction->payment_method) }}</div>
            </div>
        </div>

        @if($invoice['invoice_intro'] !== '')
        <p class="intro">{!! nl2br(e($invoice['invoice_intro'])) !!}</p>
        @endif

        <table class="items">
            <thead>
                <tr>
                    <th class="center" style="width:40px">No</th>
                    <th>Barang</th>
                    <th class="center" style="width:60px">Qty</th>
                    <th class="num" style="width:130px">Harga</th>
                    <th class="num" style="width:140px">Subtotal</th>
                </tr>
            </thead>
            <tbody>
                @foreach($transaction->transactionItems as $item)
                <tr>
                    <td class="center">{{ $loop->iteration }}</td>
                    <td>{{ $item->item_name }}</td>
                    <td class="center">{{ $item->quantity }}</td>
                    <td class="num">{{ $rp($item->unit_price) }}</td>
                    <td class="num">{{ $rp($item->subtotal) }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>

        <div class="summary">
            <div class="blocks">
                @if($invoice['invoice_notes'] !== '')
                <div class="block">
                    <div class="label">Catatan</div>
                    {!! nl2br(e($invoice['invoice_notes'])) !!}
                </div>
                @endif
            </div>
            <table class="totals">
                <tr><td>Subtotal</td><td>{{ $rp($transaction->subtotal) }}</td></tr>
                @if((float) $transaction->discount_amount > 0)
                <tr><td>Diskon</td><td>- {{ $rp($transaction->discount_amount) }}</td></tr>
                @endif
                @if((float) $transaction->tax_amount > 0)
                <tr><td>Pajak</td><td>{{ $rp($transaction->tax_amount) }}</td></tr>
                @endif
                <tr class="grand"><td>TOTAL</td><td>{{ $rp($transaction->total_amount) }}</td></tr>
                <tr class="muted paid-only"><td>Dibayar</td><td id="paidAmountText">{{ $rp($transaction->paid_amount) }}</td></tr>
                <tr class="muted paid-only"><td>Kembalian</td><td id="changeAmountText">{{ $rp($transaction->change_amount) }}</td></tr>
                <tr class="due unpaid-only"><td>Sisa Tagihan</td><td>{{ $rp($transaction->total_amount) }}</td></tr>
            </table>
        </div>

        @if($invoice['invoice_payment_info'] !== '' || $invoice['invoice_signature_label'] !== '')
        <div class="bottom-row">
            @if($invoice['invoice_payment_info'] !== '')
            <div class="pay-info">
                @if($invoice['invoice_payment_title'] !== '')
                <div class="pay-title">{{ $invoice['invoice_payment_title'] }}</div>
                @endif
                <div class="pay-body">{!! nl2br(e($invoice['invoice_payment_info'])) !!}</div>
            </div>
            @endif
            @if($invoice['invoice_signature_label'] !== '')
            <div class="signature">
                <div>
                    <div>{{ $invoice['invoice_signature_label'] }}</div>
                    <div class="space"></div>
                    <div class="name">{{ $invoice['invoice_signature_name'] !== '' ? $invoice['invoice_signature_name'] : $storeName }}</div>
                </div>
            </div>
            @endif
        </div>
        @endif

        <div class="footer">
            @if($invoice['invoice_footer'] !== '')
            <div class="thanks">{!! nl2br(e($invoice['invoice_footer'])) !!}</div>
            @endif
            <div>Dicetak pada {{ now()->setTimezone('Asia/Jakarta')->format('d-m-Y H:i') }} WIB</div>
        </div>
    </div>

    <script>
        // "Ditagihkan Kepada" only shows when there is a name. The toolbar button opens it for typing;
        // leaving it empty hides it again. A name typed here is only for this printout / PDF.
        const customerInput = document.getElementById('customerName');
        const customerBlock = document.getElementById('customerBlock');
        const customerBtnLabel = document.querySelector('#editCustomerBtn span');
        function syncCustomer() {
            const empty = customerInput.value.trim() === '';
            customerBlock.classList.toggle('customer-empty', empty);
            customerBtnLabel.textContent = (empty ? 'Tambah' : 'Ubah') + ' Pelanggan';
        }
        function editCustomer() {
            customerBlock.classList.add('editing');
            customerInput.focus();
            customerInput.select();
        }
        customerInput.addEventListener('input', syncCustomer);
        customerInput.addEventListener('blur', function () {
            customerInput.value = customerInput.value.trim();
            customerBlock.classList.remove('editing');
            syncCustomer();
        });
        customerInput.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === 'Escape') customerInput.blur();
        });
        syncCustomer();

        // Payment method and LUNAS / BELUM LUNAS from the toolbar: the invoice changes at once and the
        // choice is saved on the transaction (reprints and PDFs match). If saving fails, it switches back.
        const PAYMENT_LABELS = @json($paymentLabels);
        const invoiceEl = document.querySelector('.invoice');
        const formatRp = v => 'Rp ' + Math.round(v).toLocaleString('id-ID');

        function savePayment(select, field, apply) {
            if (!select) return;
            let saved = select.value;
            select.addEventListener('change', function () {
                const wanted = select.value;
                apply(wanted);
                select.disabled = true;
                fetch(@json(route('kasir.invoice.payment', $transaction->id)), {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    },
                    body: JSON.stringify({ [field]: wanted })
                })
                    .then(function (res) {
                        return res.json().then(function (data) {
                            if (!res.ok || !data.success) throw new Error(data.message || 'HTTP ' + res.status);
                            return data;
                        });
                    })
                    .then(function (data) {
                        saved = wanted;
                        // Non-cash is always the exact amount: the server set paid = total, no change
                        document.getElementById('paidAmountText').textContent = formatRp(data.paid_amount);
                        document.getElementById('changeAmountText').textContent = formatRp(data.change_amount);
                    })
                    .catch(function (error) {
                        select.value = saved;
                        apply(saved);
                        notify('Gagal disimpan: ' + error.message, 'error');
                    })
                    .finally(function () { select.disabled = false; });
            });
        }

        savePayment(document.getElementById('paymentStatusSelect'), 'payment_status', function (status) {
            invoiceEl.classList.toggle('is-unpaid', status === 'unpaid');
        });
        savePayment(document.getElementById('paymentMethodSelect'), 'payment_method', function (method) {
            document.getElementById('paymentMethodText').textContent = PAYMENT_LABELS[method] || method.toUpperCase();
        });

        // Download as PDF, rendered in the browser with html2pdf.js (loaded on first click only).
        // The file looks exactly like the page, including a customer name typed above.
        const PDF_FILENAME = @json('Invoice-' . preg_replace('/[^A-Za-z0-9\-]+/', '-', $invoiceNumber) . '.pdf');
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
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> PDF';
            syncCustomer();

            const scrollBack = window.scrollY;
            loadHtml2Pdf()
                .then(function () {
                    document.body.classList.add('pdf-export');
                    // html2canvas measures from the top of the page: a scrolled page shifts the capture
                    window.scrollTo(0, 0);
                    return html2pdf().set({
                        margin: 0,
                        filename: PDF_FILENAME,
                        image: { type: 'jpeg', quality: 0.98 },
                        // No windowWidth here: a different width than the real window shifts the capture
                        // sideways (cut-off PDF). The desktop layout on phones comes from body.pdf-export CSS.
                        html2canvas: { scale: 2, useCORS: true, backgroundColor: '#ffffff', scrollX: 0, scrollY: 0 },
                        jsPDF: { unit: 'mm', format: 'a4', orientation: 'portrait' },
                        pagebreak: { mode: ['css', 'legacy'] }
                    }).from(document.querySelector('.invoice')).save();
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
    </script>
</body>
</html>
