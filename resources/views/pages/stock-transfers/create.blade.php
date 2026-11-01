@extends('layouts.app', ['class' => 'g-sidenav-show bg-gray-100'])

@section('content')
    @include('layouts.navbars.auth.topnav', ['title' => 'Pindah Stok'])
    <div id="alert">
        @include('components.alert')
    </div>
    @php
        $locations = \App\Models\ItemStock::LOCATIONS;
        $oldLines = old('items', $selected ? [['item_id' => $selected, 'quantity' => '']] : [['item_id' => '', 'quantity' => '']]);
    @endphp
    <div class="container-fluid py-4">
        <div class="card mb-4">
            <div class="card-header pb-0">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="mb-0">Pindah Stok Antar Lokasi</h6>
                        <p class="text-xs text-secondary mb-0">Contoh: barang diambil dari Gudang untuk dijual di Offline (Toko) atau disiapkan untuk Online.</p>
                    </div>
                    <a href="{{ route('stock-transfers.index') }}" class="btn btn-secondary btn-sm mb-0"><i class="fas fa-arrow-left"></i> Kembali</a>
                </div>
            </div>
            <div class="card-body">
                @if ($errors->any())
                    <div class="alert alert-danger text-white">
                        @foreach($errors->all() as $error)
                            <div>{{ $error }}</div>
                        @endforeach
                    </div>
                @endif
                <form action="{{ route('stock-transfers.store') }}" method="POST" id="transfer-form">
                    @csrf
                    <div class="row">
                        <div class="col-md-4">
                            <div class="form-group">
                                <label class="form-control-label" for="from_location">Dari <span class="text-danger">*</span></label>
                                <select class="form-control" id="from_location" name="from_location" required>
                                    @foreach($locations as $value => $label)
                                        <option value="{{ $value }}" {{ old('from_location', $from) === $value ? 'selected' : '' }}>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label class="form-control-label" for="to_location">Ke <span class="text-danger">*</span></label>
                                <select class="form-control" id="to_location" name="to_location" required>
                                    <option value="">Pilih tujuan</option>
                                    @foreach($locations as $value => $label)
                                        <option value="{{ $value }}" {{ old('to_location', $to) === $value ? 'selected' : '' }}>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label class="form-control-label" for="transfer_date">Tanggal <span class="text-danger">*</span></label>
                                <input type="date" class="form-control" id="transfer_date" name="transfer_date" value="{{ old('transfer_date', date('Y-m-d')) }}" required>
                            </div>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table align-items-center mb-2">
                            <thead>
                                <tr>
                                    <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7 ps-0">Barang</th>
                                    <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7" style="width: 140px">Jumlah</th>
                                    <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Pratinjau setelah transfer</th>
                                    <th style="width: 40px"></th>
                                </tr>
                            </thead>
                            <tbody id="lines">
                                @foreach($oldLines as $i => $line)
                                    <tr class="line">
                                        <td class="ps-0" style="min-width: 240px">
                                            <select class="form-control item-select" name="items[{{ $i }}][item_id]" required>
                                                <option value="">Pilih barang</option>
                                                @foreach($items as $item)
                                                    <option value="{{ $item->id }}"
                                                        data-gudang_atas="{{ (int) $item->gudang_atas_stock }}"
                                                        data-offline="{{ (int) $item->stock_quantity }}"
                                                        data-online="{{ (int) $item->online_stock }}"
                                                        {{ ($line['item_id'] ?? '') == $item->id ? 'selected' : '' }}>
                                                        {{ $item->name }} ({{ $item->sku }})
                                                    </option>
                                                @endforeach
                                            </select>
                                        </td>
                                        <td><input type="number" class="form-control qty-input" name="items[{{ $i }}][quantity]" min="1" value="{{ $line['quantity'] ?? '' }}" required></td>
                                        <td class="preview text-sm" style="min-width: 200px"><span class="text-secondary">-</span></td>
                                        <td><button type="button" class="btn btn-link text-danger p-1 mb-0 remove-line" title="Hapus baris"><i class="fas fa-times"></i></button></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <button type="button" class="btn btn-outline-primary btn-sm" id="add-line"><i class="fas fa-plus"></i> Tambah Barang</button>

                    <div class="form-group mt-3">
                        <label class="form-control-label" for="notes">Catatan</label>
                        <textarea class="form-control" id="notes" name="notes" rows="2" maxlength="1000" placeholder="Contoh: diambil oleh Budi untuk display">{{ old('notes') }}</textarea>
                    </div>

                    <div class="d-flex justify-content-end">
                        <button type="submit" class="btn btn-primary">Simpan Pindah Stok</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const lines = document.getElementById('lines');
            const from = document.getElementById('from_location');
            const to = document.getElementById('to_location');
            const labels = @json(\App\Models\ItemStock::LOCATIONS);
            const template = lines.querySelector('.line').cloneNode(true);
            let next = lines.querySelectorAll('.line').length;

            function previewLine(label, before, after) {
                const line = document.createElement('div');
                line.className = after < 0 ? 'text-danger font-weight-bold' : '';
                line.textContent = `${label}: ${before} → ${after}`;
                return line;
            }

            // Stock before → after at both places. Rows of the same item follow on from each other.
            function refresh() {
                const moved = {};
                lines.querySelectorAll('.line').forEach(function (row) {
                    const option = row.querySelector('.item-select').selectedOptions[0];
                    const qty = row.querySelector('.qty-input');
                    const preview = row.querySelector('.preview');
                    preview.replaceChildren();
                    if (!option || !option.value) {
                        preview.textContent = '-';
                        qty.classList.remove('is-invalid');
                        return;
                    }
                    const n = parseInt(qty.value || 0);
                    const already = moved[option.value] || 0;
                    const fromBefore = parseInt(option.dataset[from.value] || 0) - already;
                    moved[option.value] = already + n;

                    preview.appendChild(previewLine(labels[from.value], fromBefore, fromBefore - n));
                    if (to.value && to.value !== from.value) {
                        const toBefore = parseInt(option.dataset[to.value] || 0) + already;
                        preview.appendChild(previewLine(labels[to.value], toBefore, toBefore + n));
                    }
                    qty.classList.toggle('is-invalid', fromBefore - n < 0);
                });
            }

            document.getElementById('add-line').addEventListener('click', function () {
                const row = template.cloneNode(true);
                row.querySelector('.item-select').name = `items[${next}][item_id]`;
                row.querySelector('.item-select').value = '';
                row.querySelector('.qty-input').name = `items[${next}][quantity]`;
                row.querySelector('.qty-input').value = '';
                next++;
                lines.appendChild(row);
                refresh();
            });

            lines.addEventListener('click', function (e) {
                const button = e.target.closest('.remove-line');
                if (button && lines.querySelectorAll('.line').length > 1) {
                    button.closest('.line').remove();
                }
            });
            lines.addEventListener('change', refresh);
            lines.addEventListener('input', refresh);
            from.addEventListener('change', refresh);
            to.addEventListener('change', refresh);
            refresh();
        });
    </script>
@endsection
