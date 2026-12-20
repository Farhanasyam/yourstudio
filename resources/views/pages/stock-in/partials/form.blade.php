{{-- Fields of the Tambah / Edit Stok Masuk form. $stockIn is null when adding. --}}
@php
    $savedLines = $stockIn
        ? $stockIn->details->map(fn ($d) => ['item_id' => $d->item_id, 'quantity' => $d->quantity, 'purchase_price' => (float) $d->purchase_price])->all()
        : [];
    $lines = array_values(old('items', $savedLines));
    // With a single supplier there is nothing to choose
    $supplierId = old('supplier_id', $stockIn?->supplier_id ?? ($suppliers->count() === 1 ? $suppliers->first()->id : null));
@endphp
<div class="row">
    <div class="col-md-4">
        <div class="form-group">
            <label for="supplier_id" class="form-control-label">Supplier</label>
            <select class="form-select @error('supplier_id') is-invalid @enderror" id="supplier_id" name="supplier_id" required>
                <option value="">Pilih supplier</option>
                @foreach($suppliers as $supplier)
                    <option value="{{ $supplier->id }}" @selected($supplierId == $supplier->id)>{{ $supplier->name }}</option>
                @endforeach
            </select>
        </div>
    </div>
    <div class="col-md-4">
        <div class="form-group">
            <label for="location" class="form-control-label">Masuk ke</label>
            <select class="form-select" id="location" name="location" required>
                @foreach(\App\Models\ItemStock::LOCATIONS as $value => $label)
                    <option value="{{ $value }}" @selected(old('location', $stockIn?->location ?? \App\Models\ItemStock::OFFLINE) === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
    </div>
    <div class="col-md-4">
        <div class="form-group">
            <label for="transaction_date" class="form-control-label">Tanggal</label>
            <input type="date" class="form-control @error('transaction_date') is-invalid @enderror" id="transaction_date" name="transaction_date"
                   value="{{ old('transaction_date', $stockIn?->transaction_date->format('Y-m-d') ?? date('Y-m-d')) }}" required>
        </div>
    </div>
</div>

<x-item-lines :headers="['Jumlah', 'Harga beli satuan (Rp)', 'Subtotal']" />

<div class="form-group mt-3">
    <label for="notes" class="form-control-label">Catatan <span class="text-muted">(opsional)</span></label>
    <input type="text" class="form-control" id="notes" name="notes" value="{{ old('notes', $stockIn?->notes) }}" placeholder="Contoh: nomor nota supplier">
</div>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
    <h5 class="mb-0">Total <span id="total-amount">Rp 0</span></h5>
    <div class="d-flex gap-2">
        <a href="{{ route('stock-in.index') }}" class="btn btn-secondary mb-0">Batal</a>
        <button type="submit" class="btn btn-primary mb-0">Simpan Stok Masuk</button>
    </div>
</div>

@push('scripts')
@include('pages.stock-in.partials.new-item')
<script>
    (function () {
        const rupiah = n => 'Rp ' + Math.round(n).toLocaleString('id-ID');

        ItemLines({
            items: @json($items),
            lines: @json($lines),
            cells: function (item, line, field) {
                const name = ItemLines.escape(item.name);
                return `
                    <td><input type="number" class="form-control qty" name="${field('quantity')}" min="1" step="1" inputmode="numeric" required
                               value="${ItemLines.escape(line.quantity ?? 1)}" aria-label="Jumlah ${name}"></td>
                    <td><input type="number" class="form-control price" name="${field('purchase_price')}" min="0" step="0.01" inputmode="decimal" required
                               value="${ItemLines.escape(line.purchase_price ?? (item.cost || ''))}" aria-label="Harga beli ${name}"></td>
                    <td class="subtotal text-sm"></td>`;
            },
            onAgain: function (row) { // scanned again: one more
                const qty = row.querySelector('.qty');
                qty.value = (parseInt(qty.value, 10) || 0) + 1;
            },
            onNew: (text, isBarcode, added) => newItem(text, isBarcode, (item, cost) => added(item, { purchase_price: cost })),
            onChange: function (rows) {
                let total = 0;
                rows.forEach(function ({ row }) {
                    const subtotal = (row.querySelector('.qty').value || 0) * (row.querySelector('.price').value || 0);
                    row.querySelector('.subtotal').textContent = rupiah(subtotal);
                    total += subtotal;
                });
                document.getElementById('total-amount').textContent = rupiah(total);
            }
        }).focus();
    })();
</script>
@endpush
