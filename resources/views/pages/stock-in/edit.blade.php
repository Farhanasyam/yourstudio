@extends('layouts.app', ['class' => 'g-sidenav-show bg-gray-100'])

@section('content')
    @include('layouts.navbars.auth.topnav', ['title' => 'Edit Stok Masuk'])
    <div id="alert">
        @include('components.alert')
    </div>
    <div class="container-fluid py-4">
        <div class="card mb-4">
            <div class="card-header pb-0">
                <div class="d-flex justify-content-between align-items-center">
                    <h6 class="mb-0">Edit Stok Masuk {{ $stockIn->transaction_code }}</h6>
                    <a href="{{ route('stock-in.index') }}" class="btn btn-secondary btn-sm mb-0">
                        <i class="fas fa-arrow-left" aria-hidden="true"></i> Kembali
                    </a>
                </div>
            </div>
            <div class="card-body">
                <form action="{{ route('stock-in.update', $stockIn) }}" method="POST">
                    @csrf
                    @method('PUT')
                    @include('pages.stock-in.partials.form', ['stockIn' => $stockIn])
                </form>
            </div>
        </div>
    </div>
@endsection
