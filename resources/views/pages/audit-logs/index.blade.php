@extends('layouts.app', ['class' => 'g-sidenav-show bg-gray-100'])

@section('content')
    @include('layouts.navbars.auth.topnav', ['title' => 'Audit Log'])
    <div class="container-fluid py-4">
        <div class="row">
            <div class="col-12">
                @php
                    $filters = [
                        ['name' => 'user_id', 'label' => 'Pengguna', 'type' => 'select', 'options' => $users->all()],
                        ['name' => 'event', 'label' => 'Aksi', 'type' => 'select', 'options' => \App\Models\AuditLog::EVENTS],
                        ['name' => 'subject', 'label' => 'Data', 'type' => 'select', 'options' => $subjects->all()],
                        ['name' => 'start_date', 'label' => 'Dari Tanggal', 'type' => 'date', 'width' => 'auto'],
                        ['name' => 'end_date', 'label' => 'Sampai Tanggal', 'type' => 'date', 'width' => 'auto'],
                    ];
                    $show = function ($value) {
                        if (is_bool($value)) return $value ? 'Ya' : 'Tidak';
                        if ($value === null || $value === '') return '(kosong)';
                        return is_scalar($value) ? (string) $value : json_encode($value, JSON_UNESCAPED_UNICODE);
                    };
                @endphp

                <x-search-form
                    placeholder="Cari keterangan, nama data, atau alamat IP..."
                    :filters="$filters"
                    :showFilters="true" />

                <div class="card mb-4">
                    <div class="card-header pb-0">
                        <h6 class="mb-0">Audit Log</h6>
                        <p class="text-xs text-secondary mb-0">Catatan siapa melakukan apa dan kapan. Tidak bisa diubah atau dihapus. Perubahan stok ada di Kartu Stok.</p>
                    </div>
                    <div class="card-body px-0 pt-0 pb-2">
                        <div class="table-responsive p-0">
                            <table class="table align-items-center mb-0">
                                <thead>
                                    <tr>
                                        <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Waktu</th>
                                        <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7 ps-2">Pengguna</th>
                                        <th class="text-center text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Aksi</th>
                                        <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7 ps-2">Keterangan</th>
                                        <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7 ps-2">IP</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($logs as $log)
                                        <tr>
                                            <td class="ps-4 align-top pt-3">
                                                <p class="text-xs font-weight-bold mb-0">{{ $log->created_at->format('d M Y') }}</p>
                                                <p class="text-xs text-secondary mb-0">{{ $log->created_at->format('H:i:s') }}</p>
                                            </td>
                                            <td class="align-top pt-3">
                                                <p class="text-xs font-weight-bold mb-0">{{ $log->user->name ?? ($log->event === 'login_failed' ? 'Tamu' : 'Sistem') }}</p>
                                                @if($log->user)
                                                    <p class="text-xs text-secondary mb-0">{{ ucfirst($log->user->role) }}</p>
                                                @endif
                                            </td>
                                            <td class="text-center align-top pt-3">
                                                <span class="badge badge-sm bg-gradient-{{ $log->event_color }}">{{ $log->event_label }}</span>
                                            </td>
                                            <td class="align-top pt-3">
                                                <p class="text-sm mb-0 text-wrap" style="max-width: 520px;">{{ $log->description }}</p>
                                                @if($log->old_values || $log->new_values)
                                                    <details class="mt-1">
                                                        <summary class="text-xs text-primary" style="cursor: pointer;">Lihat perubahan</summary>
                                                        <table class="table table-sm mb-0 mt-1 text-xs" style="max-width: 520px;">
                                                            <tbody>
                                                                @foreach(array_unique(array_merge(array_keys($log->old_values ?? []), array_keys($log->new_values ?? []))) as $field)
                                                                    <tr>
                                                                        <td class="text-secondary ps-0 text-wrap">{{ $field }}</td>
                                                                        @if($log->old_values !== null && $log->new_values !== null)
                                                                            <td class="text-danger text-wrap"><del>{{ \Illuminate\Support\Str::limit($show($log->old_values[$field] ?? null), 120) }}</del></td>
                                                                            <td class="text-success text-wrap">{{ \Illuminate\Support\Str::limit($show($log->new_values[$field] ?? null), 120) }}</td>
                                                                        @else
                                                                            <td class="text-wrap" colspan="2">{{ \Illuminate\Support\Str::limit($show(($log->new_values ?? $log->old_values)[$field] ?? null), 120) }}</td>
                                                                        @endif
                                                                    </tr>
                                                                @endforeach
                                                            </tbody>
                                                        </table>
                                                    </details>
                                                @endif
                                            </td>
                                            <td class="align-top pt-3">
                                                <span class="text-xs text-secondary">{{ $log->ip_address ?? '-' }}</span>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="5" class="text-center py-4">
                                                <i class="fas fa-user-shield fa-3x text-secondary mb-3"></i>
                                                <h6 class="text-secondary">Belum ada catatan</h6>
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div class="card-footer d-flex justify-content-center">
                        {{ $logs->links() }}
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
