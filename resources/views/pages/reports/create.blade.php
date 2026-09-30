@extends('layouts.app', ['class' => 'g-sidenav-show bg-gray-100'])

@section('content')
@include('layouts.navbars.auth.topnav', ['title' => 'Buat Laporan Baru'])

@php
    $currentYear = (int) now()->format('Y');
@endphp

<div class="container-fluid py-4">
    <div class="row">
        <div class="col-12">
            <div class="card mb-4">
                <div class="card-header pb-0">
                    <div class="row">
                        <div class="col-6 d-flex align-items-center">
                            <h6>Buat Laporan Baru</h6>
                        </div>
                        <div class="col-6 text-end">
                            <a href="{{ route('reports.index') }}" class="btn btn-secondary btn-sm">
                                <i class="fas fa-arrow-left"></i> Kembali ke Laporan
                            </a>
                        </div>
                    </div>
                </div>
                <div class="card-body">
                    @if($errors->any())
                    <div class="alert alert-danger text-white text-sm">
                        @foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach
                    </div>
                    @endif

                    <form action="{{ route('reports.store') }}" method="POST" id="reportForm">
                        @csrf

                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="type" class="form-control-label">Jenis Laporan <span class="text-danger">*</span></label>
                                    <select class="form-control @error('type') is-invalid @enderror" id="type" name="type" required>
                                        <optgroup label="Laporan Penjualan per Periode">
                                            @foreach(\App\Models\Report::periodTypes() as $typeKey)
                                            <option value="{{ $typeKey }}" {{ old('type', $type) == $typeKey ? 'selected' : '' }}>{{ $reportTypes[$typeKey] }}</option>
                                            @endforeach
                                        </optgroup>
                                        <optgroup label="Laporan Lainnya">
                                            @foreach($reportTypes as $typeKey => $typeName)
                                            @continue(in_array($typeKey, \App\Models\Report::periodTypes()))
                                            <option value="{{ $typeKey }}" {{ old('type', $type) == $typeKey ? 'selected' : '' }}>{{ $typeName }}</option>
                                            @endforeach
                                        </optgroup>
                                    </select>
                                    @error('type')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="name" class="form-control-label">Nama Laporan <small class="text-muted">(opsional)</small></label>
                                    <input type="text" class="form-control @error('name') is-invalid @enderror"
                                           id="name" name="name" value="{{ old('name') }}" maxlength="255"
                                           placeholder="Kosongkan untuk nama otomatis, mis. Laporan Penjualan Harian - {{ now()->locale('id')->translatedFormat('l, j F Y') }}">
                                    @error('name')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>
                        </div>

                        {{-- One of these period pickers is shown, depending on the report type --}}
                        <div class="row period-field" data-types="daily_sales">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="period_date" class="form-control-label">Tanggal <span class="text-danger">*</span></label>
                                    <input type="date" class="form-control" id="period_date" name="period_date"
                                           value="{{ old('period_date', now()->format('Y-m-d')) }}" max="{{ now()->format('Y-m-d') }}">
                                </div>
                            </div>
                            <div class="col-md-6 d-flex align-items-end">
                                <div class="form-group">
                                    <button type="button" class="btn btn-outline-primary btn-sm mb-0 me-1" data-set="period_date" data-value="{{ now()->format('Y-m-d') }}">Hari Ini</button>
                                    <button type="button" class="btn btn-outline-primary btn-sm mb-0" data-set="period_date" data-value="{{ now()->subDay()->format('Y-m-d') }}">Kemarin</button>
                                </div>
                            </div>
                        </div>

                        <div class="row period-field" data-types="monthly_sales">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="period_month" class="form-control-label">Bulan <span class="text-danger">*</span></label>
                                    <input type="month" class="form-control" id="period_month" name="period_month"
                                           value="{{ old('period_month', now()->format('Y-m')) }}" max="{{ now()->format('Y-m') }}">
                                </div>
                            </div>
                            <div class="col-md-6 d-flex align-items-end">
                                <div class="form-group">
                                    <button type="button" class="btn btn-outline-primary btn-sm mb-0 me-1" data-set="period_month" data-value="{{ now()->format('Y-m') }}">Bulan Ini</button>
                                    <button type="button" class="btn btn-outline-primary btn-sm mb-0" data-set="period_month" data-value="{{ now()->subMonthNoOverflow()->format('Y-m') }}">Bulan Lalu</button>
                                </div>
                            </div>
                        </div>

                        <div class="row period-field" data-types="yearly_sales">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="period_year" class="form-control-label">Tahun <span class="text-danger">*</span></label>
                                    <select class="form-control" id="period_year" name="period_year">
                                        @for($y = $currentYear; $y >= $currentYear - 5; $y--)
                                        <option value="{{ $y }}" {{ (int) old('period_year', $currentYear) === $y ? 'selected' : '' }}>{{ $y }}</option>
                                        @endfor
                                    </select>
                                </div>
                            </div>
                        </div>

                        <div class="row period-field" data-types="item_trends cashier_performance sales_by_category profit_analysis" id="dateRangeRow">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="start_date" class="form-control-label">Tanggal Mulai <span class="text-danger">*</span></label>
                                    <input type="date" class="form-control @error('start_date') is-invalid @enderror"
                                           id="start_date" name="start_date" value="{{ old('start_date', date('Y-m-01')) }}">
                                    @error('start_date')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="end_date" class="form-control-label">Tanggal Selesai <span class="text-danger">*</span></label>
                                    <input type="date" class="form-control @error('end_date') is-invalid @enderror"
                                           id="end_date" name="end_date" value="{{ old('end_date', date('Y-m-d')) }}">
                                    @error('end_date')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>
                        </div>

                        <div class="row mt-2">
                            <div class="col-12">
                                <div class="alert alert-light border mb-0">
                                    <h6 class="mb-1" id="report-title"><i class="fas fa-info-circle"></i> Informasi Laporan</h6>
                                    <p class="text-sm mb-0" id="report-info">Pilih jenis laporan untuk melihat informasi detail tentang data yang akan disertakan.</p>
                                </div>
                            </div>
                        </div>

                        <div class="row mt-4">
                            <div class="col-12 text-end">
                                <button type="submit" class="btn btn-primary" id="generateBtn">
                                    <i class="fas fa-file-alt"></i> Buat Laporan
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

@push('js')
<script>
document.addEventListener('DOMContentLoaded', function() {
    const typeSelect = document.getElementById('type');
    const reportTitle = document.getElementById('report-title');
    const reportInfo = document.getElementById('report-info');
    const generateBtn = document.getElementById('generateBtn');
    const reportForm = document.getElementById('reportForm');

    const reportDescriptions = {
        'daily_sales': 'Rekap penjualan satu hari: total penjualan, diskon, HPP dan laba kotor, rincian setiap transaksi, metode pembayaran, serta barang terlaris hari itu.',
        'monthly_sales': 'Rekap penjualan satu bulan: ringkasan dan rincian per tanggal (termasuk hari tanpa penjualan), hari penjualan tertinggi, metode pembayaran, dan barang terlaris.',
        'yearly_sales': 'Rekap penjualan satu tahun: ringkasan dan rincian per bulan, bulan penjualan tertinggi, metode pembayaran, dan barang terlaris sepanjang tahun.',
        'stock_report': 'Ikhtisar inventaris yang menunjukkan jumlah stok saat ini, nilai stok, dan detail barang di semua kategori.',
        'low_stock': 'Daftar barang yang stoknya menipis atau habis. Penting untuk perencanaan pembelian.',
        'item_trends': 'Barang yang paling laris selama periode yang dipilih, beserta jumlah terjual dan pendapatannya.',
        'cashier_performance': 'Kinerja kasir: jumlah transaksi, total penjualan, dan nilai transaksi rata-rata.',
        'sales_by_category': 'Penjualan dipecah per kategori barang. Berguna untuk analisis kategori dan perencanaan.',
        'profit_analysis': 'Laba kotor per barang: penjualan bersih (sudah dikurangi diskon transaksi) dikurangi HPP, yaitu harga beli barang saat terjual. Transaksi yang dibatalkan tidak dihitung.'
    };

    function updateReportInfo() {
        const type = typeSelect.value;
        reportTitle.innerHTML = '<i class="fas fa-info-circle"></i> ' + typeSelect.options[typeSelect.selectedIndex].text;
        reportInfo.textContent = reportDescriptions[type] || '';

        // Show the period picker of this type; hidden ones are disabled so they are not sent
        document.querySelectorAll('.period-field').forEach(function (row) {
            const active = row.dataset.types.split(' ').includes(type);
            row.style.display = active ? 'flex' : 'none';
            row.querySelectorAll('input, select').forEach(function (input) {
                input.disabled = !active;
                input.required = active;
            });
        });
    }

    document.querySelectorAll('[data-set]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById(btn.dataset.set).value = btn.dataset.value;
        });
    });

    reportForm.addEventListener('submit', function(e) {
        if (!reportForm.checkValidity()) {
            e.preventDefault();
            reportForm.reportValidity();
            return false;
        }
        generateBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Membuat Laporan...';
        generateBtn.disabled = true;
    });

    typeSelect.addEventListener('change', updateReportInfo);
    updateReportInfo();

    // Date range: the end date can't be before the start date
    document.getElementById('start_date').addEventListener('change', function() {
        const end = document.getElementById('end_date');
        if (this.value > end.value) end.value = this.value;
    });
    document.getElementById('end_date').addEventListener('change', function() {
        this.setCustomValidity(this.value < document.getElementById('start_date').value ? 'Tanggal selesai tidak boleh lebih awal dari tanggal mulai' : '');
    });
});
</script>
@endpush
@endsection
