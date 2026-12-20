{{--
    Scan / search box and the table it fills (public/assets/js/item-lines.js).
    $headers: column titles between "Barang" and the remove button.
--}}
@props(['headers'])

<div class="form-group mb-2">
    <div class="d-flex justify-content-between align-items-end flex-wrap gap-2">
        <label for="itemSearch" class="form-control-label">Scan barcode, atau ketik nama / SKU</label>
        <a href="{{ route('items.create') }}" target="_blank" rel="noopener" id="itemAddNew" class="text-sm mb-2"
           data-items-url="{{ route('stock-locations.items') }}">Barang belum terdaftar? Tambah barang baru</a>
    </div>
    <div class="position-relative">
        <input type="text" id="itemSearch" class="form-control form-control-lg" autocomplete="off" autofocus
               role="combobox" aria-autocomplete="list" aria-controls="itemResults" aria-expanded="false">
        <div id="itemResults" class="item-results d-none" role="listbox" aria-label="Hasil pencarian barang"></div>
    </div>
    <p id="itemSearchStatus" class="text-sm text-secondary mb-0 mt-1" role="status"></p>
</div>

@if($errors->any())
    <div class="alert alert-danger text-white" role="alert">
        @foreach(collect($errors->all())->unique() as $error)
            <div>{{ $error }}</div>
        @endforeach
    </div>
@endif

<div class="table-responsive">
    <table class="table align-items-center mb-2">
        <thead>
            <tr>
                <th class="text-secondary text-xs font-weight-bolder">Barang</th>
                @foreach($headers as $header)
                    <th class="text-secondary text-xs font-weight-bolder">{{ $header }}</th>
                @endforeach
                <th></th>
            </tr>
        </thead>
        <tbody id="itemRows"></tbody>
    </table>
</div>
<p id="itemRowsEmpty" class="text-sm text-secondary text-center py-4 mb-0">Belum ada barang. Scan atau cari barang di atas.</p>

<style>
    .item-results { position: absolute; left: 0; right: 0; top: calc(100% + 4px); z-index: 1050; max-height: 340px; overflow-y: auto;
        background: var(--ys-surface); border: 1px solid var(--ys-line); border-radius: var(--ys-radius); box-shadow: 0 12px 28px rgba(0, 0, 0, .12); }
    .item-result { padding: 10px 14px; border-bottom: 1px solid var(--ys-line); cursor: pointer; }
    .item-result:last-child { border-bottom: 0; }
    .item-result.active, .item-result[role="option"]:hover { background: var(--ys-brand-soft); }
    #itemSearchStatus { min-height: 1.5em; }
    #itemRows input[type="number"] { width: 100%; min-width: 90px; max-width: 160px; }
</style>

@push('scripts')
<script src="/assets/js/item-lines.js?v={{ filemtime(public_path('assets/js/item-lines.js')) }}"></script>
@endpush
