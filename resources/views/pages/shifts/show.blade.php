@extends('layouts.app', ['class' => 'g-sidenav-show bg-gray-100'])

@php
    $rp = fn ($value) => 'Rp ' . number_format((float) $value, 0, ',', '.');
    // Closed shifts show the figures frozen at closing; open ones the live figures
    $expected = $shift->isOpen() ? $summary['expected_cash'] : $shift->expected_cash;
    $cashSales = $shift->isOpen() ? $summary['cash_sales'] : $shift->cash_sales;
    $nonCashSales = $shift->isOpen() ? $summary['non_cash_sales'] : $shift->non_cash_sales;
    $unpaidSales = $shift->isOpen() ? $summary['unpaid_sales'] : $shift->unpaid_sales;
    $count = $shift->isOpen() ? $summary['transaction_count'] : $shift->transaction_count;
@endphp

@section('content')
    @include('layouts.navbars.auth.topnav', ['title' => 'Detail Shift'])
    <div id="alert">
        @include('components.alert')
    </div>
    <div class="container-fluid py-4">
        <div class="row">
            <div class="col-12">
                <div class="card mb-4">
                    <div class="card-body p-3">
                        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                            <div>
                                <p class="text-xs text-secondary text-uppercase font-weight-bold mb-1">Shift Kasir</p>
                                <h5 class="mb-1">
                                    {{ $shift->user->name ?? '-' }}
                                    <span class="badge badge-sm bg-gradient-{{ $shift->isOpen() ? 'info' : 'secondary' }} align-middle">{{ $shift->isOpen() ? 'Terbuka' : 'Ditutup' }}</span>
                                </h5>
                                <p class="text-sm text-secondary mb-0">
                                    Dibuka {{ $shift->opened_at->format('d M Y H:i') }}
                                    @if($shift->closed_at)
                                        · Ditutup {{ $shift->closed_at->format('d M Y H:i') }}
                                        @if($shift->closedBy && $shift->closed_by !== $shift->user_id)
                                            oleh {{ $shift->closedBy->name }}
                                        @endif
                                    @endif
                                </p>
                                @if($shift->opening_note)
                                    <p class="text-sm mb-0"><span class="text-secondary">Catatan buka:</span> {{ $shift->opening_note }}</p>
                                @endif
                                @if($shift->closing_note)
                                    <p class="text-sm mb-0"><span class="text-secondary">Catatan tutup:</span> {{ $shift->closing_note }}</p>
                                @endif
                            </div>
                            <div class="d-flex gap-2">
                                <button type="button" class="btn btn-outline-secondary btn-sm mb-0" onclick="window.print()">
                                    <i class="fas fa-print me-1"></i> Cetak
                                </button>
                                <a href="{{ route('shifts.index') }}" class="btn btn-secondary btn-sm mb-0">
                                    <i class="fas fa-arrow-left me-1"></i> Kembali
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-lg-7 mb-4">
                <div class="card h-100">
                    <div class="card-header pb-0">
                        <h6 class="mb-0">Rekap Kas</h6>
                        @if($shift->isOpen())
                            <p class="text-xs text-secondary mb-0">Angka berjalan, dikunci saat shift ditutup.</p>
                        @endif
                    </div>
                    <div class="card-body p-3">
                        <table class="table table-sm mb-0">
                            <tbody class="text-sm">
                                <tr>
                                    <td class="ps-0">Modal awal</td>
                                    <td class="text-end">{{ $rp($shift->opening_cash) }}</td>
                                </tr>
                                <tr>
                                    <td class="ps-0">Penjualan tunai</td>
                                    <td class="text-end">+ {{ $rp($cashSales) }}</td>
                                </tr>
                                @foreach($movements as $movement)
                                    <tr>
                                        <td class="ps-0">
                                            {{ \App\Models\CashShiftMovement::TYPES[$movement->type] }} transaksi shift lain
                                            @if($movement->transaction_id)
                                                <a href="{{ route('transaction-history.show', $movement->transaction_id) }}" class="text-xs d-block">{{ $movement->transaction_code }}</a>
                                            @else
                                                <span class="text-xs d-block">{{ $movement->transaction_code }}</span>
                                            @endif
                                        </td>
                                        <td class="text-end">{{ $movement->amount < 0 ? '-' : '+' }} {{ $rp(abs($movement->amount)) }}</td>
                                    </tr>
                                @endforeach
                                <tr class="font-weight-bold">
                                    <td class="ps-0">Uang tunai seharusnya di laci</td>
                                    <td class="text-end">{{ $rp($expected) }}</td>
                                </tr>
                                @unless($shift->isOpen())
                                    <tr>
                                        <td class="ps-0">Uang tunai dihitung</td>
                                        <td class="text-end">{{ $rp($shift->counted_cash) }}</td>
                                    </tr>
                                    <tr class="font-weight-bold">
                                        <td class="ps-0">Selisih</td>
                                        <td class="text-end text-{{ $shift->cash_difference == 0 ? 'success' : 'danger' }}">
                                            {{ \App\Models\CashShift::signedRupiah((float) $shift->cash_difference) }}
                                            <span class="text-xs font-weight-normal d-block">
                                                {{ $shift->cash_difference == 0 ? 'sesuai' : ($shift->cash_difference > 0 ? 'uang lebih' : 'uang kurang') }}
                                            </span>
                                        </td>
                                    </tr>
                                @endunless
                                <tr>
                                    <td class="ps-0 pt-3 text-secondary">Penjualan non-tunai</td>
                                    <td class="text-end pt-3 text-secondary">{{ $rp($nonCashSales) }}</td>
                                </tr>
                                @if($unpaidSales > 0)
                                    <tr>
                                        <td class="ps-0 text-secondary">Invoice belum lunas</td>
                                        <td class="text-end text-secondary">{{ $rp($unpaidSales) }}</td>
                                    </tr>
                                @endif
                                <tr>
                                    <td class="ps-0 text-secondary">Jumlah transaksi</td>
                                    <td class="text-end text-secondary">
                                        {{ number_format($count) }}
                                        @if($summary['cancelled_count'] > 0)
                                            <span class="text-xs">({{ $summary['cancelled_count'] }} dibatalkan, tidak dihitung)</span>
                                        @endif
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="col-lg-5 mb-4">
                <div class="card mb-4">
                    <div class="card-header pb-0">
                        <h6 class="mb-0">Per Metode Bayar</h6>
                    </div>
                    <div class="card-body p-3">
                        <table class="table table-sm mb-0">
                            <tbody class="text-sm">
                                @foreach($summary['by_method'] as $method)
                                    <tr>
                                        <td class="ps-0">{{ $method['label'] }}</td>
                                        <td class="text-center text-secondary">{{ $method['count'] }}x</td>
                                        <td class="text-end">{{ $rp($method['total']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>

                @if($shift->isOpen())
                    <div class="card">
                        <div class="card-header pb-0">
                            <h6 class="mb-0">Tutup Shift</h6>
                            <p class="text-xs text-secondary mb-0">Hitung semua uang tunai di laci (termasuk modal awal).</p>
                        </div>
                        <div class="card-body p-3">
                            <form method="POST" action="{{ route('shifts.close', $shift) }}"
                                  onsubmit="return salesSent() && confirmButtonSubmit(this.querySelector('button[type=submit]'), 'Tutup shift ini? Angka rekap akan dikunci.', 'Tutup Shift')">
                                @csrf
                                <div class="mb-3">
                                    <label for="counted_cash" class="form-label">Uang tunai di laci (Rp)</label>
                                    <input type="number" min="0" step="1" name="counted_cash" id="counted_cash"
                                           class="form-control @error('counted_cash') is-invalid @enderror"
                                           value="{{ old('counted_cash') }}" required>
                                    @error('counted_cash')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    <p class="text-xs mt-1 mb-0" id="differencePreview"></p>
                                </div>
                                <div class="mb-3">
                                    <label for="closing_note" class="form-label">Catatan (opsional)</label>
                                    <textarea name="closing_note" id="closing_note" rows="2" maxlength="500" class="form-control"
                                              placeholder="Misal: alasan selisih">{{ old('closing_note') }}</textarea>
                                </div>
                                <button type="submit" class="btn btn-danger btn-sm mb-0">
                                    <i class="fas fa-stop me-1"></i> Tutup Shift
                                </button>
                            </form>
                        </div>
                    </div>
                @endif
            </div>
        </div>

        <div class="row">
            <div class="col-12">
                <div class="card mb-4">
                    <div class="card-header pb-0">
                        <h6 class="mb-0">Transaksi dalam Shift</h6>
                    </div>
                    <div class="card-body px-0 pt-0 pb-2">
                        <div class="table-responsive p-0">
                            <table class="table align-items-center mb-0">
                                <thead>
                                    <tr>
                                        <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Kode</th>
                                        <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7 ps-2">Waktu</th>
                                        <th class="text-center text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Metode</th>
                                        <th class="text-center text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Status</th>
                                        <th class="text-end text-uppercase text-secondary text-xxs font-weight-bolder opacity-7 pe-4">Total</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($transactions as $transaction)
                                        <tr>
                                            <td class="ps-4">
                                                <a href="{{ route('transaction-history.show', $transaction) }}" class="text-sm font-weight-bold">{{ $transaction->transaction_code }}</a>
                                            </td>
                                            <td class="text-xs">{{ $transaction->transaction_date->format('d M Y H:i') }}</td>
                                            <td class="text-center text-xs">{{ \App\Models\CashShift::PAYMENT_METHODS[$transaction->payment_method] ?? $transaction->payment_method }}</td>
                                            <td class="text-center">
                                                @if($transaction->status === 'cancelled')
                                                    <span class="badge badge-sm bg-gradient-danger">Dibatalkan</span>
                                                @elseif($transaction->payment_status === 'unpaid')
                                                    <span class="badge badge-sm bg-gradient-warning">Belum Lunas</span>
                                                @else
                                                    <span class="badge badge-sm bg-gradient-success">Selesai</span>
                                                @endif
                                            </td>
                                            <td class="text-end text-sm pe-4 {{ $transaction->status === 'cancelled' ? 'text-decoration-line-through text-secondary' : '' }}">{{ $rp($transaction->total_amount) }}</td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="5" class="text-center py-4 text-sm text-secondary">Belum ada transaksi di shift ini.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div class="card-footer d-flex justify-content-center">
                        {{ $transactions->links() }}
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@if($shift->isOpen())
@push('scripts')
<script>
(function () {
    const input = document.getElementById('counted_cash');
    const preview = document.getElementById('differencePreview');
    const expected = {{ (float) $expected }};
    function update() {
        if (input.value === '') { preview.textContent = ''; return; }
        const diff = Number(input.value) - expected;
        const abs = Math.abs(diff).toLocaleString('id-ID');
        preview.className = 'text-xs mt-1 mb-0 font-weight-bold text-' + (diff === 0 ? 'success' : 'danger');
        preview.textContent = diff === 0 ? 'Sesuai dengan yang seharusnya'
            : (diff > 0 ? 'Lebih Rp ' + abs : 'Kurang Rp ' + abs);
    }
    input.addEventListener('input', update);
    update();

    // Sales still waiting in this browser belong in the count: send them first, then show the new figures
    const own = {{ $shift->user_id === auth()->id() ? 'true' : 'false' }};
    const waiting = function () {
        const s = KasirOffline.status();
        return own && (s.pending > 0 || s.shiftPending);
    };
    let hadWaiting = waiting();
    document.addEventListener('kasir-offline:changed', function () {
        if (hadWaiting && !waiting()) location.reload();
        hadWaiting = waiting();
    });
    window.salesSent = function () {
        if (!waiting()) return true;
        KasirOffline.syncQueue();
        Swal.fire('Masih ada transaksi offline', 'Transaksi di perangkat ini sedang dikirim. Tunggu sampai terkirim, lalu tutup shift dengan angka yang baru.', 'info');
        return false;
    };
})();
</script>
@endpush
@endif
