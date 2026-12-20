@extends('layouts.app', ['class' => 'g-sidenav-show bg-gray-100'])

@section('content')
    @include('layouts.navbars.auth.topnav', ['title' => 'Kategori'])
    <div id="alert">
        @include('components.alert')
    </div>
    <div class="container-fluid py-4">
        <div class="row">
            <div class="col-12">
                @php
                    $filters = [
                        [
                            'name' => 'items_count',
                            'label' => 'Jumlah Barang',
                            'type' => 'select',
                            'options' => [
                                'has_items' => 'Ada barang',
                                'no_items' => 'Tidak ada barang'
                            ]
                        ]
                    ];
                @endphp
                
                <x-search-form 
                    placeholder="Cari nama, deskripsi, atau kode kategori..." 
                    :filters="$filters" 
                    :showFilters="true" />
                
                <div class="card mb-4">
                    <div class="card-header pb-0">
                        <div class="d-flex justify-content-between align-items-center">
                            <h6>Kategori</h6>
                            <a href="{{ route('categories.create') }}" class="btn btn-primary btn-sm">
                                <i class="fas fa-plus"></i> Tambah Kategori
                            </a>
                        </div>
                    </div>
                    <div class="card-body px-0 pt-0 pb-2" id="tableContainer">
                        @include('pages.categories.partials.table')
                    </div>
                    
                    <div class="card-footer d-flex justify-content-center" id="paginationContainer">
                        {{ $categories->links() }}
                    </div>
                </div>
            </div>
        </div>
        @include('layouts.footers.auth.footer')
    </div>
@endsection
