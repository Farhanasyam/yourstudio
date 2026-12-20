@extends('layouts.app', ['class' => 'g-sidenav-show bg-gray-100'])

@section('content')
    @include('layouts.navbars.auth.topnav', ['title' => 'Tambah Barang'])
    <div id="alert">
        @include('components.alert')
    </div>
    <div class="container-fluid py-4">
        <div class="card mb-4">
            <div class="card-header pb-0">
                <div class="d-flex justify-content-between align-items-center">
                    <h6>Tambah Barang</h6>
                    <a href="{{ route('items.index') }}" class="btn btn-secondary btn-sm">
                        <i class="fas fa-arrow-left" aria-hidden="true"></i> Kembali
                    </a>
                </div>
            </div>
            <div class="card-body">
                <form method="POST" action="{{ route('items.store') }}" id="itemForm">
                    @csrf
                    @include('pages.items.partials.form', ['item' => null])
                    <div class="d-flex justify-content-end gap-2">
                        <a href="{{ route('items.index') }}" class="btn btn-secondary">Batal</a>
                        <button type="submit" class="btn btn-primary">Simpan Barang</button>
                    </div>
                </form>
            </div>
        </div>
        @include('layouts.footers.auth.footer')
    </div>
@endsection

@push('scripts')
<script>
    // A barcode scanner ends with Enter: don't let it save the half-filled form
    document.getElementById('barcode_value').addEventListener('keydown', function (e) {
        if (e.key === 'Enter') e.preventDefault();
    });
</script>
@endpush
