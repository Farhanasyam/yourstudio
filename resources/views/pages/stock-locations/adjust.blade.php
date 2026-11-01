@extends('layouts.app', ['class' => 'g-sidenav-show bg-gray-100'])

@section('content')
    @include('layouts.navbars.auth.topnav', ['title' => 'Penyesuaian Stok Gudang & Online'])
    <div id="alert">
        @include('components.alert')
    </div>
    <div class="container-fluid py-4">
        <div class="card mb-4">
            <div class="card-header pb-0">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="mb-0">Penyesuaian / Stok Opname Gudang & Online</h6>
                        <p class="text-xs text-secondary mb-0">Untuk stok Offline (Toko) gunakan menu <a href="{{ route('stock-adjustments.create') }}">Stock Adjustment</a>.</p>
                    </div>
                    <a href="{{ route('stock-locations.index') }}" class="btn btn-secondary btn-sm mb-0"><i class="fas fa-arrow-left"></i> Kembali</a>
                </div>
            </div>
            <div class="card-body">
                @if ($errors->any())
                    <div class="alert alert-danger text-white">{{ $errors->first() }}</div>
                @endif
                <form action="{{ route('stock-locations.adjust') }}" method="POST">
                    @csrf
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="form-control-label" for="item_id">Barang <span class="text-danger">*</span></label>
                                <select class="form-control" id="item_id" name="item_id" required>
                                    <option value="">Pilih barang</option>
                                    @foreach($items as $item)
                                        <option value="{{ $item->id }}" data-gudang_atas="{{ (int) $item->gudang_atas_stock }}" data-online="{{ (int) $item->online_stock }}"
                                            {{ old('item_id', $selected) == $item->id ? 'selected' : '' }}>
                                            {{ $item->name }} ({{ $item->sku }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="form-control-label" for="location">Lokasi <span class="text-danger">*</span></label>
                                <select class="form-control" id="location" name="location" required>
                                    @foreach([\App\Models\ItemStock::GUDANG_ATAS, \App\Models\ItemStock::ONLINE] as $loc)
                                        <option value="{{ $loc }}" {{ old('location', $location) === $loc ? 'selected' : '' }}>{{ \App\Models\ItemStock::label($loc) }}</option>
                                    @endforeach
                                </select>
                                <small class="text-muted">Stok saat ini: <span id="current-stock" class="font-weight-bold">-</span></small>
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="form-control-label" for="type">Jenis <span class="text-danger">*</span></label>
                                <select class="form-control" id="type" name="type" required>
                                    <option value="increase" {{ old('type') === 'increase' ? 'selected' : '' }}>Tambah (+), mis. barang datang ke gudang</option>
                                    <option value="decrease" {{ old('type') === 'decrease' ? 'selected' : '' }}>Kurangi (−), mis. rusak / hilang</option>
                                    <option value="set" {{ old('type') === 'set' ? 'selected' : '' }}>Stok opname: isi jumlah hasil hitung</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="form-control-label" for="quantity">Jumlah <span class="text-danger">*</span></label>
                                <input type="number" class="form-control" id="quantity" name="quantity" min="0" value="{{ old('quantity') }}" required>
                                <small class="text-muted">Stok setelah disimpan: <span id="stock-after" class="font-weight-bold">-</span></small>
                            </div>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-control-label" for="notes">Catatan</label>
                        <input type="text" class="form-control" id="notes" name="notes" maxlength="255" value="{{ old('notes') }}">
                    </div>
                    <div class="d-flex justify-content-end">
                        <button type="submit" class="btn btn-primary">Simpan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const item = document.getElementById('item_id');
            const location = document.getElementById('location');
            const type = document.getElementById('type');
            const qty = document.getElementById('quantity');
            const current = document.getElementById('current-stock');
            const after = document.getElementById('stock-after');

            function update() {
                const option = item.options[item.selectedIndex];
                if (!option || !option.value) {
                    current.textContent = after.textContent = '-';
                    return;
                }
                const stock = parseInt(option.dataset[location.value] || 0);
                const n = parseInt(qty.value || 0);
                current.textContent = stock;
                const result = type.value === 'set' ? n : (type.value === 'increase' ? stock + n : stock - n);
                after.textContent = qty.value === '' ? '-' : result;
                after.className = 'font-weight-bold ' + (result < 0 ? 'text-danger' : '');
            }

            [item, location, type].forEach(el => el.addEventListener('change', update));
            qty.addEventListener('input', update);
            update();
        });
    </script>
@endsection
