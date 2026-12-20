@extends('layouts.app', ['class' => 'g-sidenav-show bg-gray-100'])

@section('content')
    @include('layouts.navbars.auth.topnav', ['title' => 'Detail Transaksi'])
    
    <div class="container-fluid py-4">
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-header pb-0">
                        <div class="d-lg-flex">
                            <div>
                                <h5 class="mb-0">Detail Transaksi</h5>
                                <p class="text-sm mb-0">{{ $transaction->transaction_code }}</p>
                            </div>
                            <div class="ms-auto my-auto mt-lg-0 mt-4">
                                <div class="ms-auto my-auto">
                                    <a href="/transaction-history" class="btn btn-outline-secondary btn-sm mb-0">
                                        <i class="fas fa-arrow-left me-1"></i> Kembali
                                    </a>
                                    <a href="/kasir/receipt/{{ $transaction->id }}" target="_blank" class="btn bg-gradient-primary btn-sm mb-0">
                                        <i class="fas fa-print me-1"></i> Cetak Struk
                                    </a>
                                    <a href="/kasir/receipt/{{ $transaction->id }}?copy=1" target="_blank" class="btn bg-gradient-warning btn-sm mb-0">
                                        <i class="fas fa-copy me-1"></i> Cetak Ulang
                                    </a>
                                    <a href="{{ route('kasir.invoice', $transaction->id) }}" target="_blank" class="btn bg-gradient-dark btn-sm mb-0">
                                        <i class="fas fa-file-invoice me-1"></i> Cetak Invoice
                                    </a>
                                    @if($transaction->status === 'completed' && !auth()->user()->isKasir())
                                    <form action="{{ route('transaction-history.cancel', $transaction->id) }}" method="POST" class="d-inline" id="cancelTransactionForm">
                                        @csrf
                                        <input type="hidden" name="cancel_reason" id="cancelReasonInput">
                                        <button type="button" class="btn btn-outline-danger btn-sm mb-0" onclick="confirmCancelTransaction()">
                                            <i class="fas fa-ban me-1"></i> Batalkan Transaksi
                                        </button>
                                    </form>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="card-body">
                        @if(session('success'))
                            <div class="alert alert-success text-white">
                                <i class="fas fa-check-circle me-2"></i>
                                {{ session('success') }}
                            </div>
                        @endif
                        @if(session('error'))
                            <div class="alert alert-danger text-white">
                                <i class="fas fa-exclamation-circle me-2"></i>
                                {{ session('error') }}
                            </div>
                        @endif
                        @error('cancel_reason')
                            <div class="alert alert-danger text-white">{{ $message }}</div>
                        @enderror

                        @if($transaction->status === 'cancelled')
                            <div class="alert alert-danger text-white">
                                <i class="fas fa-ban me-2"></i>
                                <strong>Transaksi dibatalkan</strong>
                                @if($transaction->cancelled_at)
                                    pada {{ $transaction->cancelled_at->format('d/m/Y H:i') }}
                                @endif
                                @if($transaction->cancelledBy)
                                    oleh {{ $transaction->cancelledBy->name }}
                                @endif
                                @if($transaction->cancel_reason)
                                    <br>Alasan: {{ $transaction->cancel_reason }}
                                @endif
                                <br><span class="text-sm">Stok barang sudah dikembalikan. Transaksi ini tidak dihitung di laporan penjualan.</span>
                            </div>
                        @endif

                        <div class="row">
                            <!-- Transaction Info -->
                            <div class="col-md-6">
                                <h6 class="text-uppercase text-sm font-weight-bolder mb-3">Informasi Transaksi</h6>
                                <div class="row">
                                    <div class="col-4">
                                        <p class="text-sm font-weight-bold mb-1">Kode Transaksi:</p>
                                    </div>
                                    <div class="col-8">
                                        <p class="text-sm mb-1">{{ $transaction->transaction_code }}
                                            @if($transaction->is_offline)<span class="badge badge-sm bg-gradient-secondary ms-1">Offline</span>@endif
                                            @if($transaction->needs_review)<span class="badge badge-sm bg-gradient-danger ms-1">Perlu dicek</span>@endif</p>
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-4">
                                        <p class="text-sm font-weight-bold mb-1">Tanggal & Waktu:</p>
                                    </div>
                                    <div class="col-8">
                                        <p class="text-sm mb-1">{{ $transaction->transaction_date->format('d/m/Y H:i:s') }}</p>
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-4">
                                        <p class="text-sm font-weight-bold mb-1">Kasir:</p>
                                    </div>
                                    <div class="col-8">
                                        <p class="text-sm mb-1">
                                            @if($transaction->cashier)
                                                {{ $transaction->cashier->name }}
                                            @else
                                                <span class="text-danger">Kasir tidak ditemukan</span>
                                            @endif
                                        </p>
                                    </div>
                                </div>
                                @if($transaction->customer_name)
                                <div class="row">
                                    <div class="col-4">
                                        <p class="text-sm font-weight-bold mb-1">Pelanggan:</p>
                                    </div>
                                    <div class="col-8">
                                        <p class="text-sm mb-1">{{ $transaction->customer_name }}</p>
                                    </div>
                                </div>
                                @endif
                                <div class="row">
                                    <div class="col-4">
                                        <p class="text-sm font-weight-bold mb-1">Status:</p>
                                    </div>
                                    <div class="col-8">
                                        @php
                                            $statusColors = [
                                                'completed' => 'bg-gradient-success',
                                                'pending' => 'bg-gradient-warning',
                                                'cancelled' => 'bg-gradient-danger'
                                            ];
                                            $statusLabels = ['completed' => 'Selesai', 'pending' => 'Pending', 'cancelled' => 'Dibatalkan'];
                                        @endphp
                                        <span class="badge badge-sm {{ $statusColors[$transaction->status] ?? 'bg-gradient-secondary' }}">
                                            {{ $statusLabels[$transaction->status] ?? ucfirst($transaction->status) }}
                                        </span>
                                    </div>
                                </div>
                                @if($transaction->notes)
                                <div class="row">
                                    <div class="col-4">
                                        <p class="text-sm font-weight-bold mb-1">Catatan:</p>
                                    </div>
                                    <div class="col-8">
                                        <p class="text-sm mb-1 {{ $transaction->needs_review ? 'text-danger' : '' }}">{!! nl2br(e($transaction->notes)) !!}</p>
                                    </div>
                                </div>
                                @endif
                            </div>

                            <!-- Payment Info -->
                            <div class="col-md-6">
                                <h6 class="text-uppercase text-sm font-weight-bolder mb-3">Informasi Pembayaran</h6>
                                <div class="row">
                                    <div class="col-4">
                                        <p class="text-sm font-weight-bold mb-1">Metode Bayar:</p>
                                    </div>
                                    <div class="col-8">
                                        @php
                                            $paymentColors = [
                                                'cash' => 'bg-gradient-success',
                                                'card' => 'bg-gradient-info',
                                                'transfer' => 'bg-gradient-warning',
                                                'qris' => 'bg-gradient-primary'
                                            ];
                                        @endphp
                                        <span class="badge badge-sm {{ $paymentColors[$transaction->payment_method] ?? 'bg-gradient-secondary' }}">
                                            {{ strtoupper($transaction->payment_method) }}
                                        </span>
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-4">
                                        <p class="text-sm font-weight-bold mb-1">Subtotal:</p>
                                    </div>
                                    <div class="col-8">
                                        <p class="text-sm mb-1">Rp {{ number_format($transaction->subtotal, 0, ',', '.') }}</p>
                                    </div>
                                </div>
                                @if($transaction->discount_amount > 0)
                                <div class="row">
                                    <div class="col-4">
                                        <p class="text-sm font-weight-bold mb-1">Diskon:</p>
                                    </div>
                                    <div class="col-8">
                                        <p class="text-sm mb-1 text-danger">-Rp {{ number_format($transaction->discount_amount, 0, ',', '.') }}</p>
                                    </div>
                                </div>
                                @endif
                                @if($transaction->tax_amount > 0)
                                <div class="row">
                                    <div class="col-4">
                                        <p class="text-sm font-weight-bold mb-1">Pajak:</p>
                                    </div>
                                    <div class="col-8">
                                        <p class="text-sm mb-1">Rp {{ number_format($transaction->tax_amount, 0, ',', '.') }}</p>
                                    </div>
                                </div>
                                @endif
                                <div class="row">
                                    <div class="col-4">
                                        <p class="text-sm font-weight-bold mb-1">Total:</p>
                                    </div>
                                    <div class="col-8">
                                        <p class="text-sm mb-1 font-weight-bold text-success">Rp {{ number_format($transaction->total_amount, 0, ',', '.') }}</p>
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-4">
                                        <p class="text-sm font-weight-bold mb-1">Dibayar:</p>
                                    </div>
                                    <div class="col-8">
                                        <p class="text-sm mb-1">Rp {{ number_format($transaction->paid_amount, 0, ',', '.') }}</p>
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-4">
                                        <p class="text-sm font-weight-bold mb-1">Kembalian:</p>
                                    </div>
                                    <div class="col-8">
                                        <p class="text-sm mb-1">Rp {{ number_format($transaction->change_amount, 0, ',', '.') }}</p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <hr class="my-4">

                        <!-- Transaction Items -->
                        <h6 class="text-uppercase text-sm font-weight-bolder mb-3">Detail Barang</h6>
                        <div class="table-responsive">
                            <table class="table align-items-center mb-0">
                                <thead>
                                    <tr>
                                        <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Barang</th>
                                        <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7 ps-2">SKU</th>
                                        <th class="text-center text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Harga Satuan</th>
                                        <th class="text-center text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Qty</th>
                                        <th class="text-center text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Diskon</th>
                                        <th class="text-center text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Subtotal</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($transaction->transactionItems as $item)
                                    <tr>
                                        <td>
                                            <div class="d-flex px-2 py-1">
                                                <div class="d-flex flex-column justify-content-center">
                                                    <h6 class="mb-0 text-sm">{{ $item->item_name }}</h6>
                                                    @if($item->barcode_scanned)
                                                    <p class="text-xs text-secondary mb-0">Barcode: {{ $item->barcode_scanned }}</p>
                                                    @endif
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <p class="text-xs font-weight-bold mb-0">{{ $item->item_sku }}</p>
                                        </td>
                                        <td class="align-middle text-center">
                                            <span class="text-secondary text-xs font-weight-bold">Rp {{ number_format($item->unit_price, 0, ',', '.') }}</span>
                                        </td>
                                        <td class="align-middle text-center">
                                            <span class="text-secondary text-xs font-weight-bold">{{ $item->quantity }}</span>
                                        </td>
                                        <td class="align-middle text-center">
                                            @if($item->discount_per_item > 0)
                                            <span class="text-danger text-xs font-weight-bold">-Rp {{ number_format($item->discount_per_item, 0, ',', '.') }}</span>
                                            @else
                                            <span class="text-secondary text-xs">-</span>
                                            @endif
                                        </td>
                                        <td class="align-middle text-center">
                                            <span class="text-secondary text-xs font-weight-bold">Rp {{ number_format($item->subtotal, 0, ',', '.') }}</span>
                                        </td>
                                    </tr>
                                    @endforeach
                                </tbody>
                                <tfoot>
                                    <tr class="bg-light">
                                        <td colspan="4" class="text-end font-weight-bold">Jumlah Barang:</td>
                                        <td class="text-center font-weight-bold">{{ $transaction->transactionItems->sum('quantity') }}</td>
                                        <td class="text-center font-weight-bold text-success">Rp {{ number_format($transaction->subtotal, 0, ',', '.') }}</td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('js')
<script>
    function confirmCancelTransaction() {
        Swal.fire({
            title: 'Batalkan transaksi?',
            html: 'Transaksi <b>{{ $transaction->transaction_code }}</b> akan ditandai <b>dibatalkan</b>, stok barang dikembalikan, dan tidak dihitung di laporan.<br><br>Tuliskan alasannya:',
            input: 'text',
            inputPlaceholder: 'Contoh: barang dikembalikan pelanggan',
            inputAttributes: { maxlength: 255 },
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#b83a35',
            confirmButtonText: 'Ya, batalkan',
            cancelButtonText: 'Tidak',
            reverseButtons: true,
            inputValidator: (value) => !value.trim() ? 'Alasan wajib diisi' : undefined
        }).then(function (result) {
            if (!result.isConfirmed) return;
            document.getElementById('cancelReasonInput').value = result.value.trim();
            document.getElementById('cancelTransactionForm').submit();
        });
    }
</script>
@endpush
