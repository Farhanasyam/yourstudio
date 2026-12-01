@extends('layouts.app', ['class' => 'g-sidenav-show bg-gray-100'])

@section('content')
    @include('layouts.navbars.auth.topnav', ['title' => 'Barcode'])
    <div id="alert">
        @include('components.alert')
        @if($errors->any())
            <div class="px-4">
                <div class="alert alert-danger text-white mb-0">{{ $errors->first() }}</div>
            </div>
        @endif
    </div>
    @php $canManage = !auth()->user()->isKasir(); @endphp
    <div class="container-fluid py-4">
        {{-- Summary + the one action most people need --}}
        <div class="row mb-4">
            <div class="col-lg-8 mb-3 mb-lg-0">
                <div class="card h-100">
                    <div class="card-body p-3">
                        <div class="row text-center align-items-center h-100">
                            <div class="col-4 border-end">
                                <p class="text-xs text-uppercase font-weight-bold text-secondary mb-1">Total Barang</p>
                                <h3 class="font-weight-bolder mb-0">{{ $totalItems }}</h3>
                            </div>
                            <div class="col-4 border-end">
                                <p class="text-xs text-uppercase font-weight-bold text-success mb-1">Sudah Punya Barcode</p>
                                <h3 class="font-weight-bolder mb-0 text-success">{{ $itemsWithBarcodes }}</h3>
                            </div>
                            <div class="col-4">
                                <p class="text-xs text-uppercase font-weight-bold text-warning mb-1">Belum Punya</p>
                                <h3 class="font-weight-bolder mb-0 text-warning">{{ $itemsWithoutBarcodes }}</h3>
                                @if($itemsWithoutBarcodes > 0)
                                <a href="{{ route('barcodes.index', ['barcode_status' => 'none']) }}" class="text-xs">Lihat barangnya</a>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="card h-100 bg-gradient-primary">
                    <div class="card-body p-3 d-flex flex-column justify-content-center text-white">
                        @if($canManage && $itemsWithoutBarcodes > 0)
                            <h6 class="text-white mb-1">{{ $itemsWithoutBarcodes }} barang belum punya barcode</h6>
                            <p class="text-sm opacity-8 mb-3">Buat sekaligus dengan satu klik. Barang yang sudah punya barcode tidak diubah.</p>
                            <form action="{{ route('barcodes.generate') }}" method="POST" onsubmit="return confirmGenerateAll(this)">
                                @csrf
                                <button type="submit" class="btn btn-white mb-0 w-100">
                                    <i class="fas fa-magic me-1"></i> Buat Barcode untuk Semua
                                </button>
                            </form>
                        @else
                            <h6 class="text-white mb-1"><i class="fas fa-print me-1"></i> Cetak label</h6>
                            <p class="text-sm opacity-8 mb-0">Centang barang di tabel, isi jumlah label, lalu klik <b>Cetak Label</b>.</p>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-12">
                @php
                    $filters = [
                        ['name' => 'barcode_status', 'label' => 'Barcode', 'type' => 'select', 'options' => ['has' => 'Sudah punya', 'none' => 'Belum punya']],
                        ['name' => 'category_id', 'label' => 'Category', 'type' => 'select', 'options' => $categories->pluck('name', 'id')->toArray()],
                        ['name' => 'is_active', 'label' => 'Status', 'type' => 'select', 'options' => ['1' => 'Active', '0' => 'Inactive']],
                    ];
                @endphp
                <x-search-form
                    placeholder="Cari nama barang, SKU, kode barcode, atau kategori..."
                    :filters="$filters"
                    :showFilters="true" />

                <div class="card mb-4">
                    <div class="card-header pb-0 d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <div>
                            <h6 class="mb-0">Barang <span class="text-sm text-muted fw-normal">({{ $items->total() }})</span></h6>
                            <p class="text-xs text-secondary mb-0">Centang barang yang mau dicetak labelnya. Barang tanpa barcode tidak bisa dicentang.</p>
                        </div>
                        <button type="button" class="btn btn-success btn-sm mb-0" id="printTopBtn" onclick="printSelected()" disabled>
                            <i class="fas fa-print me-1"></i> Cetak Label
                        </button>
                    </div>
                    <div class="card-body px-0 pt-2 pb-2">
                        <div class="table-responsive p-0">
                            <table class="table align-items-center mb-0" id="barcodeTable">
                                <thead>
                                    <tr>
                                        <th class="ps-3" style="width: 40px;">
                                            <input type="checkbox" class="form-check-input" id="checkAll" title="Pilih semua di halaman ini">
                                        </th>
                                        <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7 ps-2">Barang</th>
                                        <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7 ps-2">Barcode</th>
                                        <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7 text-end">Harga</th>
                                        <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7 text-center" style="width: 110px;">Jumlah Label</th>
                                        <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7 text-end pe-3">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($items as $item)
                                        @php $codes = $item->scanCodes(); @endphp
                                        <tr data-item-id="{{ $item->id }}" class="{{ $codes ? '' : 'no-barcode' }}">
                                            <td class="ps-3">
                                                <input type="checkbox" class="form-check-input row-check" value="{{ $item->id }}"
                                                       {{ $codes ? '' : 'disabled' }}
                                                       title="{{ $codes ? 'Pilih untuk dicetak' : 'Belum punya barcode' }}">
                                            </td>
                                            <td class="ps-2">
                                                <p class="text-sm font-weight-bold mb-0">{{ $item->name }}
                                                    @unless($item->is_active)<span class="badge badge-sm bg-secondary ms-1">Inactive</span>@endunless
                                                </p>
                                                <p class="text-xs text-secondary mb-0">{{ $item->sku }} · {{ $item->category->name ?? '-' }}</p>
                                            </td>
                                            <td class="ps-2">
                                                @forelse($codes as $i => $code)
                                                    <span class="barcode-chip {{ $i === 0 ? 'primary' : '' }}" title="{{ $i === 0 ? 'Dicetak di label' : 'Barcode tambahan (tetap bisa di-scan kasir)' }}">
                                                        <i class="fas fa-barcode me-1"></i>{{ $code['value'] }}
                                                        @if($canManage && $code['id'])
                                                            <button type="button" class="chip-remove" title="Hapus barcode ini"
                                                                    onclick="removeBarcode({{ $code['id'] }}, @js($code['value']), @js($item->name))">&times;</button>
                                                        @endif
                                                    </span>
                                                @empty
                                                    <span class="text-xs text-warning"><i class="fas fa-exclamation-circle me-1"></i>Belum punya barcode</span>
                                                @endforelse
                                            </td>
                                            <td class="text-end text-sm text-nowrap">Rp {{ number_format($item->selling_price, 0, ',', '.') }}</td>
                                            <td class="text-center">
                                                <input type="number" class="form-control form-control-sm text-center label-qty mx-auto" value="1" min="1" max="500"
                                                       style="width: 80px;" {{ $codes ? '' : 'disabled' }}>
                                            </td>
                                            <td class="text-end pe-3 text-nowrap">
                                                @if($codes)
                                                    <a href="{{ route('barcodes.labels', ['items' => [$item->id => 1]]) }}" target="_blank" class="btn btn-link text-success text-xs mb-0 px-2 single-print" title="Cetak label barang ini">
                                                        <i class="fas fa-print me-1"></i>Cetak
                                                    </a>
                                                @elseif($canManage)
                                                    <button type="button" class="btn btn-sm bg-gradient-primary mb-0 px-3" onclick="generateFor({{ $item->id }})" title="Buat barcode otomatis">
                                                        <i class="fas fa-magic me-1"></i>Buat
                                                    </button>
                                                @endif
                                                @if($canManage)
                                                    <button type="button" class="btn btn-link text-primary text-xs mb-0 px-2" onclick="assignBarcode({{ $item->id }}, @js($item->name))" title="Scan / ketik barcode dari kemasan">
                                                        <i class="fas fa-plus me-1"></i>Kode
                                                    </button>
                                                @endif
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="6" class="text-center py-5">
                                                <i class="fas fa-barcode fa-2x text-secondary mb-2"></i>
                                                <p class="text-secondary mb-0">Tidak ada barang yang cocok.</p>
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div class="card-footer d-flex justify-content-center" id="paginationContainer">
                        {{ $items->links() }}
                    </div>
                </div>
            </div>
        </div>
        @include('layouts.footers.auth.footer')
    </div>

    {{-- Floating bar while items are selected --}}
    <div class="selection-bar d-none" id="selectionBar">
        <span id="selectionText">0 barang dipilih</span>
        <button type="button" class="btn btn-link text-white mb-0 px-2" onclick="clearSelection()">Batal</button>
        <button type="button" class="btn btn-white mb-0" onclick="printSelected()">
            <i class="fas fa-print me-1"></i> Cetak Label
        </button>
    </div>

    @if($canManage)
    {{-- Forms the buttons above submit (kept outside the table: forms can't be nested) --}}
    <form id="generateOneForm" action="{{ route('barcodes.generate') }}" method="POST" class="d-none">
        @csrf
        <input type="hidden" name="item_ids[]" id="generateOneItem">
    </form>
    <form id="assignForm" action="{{ route('barcodes.assign') }}" method="POST" class="d-none">
        @csrf
        <input type="hidden" name="item_id" id="assignItem">
        <input type="hidden" name="barcode_value" id="assignValue">
    </form>
    <form id="removeForm" method="POST" class="d-none">
        @csrf
        @method('DELETE')
    </form>
    @endif

    <style>
        .barcode-chip {
            display: inline-flex;
            align-items: center;
            gap: 2px;
            font-family: 'Courier New', monospace;
            font-size: 12px;
            padding: 3px 8px;
            margin: 2px 4px 2px 0;
            border-radius: 6px;
            background: #f1f3f5;
            color: #495057;
        }
        .barcode-chip.primary { background: #e6f4ea; color: #1e7e34; font-weight: 700; }
        .chip-remove {
            border: 0;
            background: none;
            color: #adb5bd;
            font-size: 15px;
            line-height: 1;
            padding: 0 0 0 4px;
            cursor: pointer;
        }
        .chip-remove:hover { color: #dc3545; }
        tr.no-barcode td { background: #fffaf0; }
        .selection-bar {
            position: fixed;
            left: 50%;
            bottom: 20px;
            transform: translateX(-50%);
            z-index: 1040;
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 10px 12px 10px 20px;
            border-radius: 12px;
            background: #344767;
            color: #fff;
            font-weight: 600;
            box-shadow: 0 10px 30px rgba(0, 0, 0, .25);
            max-width: calc(100vw - 32px);
        }
    </style>
@endsection

@push('js')
<script>
    const LABELS_URL = @json(route('barcodes.labels'));

    function selectedRows() {
        return Array.from(document.querySelectorAll('.row-check:checked')).map(function (box) {
            const row = box.closest('tr');
            const qty = parseInt(row.querySelector('.label-qty').value, 10) || 1;
            return { id: box.value, qty: Math.min(500, Math.max(1, qty)) };
        });
    }

    function refreshSelection() {
        const rows = selectedRows();
        const labels = rows.reduce((sum, r) => sum + r.qty, 0);
        document.getElementById('selectionBar').classList.toggle('d-none', rows.length === 0);
        document.getElementById('selectionText').textContent = `${rows.length} barang dipilih · ${labels} label`;
        document.getElementById('printTopBtn').disabled = rows.length === 0;
        const boxes = document.querySelectorAll('.row-check:not(:disabled)');
        const checkAll = document.getElementById('checkAll');
        checkAll.checked = boxes.length > 0 && rows.length === boxes.length;
        checkAll.indeterminate = rows.length > 0 && rows.length < boxes.length;
    }

    function printSelected() {
        const rows = selectedRows();
        if (!rows.length) return;
        const params = new URLSearchParams();
        rows.forEach(r => params.append(`items[${r.id}]`, r.qty));
        window.open(LABELS_URL + '?' + params.toString(), '_blank');
    }

    function clearSelection() {
        document.querySelectorAll('.row-check:checked').forEach(box => { box.checked = false; });
        refreshSelection();
    }

    document.getElementById('checkAll').addEventListener('change', function () {
        document.querySelectorAll('.row-check:not(:disabled)').forEach(box => { box.checked = this.checked; });
        refreshSelection();
    });
    document.getElementById('barcodeTable').addEventListener('change', function (e) {
        if (e.target.classList.contains('row-check')) refreshSelection();
        if (e.target.classList.contains('label-qty')) {
            // Typing a quantity selects the row; the single "Cetak" link uses it too
            const row = e.target.closest('tr');
            row.querySelector('.row-check').checked = true;
            const link = row.querySelector('.single-print');
            if (link) link.href = `${LABELS_URL}?items[${row.dataset.itemId}]=${Math.max(1, parseInt(e.target.value, 10) || 1)}`;
            refreshSelection();
        }
    });

    @if($canManage)
    function confirmGenerateAll(form) {
        Swal.fire({
            title: 'Buat barcode untuk semua?',
            text: @json($itemsWithoutBarcodes . ' barang yang belum punya barcode akan dibuatkan barcode otomatis.'),
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Ya, buat',
            cancelButtonText: 'Batal',
            reverseButtons: true
        }).then(r => { if (r.isConfirmed) form.submit(); });
        return false;
    }

    function generateFor(itemId) {
        document.getElementById('generateOneItem').value = itemId;
        document.getElementById('generateOneForm').submit();
    }

    // Packaging barcode: the scanner types the code and presses Enter, which confirms the dialog
    function assignBarcode(itemId, itemName) {
        Swal.fire({
            title: 'Tambah barcode',
            html: `Untuk <b>${escapeHtml(itemName)}</b>.<br><span class="text-sm">Scan barcode dari kemasan, atau ketik kodenya.</span>`,
            input: 'text',
            inputPlaceholder: 'Scan atau ketik kode...',
            inputAttributes: { autocomplete: 'off', maxlength: 100 },
            showCancelButton: true,
            confirmButtonText: 'Simpan',
            cancelButtonText: 'Batal',
            reverseButtons: true,
            inputValidator: value => !value.trim() ? 'Kode barcode belum diisi' : undefined
        }).then(r => {
            if (!r.isConfirmed) return;
            document.getElementById('assignItem').value = itemId;
            document.getElementById('assignValue').value = r.value.trim();
            document.getElementById('assignForm').submit();
        });
    }

    function removeBarcode(barcodeId, value, itemName) {
        Swal.fire({
            title: 'Hapus barcode?',
            html: `Kode <b>${escapeHtml(value)}</b> dihapus dari <b>${escapeHtml(itemName)}</b>. Label yang sudah tertempel dengan kode ini tidak bisa di-scan lagi.`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#b83a35',
            confirmButtonText: 'Hapus',
            cancelButtonText: 'Batal',
            reverseButtons: true
        }).then(r => {
            if (!r.isConfirmed) return;
            const form = document.getElementById('removeForm');
            form.action = @json(url('/barcodes')) + '/' + barcodeId;
            form.submit();
        });
    }

    function escapeHtml(text) {
        return String(text).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    }
    @endif

    refreshSelection();
</script>
@endpush
