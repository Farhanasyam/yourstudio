@extends('layouts.app', ['class' => 'g-sidenav-show bg-gray-100'])

@section('content')
    @include('layouts.navbars.auth.topnav', ['title' => 'Riwayat Stok Gudang & Online'])
    <div id="alert">
        @include('components.alert')
    </div>
    <div class="container-fluid py-4">
        <x-search-form
            placeholder="Cari kode, barang, SKU, atau catatan..."
            :filters="[
                ['name' => 'item_id', 'label' => 'Barang', 'type' => 'select', 'options' => $items->mapWithKeys(fn ($i) => [$i->id => $i->name . ' (' . $i->sku . ')'])->all()],
                ['name' => 'location', 'label' => 'Lokasi', 'type' => 'select', 'options' => [\App\Models\ItemStock::GUDANG_ATAS => 'Gudang', \App\Models\ItemStock::ONLINE => 'Online (Shopee)']],
                ['name' => 'type', 'label' => 'Jenis', 'type' => 'select', 'options' => \App\Models\LocationStockMovement::TYPES],
                ['name' => 'start_date', 'label' => 'Dari Tanggal', 'type' => 'date'],
                ['name' => 'end_date', 'label' => 'Sampai Tanggal', 'type' => 'date'],
            ]"
            :showFilters="true" />

        <div class="card mb-4">
            <div class="card-header pb-0">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div>
                        <h6 class="mb-0">Riwayat Stok Gudang & Online{{ $item ? ' — ' . $item->name : '' }}</h6>
                        <p class="text-xs text-secondary mb-0">Riwayat stok Offline (Toko) ada di <a href="{{ route('stock-card.index', $item ? ['item_id' => $item->id] : []) }}">Kartu Stok</a>.</p>
                    </div>
                    <a href="{{ route('stock-locations.index') }}" class="btn btn-secondary btn-sm mb-0"><i class="fas fa-arrow-left"></i> Stok per Lokasi</a>
                </div>
            </div>
            <div class="card-body px-0 pt-0 pb-2">
                <div class="table-responsive p-0">
                    <table class="table align-items-center mb-0">
                        <thead>
                            <tr>
                                <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Waktu</th>
                                <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7 ps-2">Barang</th>
                                <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7 ps-2">Lokasi</th>
                                <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7 ps-2">Jenis</th>
                                <th class="text-center text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Jumlah</th>
                                <th class="text-center text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Stok Sebelum → Sesudah</th>
                                <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7 ps-2">Referensi / Catatan</th>
                                <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7 ps-2">Oleh</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($movements as $m)
                                <tr>
                                    <td class="ps-3"><span class="text-xs">{{ $m->created_at->format('d M Y H:i') }}</span></td>
                                    <td>
                                        <p class="text-xs font-weight-bold mb-0">{{ $m->item->name ?? '-' }}</p>
                                        <p class="text-xs text-secondary mb-0">{{ $m->item->sku ?? '' }}</p>
                                    </td>
                                    <td><span class="badge badge-sm bg-gradient-{{ $m->location === \App\Models\ItemStock::ONLINE ? 'danger' : 'warning' }}">{{ $m->location_label }}</span></td>
                                    <td><span class="text-xs">{{ $m->type_label }}</span></td>
                                    <td class="text-center">
                                        <span class="text-sm font-weight-bold {{ $m->quantity > 0 ? 'text-success' : 'text-danger' }}">{{ $m->quantity > 0 ? '+' : '' }}{{ number_format($m->quantity) }}</span>
                                    </td>
                                    <td class="text-center"><span class="text-xs">{{ number_format($m->stock_before) }} → {{ number_format($m->stock_after) }}</span></td>
                                    <td>
                                        <p class="text-xs font-weight-bold mb-0">{{ $m->reference_code }}</p>
                                        <p class="text-xs text-secondary mb-0">{{ $m->note }}</p>
                                    </td>
                                    <td><span class="text-xs">{{ $m->user->name ?? 'Sistem' }}</span></td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="text-center py-4">
                                        <h6 class="text-secondary">Belum ada riwayat</h6>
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
@endsection
