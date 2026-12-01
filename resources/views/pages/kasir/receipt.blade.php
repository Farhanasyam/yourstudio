<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Struk Pembayaran - {{ $transaction->transaction_code }}</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="icon" type="image/png" href="/img/yourstudio.png">
    <link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11" defer></script>
    <style>
        /* Printed on thermal paper: every piece of text is dark ink on white, nothing relies on a
           background color (browsers drop backgrounds when printing by default). */
        :root {
            --brand: #5b3a17;
            --ink: #2b2420;
            --muted: #6b625a;
            --line: #e8e2da;
            --soft: #faf6f1;
            --danger: #b83a35;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: 'Nunito', system-ui, -apple-system, 'Segoe UI', sans-serif;
            font-size: 13px;
            line-height: 1.5;
            color: var(--ink);
            background: #efe9e2;
            min-height: 100vh;
            padding: 24px 12px 40px;
            display: flex;
            align-items: flex-start;
            justify-content: center;
            font-variant-numeric: tabular-nums;
        }

        .receipt-container {
            position: relative;
            width: 100%;
            max-width: 360px;
            background: #fff;
            border: 1px solid var(--line);
            border-radius: 12px;
        }
        .receipt { padding: 24px 22px; }

        .copy-indicator {
            position: absolute;
            top: 14px;
            right: 14px;
            border: 2px solid var(--ink);
            color: var(--ink);
            padding: 2px 10px;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 800;
        }

        .header { text-align: center; margin-bottom: 14px; }
        .logo { width: 104px; height: 104px; margin: 0 auto 10px; }
        .logo img { width: 100%; height: 100%; object-fit: contain; }
        .store-name { font-size: 19px; font-weight: 800; color: var(--brand); margin-bottom: 4px; }
        .store-info { font-size: 11px; color: var(--muted); }
        .social-info { display: inline-flex; align-items: center; gap: 5px; margin-top: 4px; font-size: 11px; font-weight: 700; color: var(--ink); }

        .separator { border: 0; border-top: 1px dashed #bfb3a5; margin: 12px 0; }
        .separator.dotted { border-top-style: dotted; }

        .transaction-info { margin-bottom: 12px; }
        .transaction-info .info-line { display: flex; gap: 6px; margin-bottom: 3px; font-size: 11px; }
        .transaction-info .info-label { width: 72px; flex-shrink: 0; color: var(--muted); }
        .transaction-info .info-colon { display: none; }
        .transaction-info .info-value { flex: 1; font-weight: 700; word-break: break-word; }
        .info-icon { display: none; }

        .items-header {
            border-top: 1px solid var(--ink);
            border-bottom: 1px solid var(--ink);
            padding: 5px 0;
            margin-bottom: 6px;
            font-size: 11px;
            font-weight: 800;
        }
        .items-header div, .item-line {
            display: grid;
            grid-template-columns: minmax(0, 2.2fr) 0.6fr 1.2fr 1.3fr;
            gap: 6px;
            align-items: start;
        }
        .items-header span:nth-child(2) { text-align: center; }
        .items-header span:nth-child(n+3) { text-align: right; }
        .items-header i { display: none; }

        .items { margin-bottom: 6px; }
        .item { padding: 5px 0; border-bottom: 1px dotted var(--line); font-size: 12px; }
        .item:last-child { border-bottom: 0; }
        .item-name { font-weight: 600; word-break: break-word; }
        .item-qty { text-align: center; }
        .item-price, .item-total { text-align: right; }
        .item-total { font-weight: 700; }

        .totals { margin: 4px 0 12px; }
        .sub-line { display: flex; justify-content: space-between; font-size: 12px; color: var(--muted); margin-bottom: 3px; }
        .total-line {
            display: flex;
            justify-content: space-between;
            align-items: baseline;
            gap: 10px;
            border-top: 2px solid var(--ink);
            padding-top: 6px;
            margin-top: 4px;
            font-weight: 800;
        }
        .total-label { font-size: 13px; }
        .total-amount { font-size: 17px; color: var(--brand); }

        .payment-info { display: flex; justify-content: space-between; font-size: 12px; margin-bottom: 4px; }
        .payment-info .payment-label { color: var(--muted); }
        .payment-method { font-weight: 800; }

        .cancelled-stamp {
            margin: 6px auto 12px;
            width: fit-content;
            padding: 3px 12px;
            border: 3px solid var(--danger);
            color: var(--danger);
            font-weight: 800;
            letter-spacing: 2px;
            transform: rotate(-4deg);
        }

        .slogan { text-align: center; font-style: italic; font-size: 12px; color: var(--ink); margin: 10px 0; }
        .footer { text-align: center; margin-top: 10px; }
        .thank-you { font-weight: 700; font-size: 13px; color: var(--brand); line-height: 1.4; }
        .date-time { margin-top: 10px; font-size: 10px; color: var(--muted); }

        /* Screen-only actions */
        .action-buttons {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
            margin-top: 20px;
            padding-top: 16px;
            border-top: 1px solid var(--line);
        }
        .action-buttons button, .action-buttons a {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            min-height: 44px;
            padding: 10px 14px;
            border-radius: 8px;
            font: 700 14px 'Nunito', system-ui, sans-serif;
            text-decoration: none;
            cursor: pointer;
            transition: background-color .15s ease, color .15s ease;
        }
        .btn-print { background: var(--brand); color: #fff; border: 1px solid var(--brand); }
        .btn-print:hover { background: #472d11; }
        .btn-finish { background: #fff; color: var(--ink); border: 1px solid #d6cbbd; }
        .btn-finish:hover { background: var(--soft); }
        .btn-invoice { grid-column: 1 / -1; background: var(--soft); color: var(--brand); border: 1px solid var(--line); }
        .btn-invoice:hover { background: #f3e7da; }
        .action-buttons :focus-visible { outline: 2px solid var(--brand); outline-offset: 2px; }

        @media print {
            body { display: block; padding: 0; background: #fff; }
            .receipt-container { max-width: none; border: 0; border-radius: 0; }
            .receipt { padding: 4px 6px; }
            .logo { width: 150px; height: 150px; }
            .store-name { font-size: 24px; color: #000; }
            .store-info { font-size: 12px; color: #000; }
            .total-amount, .thank-you { color: #000; }
            .no-print, .action-buttons { display: none !important; }
        }
    </style>
</head>
<body>
    <main class="receipt-container">
        @if(isset($isCopy) && $isCopy)
            <div class="copy-indicator">COPY</div>
        @endif
        <div class="receipt">
            <!-- Header -->
            <div class="header">
                <div class="logo">
                    <img src="{{ asset('img/strukyourstudio.png') }}" alt="YOUR STUDIO" width="104" height="104">
                </div>
                @php
                    // Store details come from System Settings
                    $storeName = $systemSettings['store_name'] ?? 'YOUR STUDIO';
                    $storeAddress = $systemSettings['store_address'] ?? '';
                    $storePhone = $systemSettings['store_phone'] ?? '';
                    $storeInstagram = $systemSettings['store_instagram'] ?? '';
                    $receiptHeader = $systemSettings['receipt_header'] ?? '';
                    $receiptFooter = $systemSettings['receipt_footer'] ?? '';
                    $autoPrint = filter_var($systemSettings['auto_print_receipt'] ?? true, FILTER_VALIDATE_BOOLEAN);
                @endphp
                <h1 class="store-name">{{ $storeName }}</h1>
                @if($storeAddress !== '' || $storePhone !== '')
                <div class="store-info">
                    @if($storeAddress !== ''){{ $storeAddress }}@endif
                    @if($storeAddress !== '' && $storePhone !== '')<br>@endif
                    @if($storePhone !== '')Telp. {{ $storePhone }}@endif
                </div>
                @endif
                @if($storeInstagram !== '')
                <div class="social-info">
                    <i class="fab fa-instagram" aria-hidden="true"></i> {{ $storeInstagram }}
                </div>
                @endif
            </div>

            <div class="separator"></div>

            <!-- Transaction Info -->
            <div class="transaction-info">
                <div class="info-line">
                    <div class="info-icon"><i class="far fa-calendar"></i></div>
                    <span class="info-label">Tanggal</span>
                    <span class="info-colon">:</span>
                    <span class="info-value">{{ $transaction->transaction_date->setTimezone('Asia/Jakarta')->format('d-m-Y H:i') }} WIB</span>
                </div>
                <div class="info-line">
                    <div class="info-icon"><i class="fas fa-receipt"></i></div>
                    <span class="info-label">No. Struk</span>
                    <span class="info-colon">:</span>
                    <span class="info-value">{{ $transaction->transaction_code }}</span>
                </div>
                <div class="info-line">
                    <div class="info-icon"><i class="fas fa-user"></i></div>
                    <span class="info-label">Kasir</span>
                    <span class="info-colon">:</span>
                    <span class="info-value">{{ $transaction->cashier->name ?? '-' }}</span>
                </div>
                @if($transaction->customer_name)
                <div class="info-line">
                    <div class="info-icon"><i class="fas fa-user-tag"></i></div>
                    <span class="info-label">Pelanggan</span>
                    <span class="info-colon">:</span>
                    <span class="info-value">{{ $transaction->customer_name }}</span>
                </div>
                @endif
            </div>
            @if($transaction->status === 'cancelled')
            <div class="cancelled-stamp">DIBATALKAN</div>
            @endif

            <!-- Items Header -->
            <div class="items-header">
                <div>
                    <span>Barang</span>
                    <span>Qty</span>
                    <span>Harga</span>
                    <span>Total</span>
                </div>
            </div>

            <!-- Items -->
            <div class="items">
                @foreach($transaction->transactionItems as $item)
                <div class="item">
                    <div class="item-line">
                        <span class="item-name">{{ $item->item_name }}</span>
                        <span class="item-qty">{{ $item->quantity }}</span>
                        <span class="item-price">Rp {{ number_format($item->unit_price, 0, ',', '.') }}</span>
                        <span class="item-total">Rp {{ number_format($item->subtotal, 0, ',', '.') }}</span>
                    </div>
                </div>
                @endforeach
            </div>

            <div class="separator dotted"></div>

            <!-- Total -->
            <div class="totals">
                @if((float) $transaction->discount_amount > 0)
                <div class="sub-line">
                    <span>Subtotal</span>
                    <span>Rp {{ number_format($transaction->subtotal, 0, ',', '.') }}</span>
                </div>
                <div class="sub-line">
                    <span>Diskon</span>
                    <span>- Rp {{ number_format($transaction->discount_amount, 0, ',', '.') }}</span>
                </div>
                @endif
                <div class="total-line">
                    <span class="total-label">TOTAL</span>
                    <span class="total-amount">Rp {{ number_format($transaction->total_amount, 0, ',', '.') }}</span>
                </div>
            </div>

            <!-- Payment Info -->
            <div class="payment-info">
                <span class="payment-label">Pembayaran</span>
                <div class="payment-method">
                    {{ ['cash' => 'TUNAI', 'card' => 'KARTU', 'transfer' => 'TRANSFER', 'qris' => 'QRIS'][$transaction->payment_method] ?? strtoupper($transaction->payment_method) }}
                </div>
            </div>

            <div class="separator"></div>

            <!-- Header text from settings (shown as the slogan) -->
            @if($receiptHeader !== '')
            <div class="slogan">
                "{{ $receiptHeader }}"
            </div>
            @endif

            <!-- Footer -->
            <div class="footer">
                @if($receiptFooter !== '')
                <div class="thank-you">
                    {!! nl2br(e($receiptFooter)) !!}
                </div>
                @endif
                <div class="date-time">
                    Dicetak pada {{ now()->setTimezone('Asia/Jakarta')->format('d-m-Y H:i:s') }} WIB
                </div>
            </div>
            
            <!-- Action Buttons -->
            <div class="action-buttons">
                <button type="button" class="btn-print" onclick="printReceipt()">
                    <i class="fas fa-print" aria-hidden="true"></i>
                    Cetak Struk
                </button>
                <button type="button" class="btn-finish" onclick="finishTransaction()">
                    <i class="fas fa-check" aria-hidden="true"></i>
                    Selesai
                </button>
                <a class="btn-invoice" href="{{ route('kasir.invoice', $transaction->id) }}" target="_blank" rel="noopener">
                    <i class="fas fa-file-invoice" aria-hidden="true"></i>
                    Cetak Invoice (A4)
                </a>
            </div>
        </div>
    </main>

    <script>
        // Auto print after a sale follows System Settings > Cetak Struk Otomatis.
        // A reprint ("Cetak Ulang", ?copy=1) was explicitly requested, so it always opens the print dialog.
        const AUTO_PRINT = @json($autoPrint || (isset($isCopy) && $isCopy));
        window.onload = function() {
            if (!AUTO_PRINT) return;
            setTimeout(() => {
                window.print();
            }, 1000);
        }

        // Print receipt function
        function printReceipt() {
            window.print();
        }

        // Finish: the sale is already saved, this only confirms and goes to the history
        function finishTransaction() {
            const go = () => { window.location.href = '/transaction-history'; };
            if (!window.Swal) return go();
            Swal.fire({
                title: 'Transaksi selesai',
                text: 'Transaksi sudah tersimpan di Riwayat Transaksi.',
                icon: 'success',
                confirmButtonText: 'Buka Riwayat',
                confirmButtonColor: '#5b3a17',
                allowOutsideClick: false
            }).then(go);
        }
    </script>
</body>
</html>
