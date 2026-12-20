@extends('layouts.app', ['class' => 'g-sidenav-show bg-gray-100'])

@section('content')
    @include('layouts.navbars.auth.topnav', ['title' => 'Pindah Stok'])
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
                    <h6 class="mb-0">Pindah Stok</h6>
                    <a href="{{ route('stock-transfers.index') }}" class="btn btn-outline-primary btn-sm mb-0">Riwayat pindah stok</a>
                </div>
            </div>
            <div class="card-body">
                <form action="{{ route('stock-transfers.store') }}" method="POST">
                    @csrf
                    <div class="row">
                        @foreach(['from_location' => ['Dari', $from], 'to_location' => ['Ke', $to]] as $name => [$text, $default])
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label class="form-control-label" for="{{ $name }}">{{ $text }}</label>
                                    <select class="form-select" id="{{ $name }}" name="{{ $name }}" required>
                                        @foreach(\App\Models\ItemStock::LOCATIONS as $value => $label)
                                            <option value="{{ $value }}" @selected(old($name, $default) === $value)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                        @endforeach
                        <div class="col-md-4">
                            <div class="form-group">
                                <label class="form-control-label" for="transfer_date">Tanggal</label>
                                <input type="date" class="form-control" id="transfer_date" name="transfer_date" value="{{ old('transfer_date', date('Y-m-d')) }}" required>
                            </div>
                        </div>
                    </div>

                    <x-item-lines :headers="['Jumlah', 'Stok sesudahnya']" />

                    <div class="form-group mt-3">
                        <label class="form-control-label" for="notes">Catatan <span class="text-muted">(opsional)</span></label>
                        <input type="text" class="form-control" id="notes" name="notes" maxlength="1000" value="{{ old('notes') }}">
                    </div>

                    <div class="d-flex justify-content-end">
                        <button type="submit" class="btn btn-primary mb-0">Simpan Pindah Stok</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
    (function () {
        const from = document.getElementById('from_location');
        const to = document.getElementById('to_location');
        const labels = @json(\App\Models\ItemStock::LOCATIONS);

        const lines = ItemLines({
            items: @json($items),
            lines: @json($lines),
            cells: function (item, line, field) {
                return `
                    <td><input type="number" class="form-control qty" name="${field('quantity')}" min="1" step="1" inputmode="numeric" required
                               value="${ItemLines.escape(line.quantity ?? 1)}" aria-label="Jumlah ${ItemLines.escape(item.name)}"></td>
                    <td class="preview text-sm"></td>`;
            },
            onAgain: function (row) { // scanned again: one more
                const qty = row.querySelector('.qty');
                qty.value = (parseInt(qty.value, 10) || 0) + 1;
            },
            onChange: function (rows) {
                to.setCustomValidity(from.value === to.value ? 'Tujuan harus berbeda dengan asal.' : '');
                rows.forEach(function ({ row, item }) {
                    const qty = row.querySelector('.qty');
                    const preview = row.querySelector('.preview');
                    const n = parseInt(qty.value, 10) || 0;
                    const left = item.stock[from.value] - n;
                    qty.classList.toggle('is-invalid', left < 0);
                    preview.classList.toggle('text-danger', left < 0);
                    preview.textContent = left < 0
                        ? `${labels[from.value]} hanya ada ${item.stock[from.value]}`
                        : `${labels[from.value]}: ${left} · ${labels[to.value]}: ${item.stock[to.value] + n}`;
                });
            }
        });
        from.addEventListener('change', lines.refresh);
        to.addEventListener('change', lines.refresh);
        lines.focus();
    })();
</script>
@endpush
