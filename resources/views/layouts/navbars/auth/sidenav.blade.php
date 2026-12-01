@php
    $user = auth()->user();

    // One list drives the whole menu. 'active' is a route pattern so a sub-page
    // (create, edit, show) keeps its menu item marked as the current place.
    $groups = [
        [
            'label' => null,
            'show' => true,
            'links' => [
                ['route' => 'dashboard', 'active' => 'dashboard', 'icon' => 'fa-house', 'text' => 'Dashboard'],
                ['route' => 'guide.index', 'active' => 'guide.*', 'icon' => 'fa-book-open', 'text' => 'Panduan'],
            ],
        ],
        [
            'label' => 'Inventori',
            'show' => $user->canManageItems(),
            'links' => [
                ['route' => 'items.index', 'active' => 'items.*', 'icon' => 'fa-box', 'text' => 'Barang'],
                ['route' => 'categories.index', 'active' => 'categories.*', 'icon' => 'fa-tags', 'text' => 'Kategori'],
                ['route' => 'suppliers.index', 'active' => 'suppliers.*', 'icon' => 'fa-truck', 'text' => 'Supplier'],
                ['route' => 'stock-in.index', 'active' => 'stock-in.*', 'icon' => 'fa-dolly', 'text' => 'Stok Masuk'],
                ['route' => 'stock-adjustments.index', 'active' => 'stock-adjustments.*', 'icon' => 'fa-scale-balanced', 'text' => 'Penyesuaian Stok'],
                ['route' => 'stock-card.index', 'active' => 'stock-card.*', 'icon' => 'fa-clipboard-list', 'text' => 'Kartu Stok'],
                ['route' => 'stock-locations.index', 'active' => 'stock-locations.*', 'icon' => 'fa-warehouse', 'text' => 'Stok Gudang & Online'],
                ['route' => 'stock-transfers.index', 'active' => 'stock-transfers.*', 'icon' => 'fa-right-left', 'text' => 'Pindah Stok'],
                ['route' => 'shopee.index', 'active' => 'shopee.*', 'icon' => 'fa-bag-shopping', 'text' => 'Penjualan Shopee'],
            ],
        ],
        [
            'label' => 'Penjualan',
            'show' => true,
            'links' => [
                ['route' => 'kasir.index', 'active' => 'kasir.*', 'icon' => 'fa-cash-register', 'text' => 'Kasir'],
                ['route' => 'shifts.index', 'active' => 'shifts.*', 'icon' => 'fa-user-clock', 'text' => 'Shift Kasir'],
                ['route' => 'transaction-history.index', 'active' => 'transaction-history.*', 'icon' => 'fa-receipt', 'text' => 'Riwayat Transaksi'],
                ['route' => 'sales.index', 'active' => 'sales.*', 'icon' => 'fa-chart-column', 'text' => 'Rekap Penjualan'],
                ['route' => 'barcodes.index', 'active' => 'barcodes.*', 'icon' => 'fa-barcode', 'text' => 'Barcode'],
            ],
        ],
        [
            'label' => 'Laporan',
            'show' => $user->canViewReports(),
            'links' => [
                ['route' => 'reports.index', 'active' => 'reports.*', 'icon' => 'fa-file-lines', 'text' => 'Laporan'],
            ],
        ],
        [
            'label' => 'Pengaturan',
            'show' => true,
            'links' => array_values(array_filter([
                ['route' => 'profile', 'active' => 'profile', 'icon' => 'fa-user', 'text' => 'Profil Saya'],
                $user->isSuperAdmin() ? ['route' => 'user-management.index', 'active' => 'user-management.*', 'icon' => 'fa-users', 'text' => 'Manajemen User'] : null,
                $user->isSuperAdmin() ? ['route' => 'invoice-settings.index', 'active' => 'invoice-settings.*', 'icon' => 'fa-file-invoice', 'text' => 'Pengaturan Invoice'] : null,
                $user->isSuperAdmin() ? ['route' => 'audit-logs.index', 'active' => 'audit-logs.*', 'icon' => 'fa-user-shield', 'text' => 'Audit Log'] : null,
                $user->isSuperAdmin() ? ['route' => 'sql-import.index', 'active' => 'sql-import.*', 'icon' => 'fa-database', 'text' => 'Import SQL'] : null,
                ($user->isAdmin() || $user->isSuperAdmin()) ? ['route' => 'settings.index', 'active' => 'settings.*', 'icon' => 'fa-gear', 'text' => 'Pengaturan Sistem'] : null,
            ])),
        ],
    ];
@endphp
<aside class="sidenav bg-white navbar navbar-vertical navbar-expand-xs border-0 border-radius-xl my-2 fixed-start ms-4"
    id="sidenav-main" aria-label="Menu utama">
    <div class="sidenav-header">
        <button type="button" class="sidenav-close d-xl-none" id="iconSidenav" aria-label="Tutup menu">
            <i class="fas fa-xmark" aria-hidden="true"></i>
        </button>
        <a class="navbar-brand m-0" href="{{ route('dashboard') }}">
            <img src="/img/yourstudio.png" class="navbar-brand-img h-100" alt="" width="32" height="32">
            <span>YourStudio</span>
        </a>
    </div>
    <hr class="horizontal dark mt-0">
    <nav class="collapse navbar-collapse w-auto h-auto" id="sidenav-collapse-main" aria-label="Navigasi">
        <ul class="navbar-nav flex-column">
            @foreach ($groups as $group)
                @continue(!$group['show'] || empty($group['links']))
                @if ($group['label'])
                    <li class="nav-section" role="presentation">{{ $group['label'] }}</li>
                @endif
                @foreach ($group['links'] as $link)
                    @php $isActive = request()->routeIs($link['active']); @endphp
                    <li class="nav-item">
                        <a class="nav-link {{ $isActive ? 'active' : '' }}" href="{{ route($link['route']) }}" @if ($isActive) aria-current="page" @endif>
                            <span class="icon icon-shape icon-sm border-radius-md text-center me-2 d-flex align-items-center justify-content-center">
                                <i class="fas {{ $link['icon'] }} text-sm" aria-hidden="true"></i>
                            </span>
                            <span class="nav-link-text ms-1">{{ $link['text'] }}</span>
                        </a>
                    </li>
                @endforeach
            @endforeach
        </ul>
    </nav>
</aside>
