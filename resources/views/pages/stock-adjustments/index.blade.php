@extends('layouts.app', ['class' => 'g-sidenav-show bg-gray-100'])

@section('content')
    @include('layouts.navbars.auth.topnav', ['title' => 'Penyesuaian Stok'])
    <div id="alert">
        @include('components.alert')
    </div>
    <div class="container-fluid py-4">
        <div class="row">
            <div class="col-12">
                @php
                    $filters = [
                        ['name' => 'type', 'label' => 'Jenis', 'type' => 'select', 'options' => ['increase' => 'Tambah', 'decrease' => 'Kurangi']],
                        ['name' => 'reason', 'label' => 'Alasan', 'type' => 'select', 'options' => ['damaged' => 'Rusak', 'expired' => 'Kedaluwarsa', 'lost' => 'Hilang', 'found' => 'Ditemukan', 'correction' => 'Opname / koreksi', 'other' => 'Lainnya']],
                        ['name' => 'start_date', 'label' => 'Dari Tanggal', 'type' => 'date'],
                        ['name' => 'end_date', 'label' => 'Sampai Tanggal', 'type' => 'date'],
                    ];
                @endphp

                <x-search-form
                    placeholder="Cari kode, barang, SKU, pengguna, atau catatan..."
                    :filters="$filters"
                    :showFilters="true" />

                <div class="card mb-4">
                    <div class="card-header pb-0">
                        <div class="d-flex justify-content-between align-items-center">
                            <h6>Riwayat Penyesuaian Stok Toko</h6>
                            <a href="{{ route('stock-opname.create') }}" class="btn btn-primary btn-sm">
                                <i class="fas fa-plus"></i> Opname / Penyesuaian
                            </a>
                        </div>
                    </div>
                    <div class="card-body px-0 pt-0 pb-2">
                        <div class="table-responsive p-0">
                            <table class="table align-items-center mb-0">
                                <thead>
                                    <tr>
                                        <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">
                                            Kode</th>
                                        <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7 ps-2">
                                            Barang</th>
                                        <th class="text-center text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">
                                            Jenis</th>
                                        <th class="text-center text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">
                                            Jumlah</th>
                                        <th class="text-center text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">
                                            Stok Sebelum/Sesudah</th>
                                        <th class="text-center text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">
                                            Tanggal</th>
                                        <th class="text-center text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">
                                            Oleh</th>
                                        <th class="text-secondary opacity-7"></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($stockAdjustments as $adjustment)
                                        <tr>
                                            <td>
                                                <div class="d-flex px-2 py-1">
                                                    <div class="icon icon-shape icon-sm me-3 bg-gradient-{{ $adjustment->type === 'increase' ? 'success' : 'warning' }} shadow text-center">
                                                        <i class="fas fa-{{ $adjustment->type === 'increase' ? 'arrow-up' : 'arrow-down' }} text-white opacity-10"></i>
                                                    </div>
                                                    <div class="d-flex flex-column justify-content-center">
                                                        <h6 class="mb-0 text-sm">{{ $adjustment->transaction_code }}</h6>
                                                        <p class="text-xs text-secondary mb-0">{{ $adjustment->reason_label }}</p>
                                                    </div>
                                                </div>
                                            </td>
                                            <td>
                                                <p class="text-xs font-weight-bold mb-0">{{ $adjustment->item->name ?? '-' }}</p>
                                                <p class="text-xs text-secondary mb-0">{{ $adjustment->item->sku ?? '' }}</p>
                                            </td>
                                            <td class="align-middle text-center text-sm">
                                                <span class="badge badge-sm bg-gradient-{{ $adjustment->type === 'increase' ? 'success' : 'warning' }}">
                                                    {{ $adjustment->type === 'increase' ? 'Tambah' : 'Kurangi' }}
                                                </span>
                                            </td>
                                            <td class="align-middle text-center text-sm">
                                                <span class="text-secondary text-xs font-weight-bold">
                                                    {{ $adjustment->type === 'increase' ? '+' : '-' }}{{ number_format($adjustment->quantity) }}
                                                </span>
                                            </td>
                                            <td class="align-middle text-center text-sm">
                                                <span class="text-secondary text-xs font-weight-bold">
                                                    {{ number_format($adjustment->stock_before) }} → {{ number_format($adjustment->stock_after) }}
                                                </span>
                                            </td>
                                            <td class="align-middle text-center text-sm">
                                                <span class="text-secondary text-xs font-weight-bold">
                                                    {{ $adjustment->adjustment_date->format('d M Y') }}
                                                </span>
                                            </td>
                                            <td class="align-middle text-center text-sm">
                                                <span class="text-secondary text-xs font-weight-bold">
                                                    {{ $adjustment->user->name ?? '-' }}
                                                </span>
                                            </td>
                                            <td class="align-middle">
                                                {{-- Inline icon actions: a dropdown here widened the table with its hidden menu --}}
                                                <div class="d-flex align-items-center gap-1">
                                                    <a href="{{ route('stock-adjustments.show', $adjustment) }}" class="btn btn-link text-info p-1 mb-0" title="Lihat">
                                                        <i class="fas fa-eye text-sm"></i>
                                                    </a>
                                                    <a href="{{ route('stock-adjustments.edit', $adjustment) }}" class="btn btn-link text-secondary p-1 mb-0" title="Edit">
                                                        <i class="fas fa-pencil-alt text-sm"></i>
                                                    </a>
                                                    <form action="{{ route('stock-adjustments.destroy', $adjustment) }}" method="POST" class="d-inline">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="btn btn-link text-danger p-1 mb-0" title="Hapus"
                                                                onclick="return confirmButtonSubmit(this, 'Hapus penyesuaian ini? Stok dikembalikan seperti sebelumnya.', 'Hapus Penyesuaian')">
                                                            <i class="fas fa-trash text-sm"></i>
                                                        </button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="8" class="text-center py-4">
                                                <div class="d-flex flex-column align-items-center">
                                                    <i class="fas fa-adjust fa-3x text-secondary mb-3"></i>
                                                    <h6 class="text-secondary">Belum ada penyesuaian stok</h6>
                                                    <p class="text-xs text-secondary">Penyesuaian stok toko akan muncul di sini.</p>
                                                </div>
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div class="card-footer d-flex justify-content-center" id="paginationContainer">
                        {{ $stockAdjustments->links() }}
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
