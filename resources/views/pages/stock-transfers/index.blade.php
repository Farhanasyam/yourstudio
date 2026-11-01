@extends('layouts.app', ['class' => 'g-sidenav-show bg-gray-100'])

@section('content')
    @include('layouts.navbars.auth.topnav', ['title' => 'Pindah Stok'])
    <div id="alert">
        @include('components.alert')
    </div>
    <div class="container-fluid py-4">
        <x-search-form
            placeholder="Cari kode, barang, SKU, atau catatan..."
            :filters="[
                ['name' => 'from_location', 'label' => 'Dari', 'type' => 'select', 'options' => \App\Models\ItemStock::LOCATIONS],
                ['name' => 'to_location', 'label' => 'Ke', 'type' => 'select', 'options' => \App\Models\ItemStock::LOCATIONS],
                ['name' => 'start_date', 'label' => 'Dari Tanggal', 'type' => 'date'],
                ['name' => 'end_date', 'label' => 'Sampai Tanggal', 'type' => 'date'],
            ]"
            :showFilters="true" />

        <div class="card mb-4">
            <div class="card-header pb-0">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <h6 class="mb-0">Riwayat Pindah Stok</h6>
                    <a href="{{ route('stock-transfers.create') }}" class="btn btn-primary btn-sm mb-0">
                        <i class="fas fa-plus"></i> Pindah Stok
                    </a>
                </div>
            </div>
            <div class="card-body px-0 pt-0 pb-2">
                <div class="table-responsive p-0">
                    <table class="table align-items-center mb-0">
                        <thead>
                            <tr>
                                <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Kode</th>
                                <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7 ps-2">Barang</th>
                                <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7 ps-2">Dari → Ke</th>
                                <th class="text-center text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Jumlah</th>
                                <th class="text-center text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Tanggal</th>
                                <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7 ps-2">Oleh</th>
                                <th class="text-secondary opacity-7"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($transfers as $transfer)
                                <tr>
                                    <td class="ps-3">
                                        <h6 class="mb-0 text-sm">{{ $transfer->transaction_code }}</h6>
                                        @if($transfer->notes)
                                            <p class="text-xs text-secondary mb-0">{{ \Illuminate\Support\Str::limit($transfer->notes, 60) }}</p>
                                        @endif
                                    </td>
                                    <td>
                                        <p class="text-xs font-weight-bold mb-0">{{ $transfer->item->name ?? '-' }}</p>
                                        <p class="text-xs text-secondary mb-0">{{ $transfer->item->sku ?? '' }}</p>
                                    </td>
                                    <td><span class="text-xs font-weight-bold">{{ $transfer->from_label }} <i class="fas fa-arrow-right mx-1"></i> {{ $transfer->to_label }}</span></td>
                                    <td class="text-center"><span class="text-sm font-weight-bold">{{ number_format($transfer->quantity) }}</span> <span class="text-xs text-secondary">{{ $transfer->item->unit ?? '' }}</span></td>
                                    <td class="text-center"><span class="text-xs">{{ $transfer->transfer_date->format('d M Y') }}</span></td>
                                    <td><span class="text-xs">{{ $transfer->user->name ?? '-' }}</span></td>
                                    <td class="align-middle">
                                        <form action="{{ route('stock-transfers.destroy', $transfer) }}" method="POST" class="d-inline">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-link text-danger p-1 mb-0" title="Batalkan"
                                                    onclick="return confirmButtonSubmit(this, 'Batalkan pindah stok ini? Stok akan dikembalikan ke {{ $transfer->from_label }}.', 'Batalkan Pindah Stok')">
                                                <i class="fas fa-undo text-sm"></i>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="text-center py-4">
                                        <i class="fas fa-exchange-alt fa-3x text-secondary mb-3"></i>
                                        <h6 class="text-secondary">Belum ada pindah stok</h6>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="card-footer d-flex justify-content-center">
                {{ $transfers->links() }}
            </div>
        </div>
    </div>
@endsection
