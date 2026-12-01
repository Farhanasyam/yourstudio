@extends('layouts.app', ['class' => 'g-sidenav-show bg-gray-100'])

@section('content')
    @include('layouts.navbars.auth.topnav', ['title' => 'Import SQL'])
    @include('components.alert')
    @php
        $result = session('import_result');
        $verbs = ['INSERT' => 'ditambah', 'UPDATE' => 'diubah', 'DELETE' => 'dihapus'];
        $tableNames = ['items' => 'Barang', 'item_shopee_prices' => 'Harga Shopee', 'categories' => 'Kategori', 'suppliers' => 'Supplier'];
    @endphp
    <div class="container-fluid py-4">
        <div class="row">
            <div class="col-lg-7 mb-4">
                <div class="card mb-4">
                    <div class="card-header pb-0">
                        <h6 class="mb-0">Import File SQL</h6>
                        <p class="text-sm mb-0">Masukkan data barang dari file <code>.sql</code>, misalnya daftar harga. Hanya Super Admin yang bisa membuka halaman ini.</p>
                    </div>
                    <div class="card-body">
                        @if($errors->any())
                        <div class="alert alert-danger text-white text-sm">
                            @foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach
                        </div>
                        @endif
                        @if(session('import_statement'))
                        <div class="mb-3">
                            <div class="text-xs text-muted mb-1">Perintah yang ditolak / gagal:</div>
                            <pre class="bg-gray-100 border-radius-md p-2 text-xs mb-0" style="white-space: pre-wrap; word-break: break-all;">{{ session('import_statement') }}</pre>
                        </div>
                        @endif

                        <form action="{{ route('sql-import.store') }}" method="POST" enctype="multipart/form-data" id="sqlImportForm">
                            @csrf
                            <div class="form-group mb-3">
                                <label class="form-control-label" for="sql_file">File SQL</label>
                                <input type="file" class="form-control" id="sql_file" name="sql_file" accept=".sql,.txt" required>
                                <small class="text-muted text-xs">Maksimal 2 MB.</small>
                            </div>
                            <div class="form-check form-switch mb-3">
                                <input type="hidden" name="dry_run" value="0">
                                <input class="form-check-input" type="checkbox" id="dry_run" name="dry_run" value="1" checked>
                                <label class="form-check-label" for="dry_run">
                                    <b>Coba dulu tanpa menyimpan</b>
                                    <span class="d-block text-xs text-muted">Semua perintah dijalankan lalu dibatalkan, jadi Anda bisa melihat hasilnya dulu. Matikan untuk benar-benar mengimpor.</span>
                                </label>
                            </div>
                            <button type="submit" class="btn btn-primary mb-0" id="importButton">
                                <i class="fas fa-flask me-1"></i> <span>Coba Import</span>
                            </button>
                        </form>
                    </div>
                </div>

                @if($result)
                <div class="card">
                    <div class="card-header pb-0 d-flex align-items-center gap-2">
                        <h6 class="mb-0">Hasil: {{ $result['file'] }}</h6>
                        @if($result['dry_run'])
                            <span class="badge bg-gradient-warning">Uji coba, belum disimpan</span>
                        @else
                            <span class="badge bg-gradient-success">Tersimpan</span>
                        @endif
                    </div>
                    <div class="card-body">
                        <p class="text-sm mb-2">{{ $result['statements'] }} perintah dijalankan.</p>
                        <div class="table-responsive">
                            <table class="table table-sm align-items-center mb-2">
                                <thead>
                                    <tr>
                                        <th class="text-xs text-uppercase text-secondary ps-2">Tabel</th>
                                        <th class="text-xs text-uppercase text-secondary">Baris {{ $result['dry_run'] ? 'yang akan ' : '' }}berubah</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($result['changes'] as $table => $counts)
                                    <tr>
                                        <td class="text-sm ps-2">{{ $tableNames[$table] ?? $table }} <span class="text-xs text-muted">({{ $table }})</span></td>
                                        <td class="text-sm">
                                            @foreach($counts as $verb => $count)
                                                <span class="me-2">{{ number_format($count, 0, ',', '.') }} {{ $verbs[$verb] ?? $verb }}</span>
                                            @endforeach
                                        </td>
                                    </tr>
                                    @empty
                                    <tr><td colspan="2" class="text-sm ps-2 text-muted">Tidak ada baris yang berubah.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                        @if(!$result['dry_run'] && $result['barcodes'])
                            <p class="text-sm mb-0"><i class="fas fa-barcode me-1"></i> {{ $result['barcodes'] }} barang baru diberi barcode EAN-13.</p>
                        @endif
                        @if($result['dry_run'])
                            <p class="text-sm mb-0 text-warning"><i class="fas fa-info-circle me-1"></i> Kalau hasilnya sudah sesuai, pilih file yang sama lagi, matikan "Coba dulu tanpa menyimpan", lalu Import.</p>
                        @endif
                    </div>
                </div>
                @endif
            </div>

            <div class="col-lg-5 mb-4">
                @if($files)
                <div class="card mb-4">
                    <div class="card-header pb-0">
                        <h6 class="mb-0">File SQL Bawaan</h6>
                        <p class="text-sm mb-0">Unduh, lalu impor lewat form di samping.</p>
                    </div>
                    <div class="card-body pt-2">
                        <ul class="list-group">
                            @foreach($files as $name => $path)
                            <li class="list-group-item border-0 ps-0 d-flex justify-content-between align-items-center">
                                <span class="text-sm"><i class="fas fa-file-code text-secondary me-2"></i>{{ $name }}</span>
                                <a href="{{ route('sql-import.download', $name) }}" class="btn btn-outline-primary btn-sm mb-0">
                                    <i class="fas fa-download me-1"></i> Unduh
                                </a>
                            </li>
                            @endforeach
                        </ul>
                    </div>
                </div>
                @endif

                <div class="card">
                    <div class="card-header pb-0">
                        <h6 class="mb-0"><i class="fas fa-shield-alt text-success me-1"></i> Pengaman</h6>
                    </div>
                    <div class="card-body text-sm">
                        <ul class="ps-3 mb-0">
                            <li class="mb-1">Hanya perintah ini yang diterima:
                                <ul class="ps-3">
                                    @foreach($tables as $table => $allowed)
                                    <li><b>{{ $tableNames[$table] ?? $table }}</b> <span class="text-xs text-muted">({{ $table }})</span>: {{ implode(', ', $allowed) }}</li>
                                    @endforeach
                                </ul>
                            </li>
                            <li class="mb-1">Tabel lain (pengguna, transaksi, stok, dll.) dan perintah seperti DROP, ALTER, TRUNCATE ditolak. File yang berisi satu saja perintah terlarang ditolak seluruhnya.</li>
                            <li class="mb-1">Jumlah stok (<code>stock_quantity</code>) tidak bisa diubah lewat impor; pakai Barang Masuk atau Penyesuaian Stok agar tercatat di kartu stok.</li>
                            <li class="mb-1">Semua perintah berjalan dalam satu transaksi: kalau satu gagal, tidak ada yang berubah.</li>
                            <li class="mb-1">Barang baru dari file langsung diberi barcode EAN-13.</li>
                            <li>Setiap import yang disimpan tercatat di <a href="{{ route('audit-logs.index') }}">Audit Log</a>, termasuk setiap barang yang ditambah atau diubah.</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('js')
<script>
    (function () {
        const toggle = document.getElementById('dry_run');
        const button = document.getElementById('importButton');
        function update() {
            button.className = 'btn mb-0 ' + (toggle.checked ? 'btn-primary' : 'btn-danger');
            button.querySelector('i').className = 'fas me-1 ' + (toggle.checked ? 'fa-flask' : 'fa-file-import');
            button.querySelector('span').textContent = toggle.checked ? 'Coba Import' : 'Import & Simpan';
        }
        toggle.addEventListener('change', update);
        update();
        document.getElementById('sqlImportForm').addEventListener('submit', function (e) {
            if (toggle.checked) return; // a trial run changes nothing
            e.preventDefault();
            const file = document.getElementById('sql_file').files[0];
            confirmSubmit(this, {
                title: 'Import & simpan?',
                html: 'Perubahan dari <b>' + (file ? file.name.replace(/[<>&"]/g, '') : 'file ini') + '</b> akan disimpan ke database.'
                    + '<br><small class="text-muted">Sudah dicoba dulu tanpa menyimpan? Hasil uji coba menunjukkan apa saja yang berubah.</small>',
                confirmButtonText: 'Ya, Import',
                confirmButtonColor: '#b83a35',
            });
        });
    })();
</script>
@endpush
