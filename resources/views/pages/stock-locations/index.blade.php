@extends('layouts.app', ['class' => 'g-sidenav-show bg-gray-100'])

@section('content')
    @include('layouts.navbars.auth.topnav', ['title' => 'Stok Gudang & Online'])
    <div id="alert">
        @include('components.alert')
    </div>
    <div class="container-fluid py-4">
        @php
            $locationIcons = [\App\Models\ItemStock::GUDANG_ATAS => ['fa-warehouse', 'warning'], \App\Models\ItemStock::OFFLINE => ['fa-store', 'primary'], \App\Models\ItemStock::ONLINE => ['fa-shopping-bag', 'danger']];
        @endphp

        <div class="row">
            @foreach(\App\Models\ItemStock::LOCATIONS as $location => $label)
                <div class="col-md-4 mb-4">
                    <div class="card">
                        <div class="card-body p-3">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <p class="text-sm mb-0 text-uppercase font-weight-bold">{{ $label }}</p>
                                    <h5 class="font-weight-bolder mb-0">{{ number_format($totals[$location]) }} <span class="text-sm text-secondary">unit</span></h5>
                                </div>
                                <div class="icon icon-shape bg-gradient-{{ $locationIcons[$location][1] }} shadow text-center rounded-circle">
                                    <i class="fas {{ $locationIcons[$location][0] }} text-lg opacity-10 text-white" aria-hidden="true"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <x-search-form
            placeholder="Cari nama barang, SKU, atau barcode..."
            :filters="[
                ['name' => 'location', 'label' => 'Ada stok di', 'type' => 'select', 'options' => \App\Models\ItemStock::LOCATIONS],
                ['name' => 'category_id', 'label' => 'Kategori', 'type' => 'select', 'options' => $categories->all()],
            ]"
            :showFilters="true" />

        <div class="card mb-4">
            <div class="card-header pb-0">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div>
                        <h6 class="mb-0">Stok per Lokasi</h6>
                        <p class="text-xs text-secondary mb-0">Stok Offline (Toko) adalah stok yang dijual di kasir. Stok Online dipotong otomatis oleh penjualan Shopee.</p>
                    </div>
                    <div class="d-flex gap-2 flex-wrap">
                        <a href="{{ route('stock-locations.movements') }}" class="btn btn-outline-secondary btn-sm mb-0">
                            <i class="fas fa-clipboard-list"></i> Riwayat Gudang & Online
                        </a>
                        <a href="{{ route('stock-locations.adjust-form') }}" class="btn btn-outline-primary btn-sm mb-0">
                            <i class="fas fa-sliders-h"></i> Penyesuaian / Opname
                        </a>
                        <a href="{{ route('stock-transfers.create') }}" class="btn btn-primary btn-sm mb-0">
                            <i class="fas fa-exchange-alt"></i> Ambil dari Gudang
                        </a>
                    </div>
                </div>
            </div>
            <div class="card-body px-0 pt-0 pb-2">
                <div class="table-responsive p-0">
                    <table class="table align-items-center mb-0">
                        <thead>
                            <tr>
                                <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Barang</th>
                                @foreach(\App\Models\ItemStock::LOCATIONS as $label)
                                    <th class="text-center text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">{{ $label }}</th>
                                @endforeach
                                <th class="text-center text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Total</th>
                                <th class="text-secondary opacity-7"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($items as $item)
                                @php
                                    $stocks = [\App\Models\ItemStock::OFFLINE => (int) $item->stock_quantity, \App\Models\ItemStock::ONLINE => (int) $item->online_stock, \App\Models\ItemStock::GUDANG_ATAS => (int) $item->gudang_atas_stock];
                                @endphp
                                <tr>
                                    <td>
                                        <div class="px-3 py-1">
                                            <h6 class="mb-0 text-sm">{{ $item->name }}</h6>
                                            <p class="text-xs text-secondary mb-0">{{ $item->sku }}{{ $item->category ? ' · ' . $item->category->name : '' }}</p>
                                        </div>
                                    </td>
                                    @foreach($stocks as $location => $qty)
                                        <td class="align-middle text-center">
                                            <span class="text-sm font-weight-bold {{ $qty < 0 ? 'text-danger' : ($qty == 0 ? 'text-secondary' : '') }}">{{ number_format($qty) }}</span>
                                        </td>
                                    @endforeach
                                    <td class="align-middle text-center">
                                        <span class="text-sm font-weight-bolder">{{ number_format(array_sum($stocks)) }}</span>
                                        <span class="text-xs text-secondary">{{ $item->unit }}</span>
                                    </td>
                                    <td class="align-middle">
                                        <div class="d-flex align-items-center gap-1">
                                            <a href="{{ route('stock-transfers.create', ['item_id' => $item->id]) }}" class="btn btn-link text-success p-1 mb-0" title="Pindah stok">
                                                <i class="fas fa-exchange-alt text-sm"></i>
                                            </a>
                                            <a href="{{ route('stock-locations.adjust-form', ['item_id' => $item->id]) }}" class="btn btn-link text-primary p-1 mb-0" title="Penyesuaian gudang / online">
                                                <i class="fas fa-sliders-h text-sm"></i>
                                            </a>
                                            <a href="{{ route('stock-locations.movements', ['item_id' => $item->id]) }}" class="btn btn-link text-secondary p-1 mb-0" title="Riwayat">
                                                <i class="fas fa-history text-sm"></i>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="text-center py-4">
                                        <i class="fas fa-warehouse fa-3x text-secondary mb-3"></i>
                                        <h6 class="text-secondary">Tidak ada barang</h6>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="card-footer d-flex justify-content-center">
                {{ $items->links() }}
            </div>
        </div>
    </div>
@endsection
