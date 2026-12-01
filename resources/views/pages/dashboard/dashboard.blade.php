{{-- resources/views/pages/dashboard/dashboard.blade.php --}}
@extends('layouts.app', ['class' => 'g-sidenav-show bg-gray-100'])

@section('content')
@include('layouts.navbars.auth.topnav', ['title' => 'Dashboard'])
<div class="container-fluid py-4">
    {{-- Pending Users Notification for Super Admin --}}
    @if(auth()->user()->isSuperAdmin() && $pendingUsers->count() > 0)
    <div class="row mb-3">
        <div class="col-12">
            <div class="alert alert-warning alert-dismissible fade show" role="alert">
                <div class="d-flex align-items-center">
                    <i class="fas fa-users me-2" aria-hidden="true"></i>
                    <span><strong>Perhatian:</strong> ada {{ $pendingUsers->count() }} user baru yang menunggu persetujuan.</span>
                    <a href="{{ route('user-management.index', ['approval_status' => 'pending']) }}" class="btn btn-sm btn-warning ms-3">
                        Tinjau
                    </a>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
            </div>
        </div>
    </div>
    @endif
    
    @php
        $user = auth()->user();
        $today = now()->toDateString();
        // A kasir's sales figures are their own sales only (see DashboardController)
        $mine = $user->isKasir() ? ' Saya' : '';
    @endphp
    <style>
        /* Clickable stat cards: the title link is stretched over the whole card,
           the small sub-links sit above it so they keep their own target */
        .stat-card { transition: transform .15s ease, box-shadow .15s ease; }
        .stat-card.is-link:hover { transform: translateY(-3px); box-shadow: 0 .5rem 1.5rem rgba(0,0,0,.12) !important; }
        .stat-card .stretched-link { color: inherit; }
        .stat-card .stat-sublink { position: relative; z-index: 2; text-decoration: none; }
        .stat-card .stat-sublink:hover { text-decoration: underline; }
    </style>
    <div class="row">
        <div class="col-xl-3 col-sm-6 mb-4">
            <div class="card stat-card is-link h-100">
                <div class="card-body p-3">
                    <div class="row">
                        <div class="col-8">
                            <div class="numbers">
                                <a href="{{ route('sales.index', ['start_date' => $today, 'end_date' => $today]) }}" class="stretched-link">
                                    <p class="text-sm mb-0 text-uppercase font-weight-bold">{{ $mine ? 'Penjualan Saya Hari Ini' : 'Penjualan Hari Ini' }}</p>
                                </a>
                                <h5 class="font-weight-bolder">Rp {{ number_format($todaySales) }}</h5>
                                <p class="mb-0 text-sm">
                                    @if($salesGrowth > 0)
                                        <span class="text-success text-sm font-weight-bolder">+{{ number_format($salesGrowth, 1) }}%</span> dibanding kemarin
                                    @elseif($salesGrowth < 0)
                                        <span class="text-danger text-sm font-weight-bolder">{{ number_format($salesGrowth, 1) }}%</span> dibanding kemarin
                                    @else
                                        <span class="text-secondary text-sm font-weight-bolder">0%</span> dibanding kemarin
                                    @endif
                                </p>
                            </div>
                        </div>
                        <div class="col-4 text-end">
                            <div class="icon icon-shape bg-gradient-primary shadow-primary text-center rounded-circle">
                                <i class="fas fa-coins text-lg opacity-10" aria-hidden="true"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-sm-6 mb-4">
            <div class="card stat-card h-100 {{ $user->canManageItems() ? 'is-link' : '' }}">
                <div class="card-body p-3">
                    <div class="row">
                        <div class="col-8">
                            <div class="numbers">
                                @if($user->canManageItems())
                                    <a href="{{ route('items.index') }}" class="stretched-link">
                                        <p class="text-sm mb-0 text-uppercase font-weight-bold">Jumlah Barang</p>
                                    </a>
                                @else
                                    <p class="text-sm mb-0 text-uppercase font-weight-bold">Jumlah Barang</p>
                                @endif
                                <h5 class="font-weight-bolder">{{ number_format($totalItems) }}</h5>
                                <p class="mb-0 text-sm">
                                    @if($user->canManageItems())
                                        <a href="{{ route('items.index', ['stock_status' => 'low_stock']) }}" class="stat-sublink text-dark">
                                            <span class="text-warning text-sm font-weight-bolder">{{ number_format($lowStockCount) }}</span> menipis
                                        </a>
                                        &middot;
                                        <a href="{{ route('items.index', ['stock_status' => 'out_of_stock']) }}" class="stat-sublink text-dark">
                                            <span class="text-danger text-sm font-weight-bolder">{{ number_format($outOfStockCount) }}</span> habis
                                        </a>
                                    @else
                                        <a href="#low-stock-items" class="stat-sublink text-dark">
                                            <span class="text-warning text-sm font-weight-bolder">{{ number_format($lowStockCount) }}</span> menipis
                                            &middot;
                                            <span class="text-danger text-sm font-weight-bolder">{{ number_format($outOfStockCount) }}</span> habis
                                        </a>
                                    @endif
                                </p>
                            </div>
                        </div>
                        <div class="col-4 text-end">
                            <div class="icon icon-shape bg-gradient-success shadow-success text-center rounded-circle">
                                <i class="fas fa-boxes text-lg opacity-10" aria-hidden="true"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-sm-6 mb-4">
            <div class="card stat-card h-100 {{ $user->canManageItems() ? 'is-link' : '' }}">
                <div class="card-body p-3">
                    <div class="row">
                        <div class="col-8">
                            <div class="numbers">
                                @if($user->canManageItems())
                                    <a href="{{ route('suppliers.index', ['is_active' => 1]) }}" class="stretched-link">
                                        <p class="text-sm mb-0 text-uppercase font-weight-bold">Supplier Aktif</p>
                                    </a>
                                @else
                                    <p class="text-sm mb-0 text-uppercase font-weight-bold">Supplier Aktif</p>
                                @endif
                                <h5 class="font-weight-bolder">{{ number_format($totalSuppliers) }}</h5>
                                <p class="mb-0 text-sm">
                                    @if($user->canManageItems())
                                        <a href="{{ route('stock-in.index', ['start_date' => now()->subDays(30)->toDateString()]) }}" class="stat-sublink text-dark">
                                            <span class="text-success text-sm font-weight-bolder">{{ number_format($recentDeliveriesCount) }}</span> pengiriman (30 hari)
                                        </a>
                                    @else
                                        <span class="text-success text-sm font-weight-bolder">{{ number_format($recentDeliveriesCount) }}</span> pengiriman (30 hari)
                                    @endif
                                </p>
                            </div>
                        </div>
                        <div class="col-4 text-end">
                            <div class="icon icon-shape bg-gradient-warning shadow-warning text-center rounded-circle">
                                <i class="fas fa-truck text-lg opacity-10" aria-hidden="true"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-sm-6 mb-4">
            <div class="card stat-card h-100 {{ $user->isSuperAdmin() ? 'is-link' : '' }}">
                <div class="card-body p-3">
                    <div class="row">
                        <div class="col-8">
                            <div class="numbers">
                                @if($user->isSuperAdmin())
                                    <a href="{{ route('user-management.index') }}" class="stretched-link">
                                        <p class="text-sm mb-0 text-uppercase font-weight-bold">Pengguna</p>
                                    </a>
                                @else
                                    <p class="text-sm mb-0 text-uppercase font-weight-bold">Pengguna</p>
                                @endif
                                <h5 class="font-weight-bolder">{{ number_format($totalUsers) }}</h5>
                                <p class="mb-0 text-sm">
                                    @if($user->isSuperAdmin())
                                        <a href="{{ route('user-management.index', ['approval_status' => 'pending']) }}" class="stat-sublink text-dark">
                                            <span class="text-info text-sm font-weight-bolder">{{ $pendingUsers->count() }}</span> menunggu persetujuan
                                        </a>
                                    @else
                                        <span class="text-info text-sm font-weight-bolder">{{ $pendingUsers->count() }}</span> menunggu persetujuan
                                    @endif
                                </p>
                            </div>
                        </div>
                        <div class="col-4 text-end">
                            <div class="icon icon-shape bg-gradient-info shadow-info text-center rounded-circle">
                                <i class="fas fa-users text-lg opacity-10" aria-hidden="true"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Quick Actions -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card">
                <div class="card-header pb-0">
                    <h6>Aksi Cepat</h6>
                </div>
                <div class="card-body p-3">
                    <div class="row">
                        {{-- Only show actions the current role can open --}}
                        <div class="col-md-3">
                            <a href="{{ route('kasir.index') }}" class="btn btn-primary w-100 mb-2">
                                <i class="fas fa-cash-register me-2" aria-hidden="true"></i> Transaksi Baru
                            </a>
                        </div>
                        @if($user->canManageItems())
                        <div class="col-md-3">
                            <a href="{{ route('stock-in.create') }}" class="btn btn-outline-primary w-100 mb-2">
                                <i class="fas fa-dolly me-2" aria-hidden="true"></i> Catat Stok Masuk
                            </a>
                        </div>
                        <div class="col-md-3">
                            <a href="{{ route('items.create') }}" class="btn btn-outline-primary w-100 mb-2">
                                <i class="fas fa-plus me-2" aria-hidden="true"></i> Tambah Barang
                            </a>
                        </div>
                        @else
                        <div class="col-md-3">
                            <a href="{{ route('transaction-history.index') }}" class="btn btn-outline-primary w-100 mb-2">
                                <i class="fas fa-receipt me-2" aria-hidden="true"></i> Riwayat Transaksi
                            </a>
                        </div>
                        @endif
                        @if($user->canViewReports())
                        <div class="col-md-3">
                            <a href="{{ route('reports.index') }}" class="btn btn-outline-primary w-100 mb-2">
                                <i class="fas fa-file-lines me-2" aria-hidden="true"></i> Buka Laporan
                            </a>
                        </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Charts -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card">
                <div class="card-header pb-0">
                    <h6 class="mb-0">Jumlah barang per kategori</h6>
                </div>
                <div class="card-body">
                    @if($itemsByCategory->isEmpty())
                        <p class="text-sm text-muted mb-0">Belum ada barang. Tambahkan barang dan pilih kategorinya untuk melihat sebarannya di sini.</p>
                    @else
                        <div style="position: relative; height: {{ max(180, $itemsByCategory->count() * 30) }}px;">
                            <canvas id="itemsByCategoryChart" role="img" aria-label="Jumlah barang per kategori"></canvas>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-lg-6 mb-4">
            <div class="card">
                <div class="card-header pb-0">
                    <h6>{{ $mine ? 'Transaksi Terakhir Saya' : 'Penjualan Terakhir' }}</h6>
                </div>
                <div class="card-body p-3">
                    <div class="table-responsive">
                        <table class="table align-items-center mb-0">
                            <thead>
                                <tr>
                                    <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Kode Transaksi</th>
                                    <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7 ps-2">Kasir</th>
                                    <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7 ps-2">Total</th>
                                    <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7 ps-2">Tanggal</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($recentSales as $sale)
                                <tr>
                                    <td>
                                        <div class="d-flex px-2 py-1">
                                            <div class="d-flex flex-column justify-content-center">
                                                <h6 class="mb-0 text-sm">{{ $sale->transaction_code }}</h6>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <p class="text-xs font-weight-bold mb-0">{{ $sale->cashier->name ?? 'N/A' }}</p>
                                    </td>
                                    <td>
                                        <p class="text-xs font-weight-bold mb-0">Rp {{ number_format($sale->total_amount) }}</p>
                                    </td>
                                    <td>
                                        <p class="text-xs font-weight-bold mb-0">{{ $sale->created_at->setTimezone('Asia/Jakarta')->format('d/m/Y') }}</p>
                                    </td>
                                </tr>
                                @empty
                                <tr>
                                    <td colspan="4" class="text-center text-sm text-muted py-4">Belum ada penjualan. Transaksi dari menu Kasir akan muncul di sini.</td>
                                </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-6 mb-4" id="low-stock-items">
            <div class="card">
                <div class="card-header pb-0 d-flex justify-content-between align-items-start flex-wrap gap-2">
                    <div>
                        <h6 class="mb-0">Stok Menipis</h6>
                        <p class="text-xs text-secondary mb-0">
                            <span class="text-danger font-weight-bold">{{ number_format($outOfStockCount) }} habis</span>
                            &middot;
                            <span class="text-warning font-weight-bold">{{ number_format($lowStockCount - $outOfStockCount) }} menipis</span>
                            @if($lowStockCount > $lowStockItems->count())
                                &middot; menampilkan {{ $lowStockItems->count() }} dari {{ number_format($lowStockCount) }}
                            @endif
                        </p>
                    </div>
                    @if(auth()->user()->canManageItems() && $lowStockCount > 0)
                        <div class="d-flex gap-2">
                            <a href="{{ route('items.index', ['stock_status' => 'out_of_stock']) }}" class="btn btn-sm btn-outline-danger mb-0">Lihat yang habis</a>
                            <a href="{{ route('items.index', ['stock_status' => 'low_stock']) }}" class="btn btn-sm btn-outline-warning mb-0">Lihat semua</a>
                        </div>
                    @endif
                </div>
                <div class="card-body p-3">
                    <div class="table-responsive">
                        <table class="table align-items-center mb-0">
                            <thead>
                                <tr>
                                    <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Nama Barang</th>
                                    <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7 ps-2">Kategori</th>
                                    <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7 ps-2">Stok / Min</th>
                                    <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7 ps-2">Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($lowStockItems as $item)
                                <tr>
                                    <td>
                                        <div class="d-flex px-2 py-1">
                                            <div class="d-flex flex-column justify-content-center">
                                                @if(auth()->user()->canManageItems())
                                                    <a href="{{ route('items.show', $item) }}"><h6 class="mb-0 text-sm">{{ $item->name }}</h6></a>
                                                @else
                                                    <h6 class="mb-0 text-sm">{{ $item->name }}</h6>
                                                @endif
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <p class="text-xs font-weight-bold mb-0">{{ $item->category->name ?? 'N/A' }}</p>
                                    </td>
                                    <td>
                                        <p class="text-xs font-weight-bold mb-0">{{ $item->stock_quantity }} / {{ $item->minimum_stock }} {{ $item->unit }}</p>
                                    </td>
                                    <td>
                                        @if($item->stock_quantity <= 0)
                                            <span class="badge badge-sm bg-gradient-danger">Habis</span>
                                        @else
                                            <span class="badge badge-sm bg-gradient-warning">Menipis</span>
                                        @endif
                                    </td>
                                </tr>
                                @empty
                                <tr>
                                    <td colspan="4" class="text-center text-sm text-muted py-4">Semua stok aman. Barang di bawah stok minimum akan muncul di sini.</td>
                                </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @if(!$user->isKasir())
    <div class="row">
        <div class="col-lg-6 mb-4">
            <div class="card">
                <div class="card-header pb-0">
                    <h6>Stok Masuk Terakhir</h6>
                </div>
                <div class="card-body p-3">
                    <div class="table-responsive">
                        <table class="table align-items-center mb-0">
                            <thead>
                                <tr>
                                    <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">No.</th>
                                    <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7 ps-2">Supplier</th>
                                    <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7 ps-2">Total</th>
                                    <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7 ps-2">Tanggal</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($recentStockIns as $stockIn)
                                <tr>
                                    <td>
                                        <div class="d-flex px-2 py-1">
                                            <div class="d-flex flex-column justify-content-center">
                                                <h6 class="mb-0 text-sm">#{{ $stockIn->id }}</h6>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <p class="text-xs font-weight-bold mb-0">{{ $stockIn->supplier->name ?? 'N/A' }}</p>
                                    </td>
                                    <td>
                                        <p class="text-xs font-weight-bold mb-0">Rp {{ number_format($stockIn->total_amount) }}</p>
                                    </td>
                                    <td>
                                        <p class="text-xs font-weight-bold mb-0">{{ $stockIn->created_at->setTimezone('Asia/Jakarta')->format('d/m/Y') }}</p>
                                    </td>
                                </tr>
                                @empty
                                <tr>
                                    <td colspan="4" class="text-center text-sm text-muted py-4">Belum ada stok masuk. Catat lewat menu Stok Masuk.</td>
                                </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

    </div>
    @endif

    <div class="row">
        <div class="col-lg-12 mb-4">
            <div class="card">
                <div class="card-header pb-0">
                    <h6>{{ $mine ? 'Statistik Penjualan Saya' : 'Statistik Penjualan' }}</h6>
                </div>
                <div class="card-body p-3">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="card">
                                <div class="card-body p-3">
                                    <div class="row">
                                        <div class="col-8">
                                            <div class="numbers">
                                                <p class="text-sm mb-0 text-uppercase font-weight-bold">{{ $mine ? 'Penjualan Saya Bulan Ini' : 'Penjualan Bulan Ini' }}</p>
                                                <h5 class="font-weight-bolder mb-0">Rp {{ number_format($currentMonthSales) }}</h5>
                                            </div>
                                        </div>
                                        <div class="col-4 text-end">
                                            <div class="icon icon-shape bg-gradient-primary text-center rounded-circle">
                                                <i class="ni ni-money-coins text-lg text-primary opacity-10" aria-hidden="true"></i>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="card">
                                <div class="card-body p-3">
                                    <div class="row">
                                        <div class="col-8">
                                            <div class="numbers">
                                                <p class="text-sm mb-0 text-uppercase font-weight-bold">{{ $mine ? 'Total Penjualan Saya' : 'Total Penjualan' }}</p>
                                                <h5 class="font-weight-bolder mb-0">Rp {{ number_format($totalSales) }}</h5>
                                            </div>
                                        </div>
                                        <div class="col-4 text-end">
                                            <div class="icon icon-shape bg-gradient-primary text-center rounded-circle">
                                                <i class="ni ni-chart-bar-32 text-lg text-success opacity-10" aria-hidden="true"></i>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<!-- Chart.js -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function() {

    // Items by Category: bars read better than a 12-slice donut and need no color legend
    const itemsByCategoryEl = document.getElementById('itemsByCategoryChart');
    if (!itemsByCategoryEl) return;
    new Chart(itemsByCategoryEl.getContext('2d'), {
        type: 'bar',
        data: {
            labels: @json($itemsByCategory->pluck('name')),
            datasets: [{
                label: 'Jumlah barang',
                data: @json($itemsByCategory->pluck('items_count')),
                backgroundColor: '#5b3a17',
                borderRadius: 4,
                maxBarThickness: 18
            }]
        },
        options: {
            indexAxis: 'y',
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
                x: { beginAtZero: true, ticks: { precision: 0, color: '#6b625a' }, grid: { color: '#efe8df' } },
                y: { ticks: { color: '#3b2f26', font: { family: 'Nunito', weight: '600' } }, grid: { display: false } }
            }
        }
    });
});
</script>
@endpush