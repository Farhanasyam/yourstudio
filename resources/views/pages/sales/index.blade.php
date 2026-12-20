@extends('layouts.app', ['class' => 'g-sidenav-show bg-gray-100'])

@section('content')
    @include('layouts.navbars.auth.topnav', ['title' => 'Ringkasan Penjualan'])
    <div id="alert">
        @include('components.alert')
    </div>
    <div class="container-fluid py-4">
        <form method="GET" class="card mb-4">
            <div class="card-body p-3">
                <div class="row g-2 align-items-end">
                    <div class="col-6 col-md-3">
                        <label for="start_date" class="form-label mb-1">Dari tanggal</label>
                        <input type="date" class="form-control" id="start_date" name="start_date" value="{{ $startDate->toDateString() }}">
                    </div>
                    <div class="col-6 col-md-3">
                        <label for="end_date" class="form-label mb-1">Sampai tanggal</label>
                        <input type="date" class="form-control" id="end_date" name="end_date" value="{{ $endDate->toDateString() }}">
                    </div>
                    <div class="col-md-auto d-flex gap-2">
                        <button type="submit" class="btn btn-primary mb-0">Tampilkan</button>
                        <a href="{{ route('transaction-history.index', ['start_date' => $startDate->toDateString(), 'end_date' => $endDate->toDateString(), 'status' => 'completed']) }}"
                           class="btn btn-outline-primary mb-0">Lihat transaksinya</a>
                    </div>
                </div>
            </div>
        </form>

        <!-- Statistics Cards -->
        <div class="row mb-4">
            <div class="col-md-4 mb-4">
                <div class="card">
                    <div class="card-body p-3">
                        <div class="row">
                            <div class="col-8">
                                <div class="numbers">
                                    <p class="text-sm mb-0 text-uppercase font-weight-bold">Total Penjualan</p>
                                    <h5 class="font-weight-bolder">
                                        Rp {{ number_format($stats['total_sales'], 0, ',', '.') }}
                                    </h5>
                                    <p class="mb-0">
                                        <span class="text-sm">{{ $stats['total_transactions'] }} transaksi</span>
                                    </p>
                                </div>
                            </div>
                            <div class="col-4 text-end">
                                <div class="icon icon-shape bg-gradient-primary shadow-primary text-center rounded-circle">
                                    <i class="ni ni-money-coins text-lg opacity-10" aria-hidden="true"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-4 mb-4">
                <div class="card">
                    <div class="card-body p-3">
                        <div class="row">
                            <div class="col-8">
                                <div class="numbers">
                                    <p class="text-sm mb-0 text-uppercase font-weight-bold">Penjualan Hari Ini</p>
                                    <h5 class="font-weight-bolder">
                                        Rp {{ number_format($stats['today_sales'], 0, ',', '.') }}
                                    </h5>
                                    <p class="mb-0">
                                        @if($stats['yesterday_sales'] > 0)
                                            @php $growth = (($stats['today_sales'] - $stats['yesterday_sales']) / $stats['yesterday_sales']) * 100; @endphp
                                            <span class="{{ $growth >= 0 ? 'text-success' : 'text-danger' }} text-sm font-weight-bolder">
                                                {{ $growth >= 0 ? '+' : '' }}{{ number_format($growth, 1) }}%
                                            </span>
                                            dari kemarin
                                        @else
                                            <span class="text-info text-sm font-weight-bolder">Kemarin belum ada penjualan</span>
                                        @endif
                                    </p>
                                </div>
                            </div>
                            <div class="col-4 text-end">
                                <div class="icon icon-shape bg-gradient-success shadow-success text-center rounded-circle">
                                    <i class="ni ni-paper-diploma text-lg opacity-10" aria-hidden="true"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-4 mb-4">
                <div class="card">
                    <div class="card-body p-3">
                        <div class="row">
                            <div class="col-8">
                                <div class="numbers">
                                    <p class="text-sm mb-0 text-uppercase font-weight-bold">Rata-rata per Transaksi</p>
                                    <h5 class="font-weight-bolder">
                                        Rp {{ number_format($stats['average_transaction'], 0, ',', '.') }}
                                    </h5>
                                    <p class="mb-0">
                                        <span class="text-sm">dalam periode ini</span>
                                    </p>
                                </div>
                            </div>
                            <div class="col-4 text-end">
                                <div class="icon icon-shape bg-gradient-warning shadow-warning text-center rounded-circle">
                                    <i class="ni ni-cart text-lg opacity-10" aria-hidden="true"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Charts Row -->
        <div class="row mb-4">
            <div class="col-lg-8 mb-4">
                <div class="card">
                    <div class="card-header pb-0">
                        <h6>Penjualan per Hari</h6>
                    </div>
                    <div class="card-body p-3">
                        <div class="chart">
                            <canvas id="dailySalesChart" class="chart-canvas" height="300"></canvas>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-lg-4 mb-4">
                <div class="card">
                    <div class="card-header pb-0">
                        <h6>Penjualan per Kategori</h6>
                    </div>
                    <div class="card-body p-3">
                        <div class="chart">
                            <canvas id="categoryChart" class="chart-canvas" height="300"></canvas>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Barang Terlaris -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-header pb-0">
                        <h6>Barang Terlaris</h6>
                    </div>
                    <div class="card-body px-0 pt-0 pb-2">
                        <div class="table-responsive p-0">
                            <table class="table align-items-center mb-0">
                                <thead>
                                    <tr>
                                        <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Barang</th>
                                        <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7 ps-2">Kategori</th>
                                        <th class="text-center text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Terjual</th>
                                        <th class="text-center text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Omzet</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($topSellingItems as $item)
                                    <tr>
                                        <td>
                                            <div class="d-flex px-2 py-1">
                                                <div class="d-flex flex-column justify-content-center">
                                                    <h6 class="mb-0 text-sm">{{ $item->item->name }}</h6>
                                                    <p class="text-xs text-secondary mb-0">{{ $item->item->sku }}</p>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <p class="text-xs font-weight-bold mb-0">{{ $item->item->category->name }}</p>
                                        </td>
                                        <td class="align-middle text-center text-sm">
                                            <span class="badge badge-sm bg-gradient-success">{{ $item->total_sold }}</span>
                                        </td>
                                        <td class="align-middle text-center">
                                            <span class="text-secondary text-xs font-weight-bold">Rp {{ number_format($item->total_revenue, 0, ',', '.') }}</span>
                                        </td>
                                    </tr>
                                    @empty
                                    <tr>
                                        <td colspan="4" class="text-center py-4">
                                            <p class="text-sm text-secondary mb-0">Belum ada penjualan di periode ini</p>
                                        </td>
                                    </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        @include('layouts.footers.auth.footer')
    </div>
@endsection

@push('js')
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
    // Daily Sales Chart
    const dailySalesCtx = document.getElementById('dailySalesChart').getContext('2d');
    const dailySalesChart = new Chart(dailySalesCtx, {
        type: 'line',
        data: {
            labels: {!! json_encode($dailySales->pluck('date')) !!},
            datasets: [{
                label: 'Penjualan (Rp)',
                data: {!! json_encode($dailySales->pluck('total_sales')) !!},
                borderColor: 'rgb(75, 192, 192)',
                backgroundColor: 'rgba(75, 192, 192, 0.2)',
                tension: 0.1
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'top',
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        callback: function(value) {
                            return 'Rp ' + value.toLocaleString('id-ID');
                        }
                    }
                }
            }
        }
    });

    // Category Chart
    const categoryCtx = document.getElementById('categoryChart').getContext('2d');
    const categoryChart = new Chart(categoryCtx, {
        type: 'doughnut',
        data: {
            labels: {!! json_encode($salesByCategory->pluck('category_name')) !!},
            datasets: [{
                data: {!! json_encode($salesByCategory->pluck('total_sales')) !!},
                backgroundColor: [
                    '#FF6384',
                    '#36A2EB',
                    '#FFCE56',
                    '#4BC0C0',
                    '#9966FF',
                    '#FF9F40'
                ]
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'bottom',
                }
            }
        }
    });
</script>
@endpush
