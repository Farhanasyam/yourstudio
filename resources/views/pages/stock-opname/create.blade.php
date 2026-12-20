@extends('layouts.app', ['class' => 'g-sidenav-show bg-gray-100'])

@section('content')
    @include('layouts.navbars.auth.topnav', ['title' => 'Opname & Penyesuaian Stok'])
    <div id="alert">
        @include('components.alert')
    </div>
    @php
        $lines = array_values(old('items', $selected ? [['item_id' => $selected]] : []));
    @endphp
    <div class="container-fluid py-4">
        <div class="card mb-4">
            <div class="card-header pb-0">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <h6 class="mb-0">Opname & Penyesuaian Stok</h6>
                    <a href="{{ route('stock-adjustments.index') }}" class="btn btn-outline-primary btn-sm mb-0">Riwayat penyesuaian toko</a>
                </div>
            </div>
            <div class="card-body">
                <form action="{{ route('stock-opname.store') }}" method="POST">
                    @csrf
                    <div class="row">
                        <div class="col-md-4">
                            <div class="form-group">
                                <label for="location" class="form-control-label">Lokasi</label>
                                <select class="form-select" id="location" name="location" required>
                                    @foreach(\App\Models\ItemStock::LOCATIONS as $value => $label)
                                        <option value="{{ $value }}" @selected(old('location', $location) === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label for="reason" class="form-control-label">Kenapa stok diubah?</label>
                                <select class="form-select" id="reason" name="reason" required aria-describedby="reasonHelp">
                                    @foreach(\App\Models\StockAdjustment::REASONS as $value => $label)
                                        <option value="{{ $value }}" data-mode="{{ $modes[$value] }}" @selected(old('reason', 'correction') === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                                <small class="text-muted" id="reasonHelp"></small>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label for="notes" class="form-control-label">Catatan <span class="text-muted">(opsional)</span></label>
                                <input type="text" class="form-control" id="notes" name="notes" maxlength="200" value="{{ old('notes') }}">
                            </div>
                        </div>
                    </div>

                    <x-item-lines :headers="['Stok tercatat', 'Jumlah', 'Hasilnya']" />

                    <div class="d-flex justify-content-end">
                        <button type="submit" class="btn btn-primary mb-0">Simpan Stok</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
    (function () {
        const place = document.getElementById('location');
        const reason = document.getElementById('reason');
        const HELP = {
            set: 'Ketik jumlah fisik yang Anda hitung. Selisihnya dihitung otomatis.',
            take: 'Ketik berapa yang berkurang.',
            add: 'Ketik berapa yang bertambah.'
        };

        const lines = ItemLines({
            items: @json($items),
            lines: @json($lines),
            cells: function (item, line, field) {
                return `
                    <td><div><span class="now text-sm font-weight-bold"></span> <span class="text-xs text-secondary">${ItemLines.escape(item.unit)}</span>
                        <input type="hidden" class="seen" name="${field('stock_seen')}"></div></td>
                    <td><input type="number" class="form-control qty" name="${field('quantity')}" step="1" inputmode="numeric" required
                               value="${ItemLines.escape(line.quantity)}" aria-label="Jumlah ${ItemLines.escape(item.name)}"></td>
                    <td class="result text-sm"></td>`;
            },
            onChange: function (rows) {
                const mode = reason.selectedOptions[0].dataset.mode;
                document.getElementById('reasonHelp').textContent = HELP[mode];

                rows.forEach(function ({ row, item }) {
                    const stock = item.stock[place.value];
                    const input = row.querySelector('.qty');
                    const result = row.querySelector('.result');
                    const n = parseInt(input.value, 10);
                    input.min = mode === 'set' ? 0 : 1;
                    row.querySelector('.now').textContent = stock;
                    row.querySelector('.seen').value = stock;

                    const after = mode === 'set' ? n : (mode === 'take' ? stock - n : stock + n);
                    const short = mode === 'take' && after < 0;
                    result.classList.toggle('text-danger', short);
                    if (isNaN(n)) result.textContent = '';
                    else if (short) result.textContent = 'Stok tidak cukup';
                    else if (after === stock) result.textContent = 'Cocok';
                    else result.textContent = `${stock} → ${after} (${after > stock ? '+' : ''}${after - stock})`;
                });
            }
        });
        place.addEventListener('change', lines.refresh);
        reason.addEventListener('change', lines.refresh);
        lines.focus();
    })();
</script>
@endpush
