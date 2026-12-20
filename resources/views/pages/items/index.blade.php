@extends('layouts.app', ['class' => 'g-sidenav-show bg-gray-100'])

@section('content')
    @include('layouts.navbars.auth.topnav', ['title' => 'Barang'])
    <div id="alert">
        @include('components.alert')
    </div>
    <div class="container-fluid py-4">
        <div class="row">
            <div class="col-12">
                @php
                    $filters = [
                        [
                            'name' => 'category_id',
                            'label' => 'Kategori',
                            'type' => 'select',
                            'options' => $categories->pluck('name', 'id')->toArray()
                        ],
                        [
                            'name' => 'supplier_id',
                            'label' => 'Supplier',
                            'type' => 'select',
                            'options' => $suppliers->pluck('name', 'id')->toArray()
                        ],
                        [
                            'name' => 'stock_status',
                            'label' => 'Status Stok',
                            'type' => 'select',
                            'options' => [
                                'in_stock' => 'Tersedia',
                                'out_of_stock' => 'Habis',
                                'low_stock' => 'Menipis'
                            ]
                        ],
                        [
                            'name' => 'is_active',
                            'label' => 'Status',
                            'type' => 'select',
                            'options' => [
                                '1' => 'Aktif',
                                '0' => 'Nonaktif'
                            ]
                        ],
                        [
                            'name' => 'price_min',
                            'label' => 'Harga minimum',
                            'type' => 'number',
                            'placeholder' => 'Harga minimum'
                        ],
                        [
                            'name' => 'price_max',
                            'label' => 'Harga maksimum',
                            'type' => 'number',
                            'placeholder' => 'Harga maksimum'
                        ]
                    ];
                @endphp
                
                <x-search-form 
                    placeholder="Cari nama, SKU, barcode, kategori, atau supplier..." 
                    :filters="$filters" 
                    :showFilters="true" />
                
                <div class="card mb-4">
                    <div class="card-header pb-0">
                        <div class="d-flex justify-content-between align-items-center">
                            <h6>Daftar Barang</h6>
                            <div class="btn-group" role="group">
                                <a href="{{ route('items.import.show') }}" class="btn btn-outline-primary btn-sm">
                                    <i class="fas fa-file-excel"></i> Import Excel
                                </a>
                                <a href="{{ route('items.create') }}" class="btn btn-primary btn-sm">
                                    <i class="fas fa-plus"></i> Tambah Barang
                                </a>
                            </div>
                        </div>
                    </div>
                    
                    <div class="card-body px-0 pt-0 pb-2" id="tableContainer">
                        @include('pages.items.partials.table')
                    </div>
                    
                    <div class="card-footer" id="itemsPaginationFooter">
                        @include('pages.items.partials.pagination-footer')
                    </div>
                </div>
            </div>
        </div>
        @include('layouts.footers.auth.footer')
    </div>
@endsection
