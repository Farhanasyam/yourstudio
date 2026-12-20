@extends('layouts.app', ['class' => 'g-sidenav-show bg-gray-100'])

@section('content')
    @include('layouts.navbars.auth.topnav', ['title' => 'Riwayat Stok'])
    <div id="alert">
        @include('components.alert')
    </div>
    <div class="container-fluid py-4">
        <div class="row">
            <div class="col-12">
                @php
                    $filters = [
                        ['name' => 'item_id', 'label' => 'Barang', 'type' => 'select', 'width' => 6,
                         'options' => $items->mapWithKeys(fn ($i) => [$i->id => $i->name . ' (' . $i->sku . ')'])->all()],
                        ['name' => 'type', 'label' => 'Jenis', 'type' => 'select', 'options' => \App\Models\StockMovement::TYPES, 'width' => 2],
                        ['name' => 'start_date', 'label' => 'Dari Tanggal', 'type' => 'date', 'width' => 2],
                        ['name' => 'end_date', 'label' => 'Sampai Tanggal', 'type' => 'date', 'width' => 2],
                    ];
                @endphp

                <x-search-form
                    placeholder="Cari nama barang, SKU, kode referensi, atau catatan..."
                    :filters="$filters"
                    :showFilters="true" />

                <p class="text-sm mb-3">Riwayat ini untuk stok Offline (Toko). Stok lainnya ada di
                    <a href="{{ route('stock-locations.movements', $item ? ['item_id' => $item->id] : []) }}">Riwayat Gudang & Online</a>.</p>

                @if($item)
                    <div class="card mb-4">
                        <div class="card-body p-3">
                            <div class="row align-items-center g-3">
                                <div class="col-md-5">
                                    <p class="text-xs text-secondary text-uppercase font-weight-bold mb-1">Kartu Stok</p>
                                    <h5 class="mb-0">{{ $item->name }}</h5>
                                    <p class="text-sm text-secondary mb-0">SKU {{ $item->sku }} · <a href="{{ route('items.show', $item) }}">Detail barang</a></p>
                                </div>
                                <div class="col-6 col-md">
                                    <p class="text-xs text-secondary text-uppercase font-weight-bold mb-1">Saldo Awal Periode</p>
                                    <h6 class="mb-0">{{ number_format($openingBalance) }}</h6>
                                </div>
                                <div class="col-6 col-md">
                                    <p class="text-xs text-secondary text-uppercase font-weight-bold mb-1">Masuk</p>
                                    <h6 class="mb-0 text-success">+{{ number_format($totals->total_in) }}</h6>
                                </div>
                                <div class="col-6 col-md">
                                    <p class="text-xs text-secondary text-uppercase font-weight-bold mb-1">Keluar</p>
                                    <h6 class="mb-0 text-danger">-{{ number_format($totals->total_out) }}</h6>
                                </div>
                                <div class="col-6 col-md">
                                    <p class="text-xs text-secondary text-uppercase font-weight-bold mb-1">Stok Sekarang</p>
                                    <h6 class="mb-0">{{ number_format($item->stock_quantity) }} {{ $item->unit }}</h6>
                                </div>
                            </div>
                        </div>
                    </div>
                @endif

                <div class="card mb-4">
                    <div class="card-header pb-0">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                            <h6 class="mb-0">{{ $item ? 'Riwayat Pergerakan Stok' : 'Semua Pergerakan Stok' }}</h6>
                            @unless($item)
                                <span class="text-xs text-secondary">
                                    Masuk <span class="text-success font-weight-bold">+{{ number_format($totals->total_in) }}</span> ·
                                    Keluar <span class="text-danger font-weight-bold">-{{ number_format($totals->total_out) }}</span>
                                    · pilih satu barang di Filter untuk melihat kartunya
                                </span>
                            @endunless
                        </div>
                    </div>
                    <div class="card-body px-0 pt-0 pb-2">
                        <div class="table-responsive p-0">
                            <table class="table align-items-center mb-0">
                                <thead>
                                    <tr>
                                        <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Waktu</th>
                                        @unless($item)
                                            <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7 ps-2">Barang</th>
                                        @endunless
                                        <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7 ps-2">Jenis / Referensi</th>
                                        <th class="text-center text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Masuk</th>
                                        <th class="text-center text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Keluar</th>
                                        <th class="text-center text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Saldo</th>
                                        <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7 ps-2">Oleh</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($movements as $movement)
                                        <tr>
                                            <td class="ps-4">
                                                <p class="text-xs font-weight-bold mb-0">{{ $movement->created_at->format('d M Y') }}</p>
                                                <p class="text-xs text-secondary mb-0">{{ $movement->created_at->format('H:i') }}</p>
                                            </td>
                                            @unless($item)
                                                <td>
                                                    @if($movement->item)
                                                        <a href="{{ route('stock-card.index', ['item_id' => $movement->item_id]) }}" class="text-xs font-weight-bold mb-0 d-block">{{ $movement->item->name }}</a>
                                                        <p class="text-xs text-secondary mb-0">{{ $movement->item->sku }}</p>
                                                    @endif
                                                </td>
                                            @endunless
                                            <td>
                                                <p class="text-xs font-weight-bold mb-0">{{ $movement->type_label }}</p>
                                                <p class="text-xs text-secondary mb-0 text-wrap" style="max-width: 280px;">
                                                    @if($movement->reference_code)
                                                        @if($movement->reference_url)
                                                            <a href="{{ $movement->reference_url }}">{{ $movement->reference_code }}</a>
                                                        @else
                                                            {{ $movement->reference_code }}
                                                        @endif
                                                    @endif
                                                    @if($movement->note)
                                                        {{ $movement->reference_code ? '· ' : '' }}{{ $movement->note }}
                                                    @endif
                                                </p>
                                            </td>
                                            <td class="align-middle text-center text-sm">
                                                @if($movement->quantity > 0)
                                                    <span class="text-success font-weight-bold">+{{ number_format($movement->quantity) }}</span>
                                                @else
                                                    <span class="text-secondary">-</span>
                                                @endif
                                            </td>
                                            <td class="align-middle text-center text-sm">
                                                @if($movement->quantity < 0)
                                                    <span class="text-danger font-weight-bold">{{ number_format($movement->quantity) }}</span>
                                                @else
                                                    <span class="text-secondary">-</span>
                                                @endif
                                            </td>
                                            <td class="align-middle text-center text-sm font-weight-bold">{{ number_format($movement->stock_after) }}</td>
                                            <td>
                                                <span class="text-xs text-secondary">{{ $movement->user->name ?? 'Sistem' }}</span>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="{{ $item ? 6 : 7 }}" class="text-center py-4">
                                                <i class="fas fa-clipboard-list fa-3x text-secondary mb-3"></i>
                                                <h6 class="text-secondary">Belum ada pergerakan stok</h6>
                                                <p class="text-xs text-secondary mb-0">Barang masuk, penjualan, dan penyesuaian stok akan tercatat di sini.</p>
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div class="card-footer d-flex justify-content-center">
                        {{ $movements->links() }}
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
