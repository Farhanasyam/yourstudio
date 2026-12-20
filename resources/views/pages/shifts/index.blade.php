@extends('layouts.app', ['class' => 'g-sidenav-show bg-gray-100'])

@section('content')
    @include('layouts.navbars.auth.topnav', ['title' => 'Shift Kasir'])
    <div id="alert">
        @include('components.alert')
    </div>
    <div class="container-fluid py-4">
        <div class="row">
            <div class="col-lg-4 mb-4">
                <div class="card h-100">
                    <div class="card-body p-3">
                        @if($openShift)
                            <p class="text-xs text-secondary text-uppercase font-weight-bold mb-1">Shift Anda</p>
                            <h5 class="mb-1">Sedang berjalan</h5>
                            <p class="text-sm text-secondary mb-3">
                                Dibuka {{ $openShift->opened_at->format('d M Y H:i') }}<br>
                                Modal awal Rp {{ number_format($openShift->opening_cash, 0, ',', '.') }}
                            </p>
                            <a href="{{ route('shifts.show', $openShift) }}" class="btn btn-primary btn-sm mb-0">
                                <i class="fas fa-cash-register me-1"></i> Lihat &amp; Tutup Shift
                            </a>
                        @else
                            <p class="text-xs text-secondary text-uppercase font-weight-bold mb-1">Shift Anda</p>
                            <h5 class="mb-3">Buka Shift</h5>
                            <form method="POST" action="{{ route('shifts.store') }}">
                                @csrf
                                <div class="mb-3">
                                    <label for="opening_cash" class="form-label">Modal awal di laci (Rp)</label>
                                    <input type="number" min="0" step="1" name="opening_cash" id="opening_cash"
                                           class="form-control @error('opening_cash') is-invalid @enderror"
                                           value="{{ old('opening_cash') }}" required placeholder="0">
                                    @error('opening_cash')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                                <div class="mb-3">
                                    <label for="opening_note" class="form-label">Catatan (opsional)</label>
                                    <input type="text" name="opening_note" id="opening_note" maxlength="500" class="form-control" value="{{ old('opening_note') }}">
                                </div>
                                <button type="submit" class="btn btn-primary btn-sm mb-0">
                                    <i class="fas fa-play me-1"></i> Buka Shift
                                </button>
                            </form>
                        @endif
                    </div>
                </div>
            </div>
            <div class="col-lg-8 mb-4">
                <div class="card h-100">
                    <div class="card-body p-3">
                        <h6 class="mb-2">Cara kerja shift</h6>
                        <ol class="text-sm text-secondary mb-0 ps-3">
                            <li>Saat mulai bertugas, hitung uang di laci lalu <strong>Buka Shift</strong> dengan jumlah itu sebagai modal awal.</li>
                            <li>Semua transaksi Anda selama shift terbuka masuk ke shift ini. Internet mati? Shift tetap bisa dibuka di halaman Kasir.</li>
                            <li>Saat selesai, hitung lagi uang tunai di laci lalu <strong>Tutup Shift</strong>. Sistem membandingkannya dengan modal awal + penjualan tunai dan menampilkan selisihnya.</li>
                        </ol>
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-12">
                @php
                    $filters = [
                        ['name' => 'status', 'label' => 'Status', 'type' => 'select', 'options' => ['open' => 'Terbuka', 'closed' => 'Ditutup']],
                        ['name' => 'start_date', 'label' => 'Dari Tanggal', 'type' => 'date'],
                        ['name' => 'end_date', 'label' => 'Sampai Tanggal', 'type' => 'date'],
                    ];
                    if ($cashiers->isNotEmpty()) {
                        array_unshift($filters, ['name' => 'user_id', 'label' => 'Kasir', 'type' => 'select', 'options' => $cashiers->all()]);
                    }
                @endphp

                <div class="card mb-4">
                    <div class="card-header pb-0">
                        <h6 class="mb-0">Riwayat Shift</h6>
                    </div>
                    <div class="card-body pb-0">
                        <form method="GET" action="{{ route('shifts.index') }}" class="row g-2 align-items-end">
                            @foreach($filters as $filter)
                                <div class="col-6 col-md">
                                    <label class="form-label text-xs mb-1" for="f_{{ $filter['name'] }}">{{ $filter['label'] }}</label>
                                    @if($filter['type'] === 'select')
                                        <select name="{{ $filter['name'] }}" id="f_{{ $filter['name'] }}" class="form-select form-select-sm" onchange="this.form.submit()">
                                            <option value="">Semua</option>
                                            @foreach($filter['options'] as $value => $label)
                                                <option value="{{ $value }}" @selected(request()->filled($filter['name']) && (string) request($filter['name']) === (string) $value)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    @else
                                        <input type="date" name="{{ $filter['name'] }}" id="f_{{ $filter['name'] }}" class="form-control form-control-sm" value="{{ request($filter['name']) }}" onchange="this.form.submit()">
                                    @endif
                                </div>
                            @endforeach
                            @if(request()->hasAny(array_column($filters, 'name')))
                                <div class="col-auto">
                                    <a href="{{ route('shifts.index') }}" class="btn btn-outline-secondary btn-sm mb-0">Reset</a>
                                </div>
                            @endif
                        </form>
                    </div>
                    <div class="card-body px-0 pt-3 pb-2">
                        <div class="table-responsive p-0">
                            <table class="table align-items-center mb-0">
                                <thead>
                                    <tr>
                                        <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Kasir</th>
                                        <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7 ps-2">Waktu</th>
                                        <th class="text-center text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Status</th>
                                        <th class="text-end text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Modal Awal</th>
                                        <th class="text-end text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Seharusnya</th>
                                        <th class="text-end text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Dihitung</th>
                                        <th class="text-end text-uppercase text-secondary text-xxs font-weight-bolder opacity-7 pe-4">Selisih</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($shifts as $shift)
                                        <tr>
                                            <td class="ps-4">
                                                <a href="{{ route('shifts.show', $shift) }}" class="text-sm font-weight-bold">{{ $shift->user->name ?? '-' }}</a>
                                            </td>
                                            <td>
                                                <p class="text-xs font-weight-bold mb-0">{{ $shift->opened_at->format('d M Y H:i') }}</p>
                                                <p class="text-xs text-secondary mb-0">
                                                    @if($shift->closed_at)
                                                        s/d {{ $shift->closed_at->format($shift->closed_at->isSameDay($shift->opened_at) ? 'H:i' : 'd M Y H:i') }}
                                                    @else
                                                        masih berjalan
                                                    @endif
                                                </p>
                                            </td>
                                            <td class="text-center">
                                                <span class="badge badge-sm bg-gradient-{{ $shift->isOpen() ? 'info' : 'secondary' }}">{{ $shift->isOpen() ? 'Terbuka' : 'Ditutup' }}</span>
                                            </td>
                                            <td class="text-end text-sm">Rp {{ number_format($shift->opening_cash, 0, ',', '.') }}</td>
                                            <td class="text-end text-sm">{{ $shift->expected_cash !== null ? 'Rp ' . number_format($shift->expected_cash, 0, ',', '.') : '-' }}</td>
                                            <td class="text-end text-sm">{{ $shift->counted_cash !== null ? 'Rp ' . number_format($shift->counted_cash, 0, ',', '.') : '-' }}</td>
                                            <td class="text-end text-sm pe-4">
                                                @if($shift->cash_difference === null)
                                                    -
                                                @else
                                                    <span class="font-weight-bold text-{{ $shift->cash_difference == 0 ? 'success' : 'danger' }}">
                                                        {{ \App\Models\CashShift::signedRupiah((float) $shift->cash_difference) }}
                                                    </span>
                                                @endif
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="7" class="text-center py-4">
                                                <i class="fas fa-user-clock fa-3x text-secondary mb-3"></i>
                                                <h6 class="text-secondary">Belum ada shift</h6>
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div class="card-footer d-flex justify-content-center">
                        {{ $shifts->links() }}
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
