@extends('layouts.app', ['class' => 'g-sidenav-show bg-gray-100'])

@section('content')
    @include('layouts.navbars.auth.topnav', ['title' => 'Penjualan Shopee'])
    <div id="alert">
        @include('components.alert')
    </div>
    <div class="container-fluid py-4">
        @if ($errors->any())
            <div class="alert alert-danger text-white">{{ $errors->first() }}</div>
        @endif

        <div class="row">
            {{-- API connection --}}
            <div class="col-lg-6 mb-4">
                <div class="card h-100">
                    <div class="card-header pb-0">
                        <h6 class="mb-0"><i class="fas fa-plug me-1"></i> Koneksi API Shopee</h6>
                    </div>
                    <div class="card-body">
                        @if (!$configured)
                            <p class="text-sm mb-2">Belum diatur. Untuk mengambil pesanan otomatis, daftarkan aplikasi di <a href="https://open.shopee.com" target="_blank" rel="noopener">Shopee Open Platform</a>, lalu isi di file <code>.env</code>:</p>
                            <pre class="text-xs bg-gray-100 p-2 border-radius-md mb-2">SHOPEE_PARTNER_ID=...
SHOPEE_PARTNER_KEY=...</pre>
                            <p class="text-xs text-secondary mb-0">Sambil menunggu, gunakan <b>Import File Pesanan</b> di samping.</p>
                        @elseif (!$connection)
                            <p class="text-sm">Aplikasi sudah diatur, toko belum terhubung.</p>
                            <a href="{{ route('shopee.connect') }}" class="btn btn-danger btn-sm mb-0"><i class="fas fa-link"></i> Hubungkan Toko Shopee</a>
                        @else
                            <p class="text-sm mb-1">Terhubung ke toko <b>#{{ $connection->shop_id }}</b></p>
                            <p class="text-xs text-secondary mb-1">Sinkron terakhir: {{ $connection->last_synced_at ? $connection->last_synced_at->format('d M Y H:i') : 'belum pernah' }} · otomatis tiap 15 menit</p>
                            @if ($connection->last_error)
                                <p class="text-xs text-danger mb-1">Error terakhir: {{ $connection->last_error }}</p>
                            @endif
                            <div class="d-flex gap-2 mt-2">
                                <form action="{{ route('shopee.sync') }}" method="POST">
                                    @csrf
                                    <button class="btn btn-primary btn-sm mb-0"><i class="fas fa-sync"></i> Sinkronkan Sekarang</button>
                                </form>
                                <form action="{{ route('shopee.disconnect') }}" method="POST">
                                    @csrf
                                    <button class="btn btn-outline-secondary btn-sm mb-0" onclick="return confirmButtonSubmit(this, 'Putuskan koneksi Shopee?', 'Putuskan')">Putuskan</button>
                                </form>
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            {{-- Export import --}}
            <div class="col-lg-6 mb-4">
                <div class="card h-100">
                    <div class="card-header pb-0">
                        <h6 class="mb-0"><i class="fas fa-file-import me-1"></i> Import File Pesanan</h6>
                    </div>
                    <div class="card-body">
                        <p class="text-xs text-secondary mb-2">
                            Shopee Seller Centre → <b>Pesanan Saya</b> → <b>Export</b>, lalu unggah filenya (.xlsx atau .csv).
                            Pesanan yang sudah pernah diimport hanya diperbarui statusnya, jadi aman diimport ulang.
                        </p>
                        <form action="{{ route('shopee.import') }}" method="POST" enctype="multipart/form-data" class="d-flex gap-2 align-items-center flex-wrap">
                            @csrf
                            <input type="file" name="file" accept=".xlsx,.csv" class="form-control form-control-sm" style="max-width: 300px" required>
                            <button class="btn btn-danger btn-sm mb-0"><i class="fas fa-upload"></i> Import</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        {{-- Period and jenis barang --}}
        @php
            $presets = [
                'Hari ini' => [today(), today()],
                'Kemarin' => [today()->subDay(), today()->subDay()],
                '7 Hari' => [today()->subDays(6), today()],
                'Bulan ini' => [today()->startOfMonth(), today()],
                'Bulan lalu' => [today()->subMonthNoOverflow()->startOfMonth(), today()->subMonthNoOverflow()->endOfMonth()],
            ];
        @endphp
        <div class="card mb-4">
            <div class="card-body py-3">
                <div class="d-flex flex-wrap gap-2 mb-3">
                    @foreach($presets as $label => [$from, $to])
                        @php $active = $start->isSameDay($from) && $end->isSameDay($to); @endphp
                        <a href="{{ route('shopee.index', array_filter(['start_date' => $from->toDateString(), 'end_date' => $to->toDateString(), 'category_id' => request('category_id')])) }}"
                           class="btn btn-sm mb-0 {{ $active ? 'btn-primary' : 'btn-outline-primary' }}">{{ $label }}</a>
                    @endforeach
                </div>
                <form method="GET" class="row g-2 align-items-end">
                    <div class="col-md-3">
                        <label class="form-control-label text-xs mb-0">Dari Tanggal</label>
                        <input type="date" name="start_date" class="form-control" value="{{ $start->toDateString() }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-control-label text-xs mb-0">Sampai Tanggal</label>
                        <input type="date" name="end_date" class="form-control" value="{{ $end->toDateString() }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-control-label text-xs mb-0">Jenis Barang</label>
                        <select name="category_id" class="form-control">
                            <option value="">Semua jenis</option>
                            @foreach($categories as $id => $name)
                                <option value="{{ $id }}" {{ request('category_id') == $id ? 'selected' : '' }}>{{ $name }}</option>
                            @endforeach
                            <option value="none" {{ request('category_id') === 'none' ? 'selected' : '' }}>Belum dicocokkan</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <button class="btn btn-primary mb-0"><i class="fas fa-filter"></i> Tampilkan</button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Sold per jenis barang --}}
        <div class="card mb-4">
            <div class="card-header pb-0">
                <h6 class="mb-0">Terjual per Jenis Barang</h6>
                <p class="text-xs text-secondary mb-0">
                    {{ $start->isSameDay($end) ? $start->translatedFormat('l, d M Y') : $start->format('d M Y') . ' – ' . $end->format('d M Y') }}.
                    Klik jenis barang untuk melihat barang-barangnya.
                </p>
            </div>
            <div class="card-body px-0 pt-0 pb-2">
                <div class="table-responsive p-0">
                    <table class="table align-items-center mb-0">
                        <thead>
                            <tr>
                                <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Jenis Barang</th>
                                <th class="text-center text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Terjual</th>
                                <th class="text-center text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Macam Barang</th>
                                <th class="text-center text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Pesanan</th>
                                <th class="text-end text-uppercase text-secondary text-xxs font-weight-bolder opacity-7 pe-3">Omzet</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($byCategory as $row)
                                @php
                                    $key = $row->category_id ?? 'none';
                                    $selected = (string) request('category_id') === (string) $key;
                                @endphp
                                <tr class="{{ $selected ? 'bg-gray-100' : '' }}">
                                    <td class="ps-3">
                                        <a href="{{ route('shopee.index', ['start_date' => $start->toDateString(), 'end_date' => $end->toDateString(), 'category_id' => $selected ? null : $key]) }}"
                                           class="text-sm font-weight-bold {{ $row->category_id ? 'text-dark' : 'text-secondary' }}">
                                            {{ $row->category_name ?? 'Belum dicocokkan' }}
                                            @if($selected)<i class="fas fa-check text-success ms-1"></i>@endif
                                        </a>
                                    </td>
                                    <td class="text-center"><span class="text-sm font-weight-bolder">{{ number_format($row->quantity) }} pcs</span></td>
                                    <td class="text-center"><span class="text-xs">{{ $row->category_id ? number_format($row->products) : '-' }}</span></td>
                                    <td class="text-center"><span class="text-xs">{{ number_format($row->orders) }}</span></td>
                                    <td class="text-end pe-3"><span class="text-xs">{{ number_format($row->revenue, 0, ',', '.') }}</span></td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="text-center py-3"><span class="text-sm text-secondary">Belum ada penjualan di periode ini</span></td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="row">
            @foreach([
                ['Pesanan Terjual', number_format($summary['orders']), 'fa-receipt', 'primary'],
                ['Barang Terjual', number_format($summary['quantity']) . ' unit', 'fa-box', 'success'],
                ['Omzet Barang', number_format($summary['revenue'], 0, ',', '.'), 'fa-money-bill-wave', 'warning'],
                ['Pesanan Batal', number_format($summary['cancelled']), 'fa-ban', 'danger'],
            ] as [$label, $value, $icon, $color])
                <div class="col-xl-3 col-sm-6 mb-4">
                    <div class="card">
                        <div class="card-body p-3 d-flex justify-content-between align-items-center">
                            <div>
                                <p class="text-sm mb-0 text-uppercase font-weight-bold">{{ $label }}</p>
                                <h5 class="font-weight-bolder mb-0">{{ $value }}</h5>
                            </div>
                            <div class="icon icon-shape bg-gradient-{{ $color }} shadow text-center rounded-circle">
                                <i class="fas {{ $icon }} text-lg opacity-10 text-white" aria-hidden="true"></i>
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        {{-- Sold per item --}}
        <div class="card mb-4">
            <div class="card-header pb-0">
                <h6 class="mb-0">
                    Barang Terlaris di Shopee
                    @if($categoryName)
                        · {{ $categoryName }}
                        <a href="{{ route('shopee.index', ['start_date' => $start->toDateString(), 'end_date' => $end->toDateString()]) }}" class="text-xs text-secondary ms-1">(semua jenis)</a>
                    @endif
                </h6>
                <p class="text-xs text-secondary mb-0">{{ $start->format('d M Y') }} – {{ $end->format('d M Y') }}, tanpa pesanan batal / belum bayar. Jumlah terjual sudah dipotong dari stok online.</p>
            </div>
            <div class="card-body px-0 pt-0 pb-2">
                <div class="table-responsive p-0">
                    <table class="table align-items-center mb-0">
                        <thead>
                            <tr>
                                <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Barang</th>
                                <th class="text-center text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Terjual</th>
                                <th class="text-center text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Pesanan</th>
                                <th class="text-end text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Omzet</th>
                                <th class="text-center text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Sisa Stok Online</th>
                                <th class="text-center text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Gudang</th>
                                <th class="text-secondary opacity-7"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($bestSellers as $row)
                                @php $item = $row->item_id ? ($items[$row->item_id] ?? null) : null; @endphp
                                <tr>
                                    <td class="ps-3">
                                        <h6 class="mb-0 text-sm">{{ $item->name ?? $row->product_name }}</h6>
                                        <p class="text-xs text-secondary mb-0">
                                            {{ $item->sku ?? ($row->sku ?: 'tanpa SKU') }}
                                            @unless($item)<span class="badge badge-sm bg-gradient-secondary ms-1">belum cocok</span>@endunless
                                        </p>
                                    </td>
                                    <td class="text-center">
                                        <span class="text-sm font-weight-bolder">{{ number_format($row->quantity) }}</span>
                                        @if($row->returned > 0)
                                            <p class="text-xxs text-warning mb-0">{{ number_format($row->returned) }} retur</p>
                                        @endif
                                    </td>
                                    <td class="text-center"><span class="text-xs">{{ number_format($row->orders) }}</span></td>
                                    <td class="text-end pe-3"><span class="text-xs">{{ number_format($row->revenue, 0, ',', '.') }}</span></td>
                                    <td class="text-center">
                                        @if($item)
                                            <span class="text-sm font-weight-bold {{ $item->online_stock <= 0 ? 'text-danger' : '' }}">{{ number_format($item->online_stock) }}</span>
                                        @else
                                            <span class="text-xs text-secondary">-</span>
                                        @endif
                                    </td>
                                    <td class="text-center"><span class="text-xs">{{ $item ? number_format($item->gudang_atas_stock) : '-' }}</span></td>
                                    <td>
                                        @if($item)
                                            <a href="{{ route('stock-transfers.create', ['item_id' => $item->id, 'from' => 'gudang_atas', 'to' => 'online']) }}" class="btn btn-link text-success p-1 mb-0" title="Isi stok online dari gudang">
                                                <i class="fas fa-exchange-alt text-sm"></i>
                                            </a>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="text-center py-4">
                                        <i class="fas fa-shopping-bag fa-3x text-secondary mb-3"></i>
                                        <h6 class="text-secondary">Belum ada penjualan Shopee di periode ini</h6>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="card-footer d-flex justify-content-center">
                {{ $bestSellers->links() }}
            </div>
        </div>

        {{-- Lines without an item --}}
        @if($unmatched->isNotEmpty())
            <div class="card mb-4 border border-warning">
                <div class="card-header pb-0">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <div>
                            <h6 class="mb-0 text-warning"><i class="fas fa-exclamation-triangle"></i> SKU Shopee Belum Cocok dengan Barang</h6>
                            <p class="text-xs text-secondary mb-0">Stok online barang ini belum dipotong. Samakan SKU (atau barcode) barang di menu Barang dengan SKU di Shopee, lalu klik Cocokkan Ulang.</p>
                        </div>
                        <form action="{{ route('shopee.rematch') }}" method="POST">
                            @csrf
                            <button class="btn btn-warning btn-sm mb-0"><i class="fas fa-link"></i> Cocokkan Ulang</button>
                        </form>
                    </div>
                </div>
                <div class="card-body px-0 pt-0 pb-2">
                    <div class="table-responsive p-0">
                        <table class="table align-items-center mb-0">
                            <thead>
                                <tr>
                                    <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">SKU Shopee</th>
                                    <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7 ps-2">Nama Produk</th>
                                    <th class="text-center text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Jumlah</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($unmatched as $row)
                                    <tr>
                                        <td class="ps-3"><code class="text-xs">{{ $row->sku ?: '(kosong)' }}</code></td>
                                        <td><span class="text-xs">{{ $row->product_name }}</span></td>
                                        <td class="text-center"><span class="text-xs font-weight-bold">{{ number_format($row->quantity) }}</span></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        @endif

        {{-- Orders --}}
        <div class="card mb-4">
            <div class="card-header pb-0">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <h6 class="mb-0">Pesanan Shopee</h6>
                    <form method="GET" class="d-flex gap-2">
                        <input type="hidden" name="start_date" value="{{ $start->toDateString() }}">
                        <input type="hidden" name="end_date" value="{{ $end->toDateString() }}">
                        <select name="status" class="form-control form-control-sm" onchange="this.form.submit()">
                            <option value="">Semua status</option>
                            @foreach(\App\Models\ShopeeOrder::STATUSES as $code => $label)
                                <option value="{{ $code }}" {{ request('status') === $code ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                    </form>
                </div>
            </div>
            <div class="card-body px-0 pt-0 pb-2">
                <div class="table-responsive p-0">
                    <table class="table align-items-center mb-0">
                        <thead>
                            <tr>
                                <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">No. Pesanan</th>
                                <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7 ps-2">Waktu</th>
                                <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7 ps-2">Pembeli</th>
                                <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7 ps-2">Produk</th>
                                <th class="text-end text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Total</th>
                                <th class="text-center text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Status</th>
                                <th class="text-center text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Sumber</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($orders as $order)
                                <tr>
                                    <td class="ps-3"><span class="text-xs font-weight-bold">{{ $order->order_sn }}</span></td>
                                    <td><span class="text-xs">{{ $order->ordered_at ? $order->ordered_at->format('d M Y H:i') : '-' }}</span></td>
                                    <td><span class="text-xs">{{ $order->buyer_username ?? '-' }}</span></td>
                                    <td style="min-width: 260px; white-space: normal">
                                        @foreach($order->lines as $line)
                                            <div class="text-xs mb-1">
                                                <span class="font-weight-bold">{{ $line->quantity }}×</span>
                                                {{ \Illuminate\Support\Str::limit($line->product_name, 60) }}
                                                @if($line->variation_name)<span class="text-secondary">({{ $line->variation_name }})</span>@endif
                                                <span class="text-secondary">· {{ $line->sku ?: 'tanpa SKU' }}</span>
                                                @if($line->returned_quantity > 0)<span class="text-warning">· {{ $line->returned_quantity }} retur</span>@endif
                                                @unless($line->item_id)<span class="badge badge-sm bg-gradient-secondary">belum cocok</span>@endunless
                                            </div>
                                        @endforeach
                                    </td>
                                    <td class="text-end pe-3"><span class="text-xs">{{ $order->total_amount !== null ? number_format($order->total_amount, 0, ',', '.') : '-' }}</span></td>
                                    <td class="text-center">
                                        <span class="badge badge-sm bg-gradient-{{ $order->status === 'CANCELLED' ? 'danger' : ($order->status === 'COMPLETED' ? 'success' : ($order->isSold() ? 'info' : 'secondary')) }}">{{ $order->status_label }}</span>
                                    </td>
                                    <td class="text-center"><span class="text-xs">{{ $order->source === 'api' ? 'API' : 'Import' }}</span></td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="text-center py-4"><h6 class="text-secondary">Belum ada pesanan</h6></td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="card-footer d-flex justify-content-center">
                {{ $orders->links() }}
            </div>
        </div>
    </div>
@endsection
