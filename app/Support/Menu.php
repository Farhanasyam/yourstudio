<?php

namespace App\Support;

use App\Models\User;

/**
 * The sidebar menu and the tabs shown on top of pages that belong together.
 * 'active' holds route patterns, so a sub-page (create, edit, show) keeps its place marked.
 * A link with 'tabs' is one menu item for several pages; the first tab the user may open is its target.
 */
class Menu
{
    /** @return array<int, array{label: ?string, links: array}> */
    public static function groups(User $user): array
    {
        $admin = $user->canManageItems();
        $super = $user->isSuperAdmin();

        $groups = [
            ['label' => null, 'links' => [
                self::link('Dashboard', 'fa-house', 'dashboard', ['dashboard']),
            ]],
            ['label' => 'Penjualan', 'links' => [
                self::link('Kasir', 'fa-cash-register', 'kasir.index', ['kasir.*']),
                self::link('Shift Kasir', 'fa-user-clock', 'shifts.index', ['shifts.*']),
                self::section('Riwayat Transaksi', 'fa-receipt', [
                    self::link('Daftar Transaksi', null, 'transaction-history.index', ['transaction-history.*']),
                    self::link('Ringkasan', null, 'sales.index', ['sales.*']),
                ]),
                $admin ? self::link('Penjualan Shopee', 'fa-bag-shopping', 'shopee.index', ['shopee.*']) : null,
            ]],
            ['label' => 'Barang & Stok', 'links' => [
                $admin ? self::section('Barang', 'fa-box', [
                    self::link('Daftar Barang', null, 'items.index', ['items.*']),
                    self::link('Kategori', null, 'categories.index', ['categories.*']),
                    self::link('Supplier', null, 'suppliers.index', ['suppliers.*']),
                ]) : null,
                $admin ? self::link('Stok Masuk', 'fa-dolly', 'stock-in.index', ['stock-in.*']) : null,
                $admin ? self::section('Stok', 'fa-warehouse', [
                    self::link('Stok per Lokasi', null, 'stock-locations.index', ['stock-locations.index']),
                    self::link('Opname & Penyesuaian', null, 'stock-opname.create', ['stock-opname.*', 'stock-adjustments.*']),
                    self::link('Pindah Stok', null, 'stock-transfers.create', ['stock-transfers.*']),
                    self::link('Riwayat Stok', null, 'stock-card.index', ['stock-card.*', 'stock-locations.movements']),
                ]) : null,
                self::link('Barcode', 'fa-barcode', 'barcodes.index', ['barcodes.*']),
            ]],
            ['label' => 'Pengelolaan', 'links' => [
                $user->canViewReports() ? self::link('Laporan', 'fa-file-lines', 'reports.index', ['reports.*']) : null,
                $super ? self::link('Manajemen User', 'fa-users', 'user-management.index', ['user-management.*']) : null,
                $admin ? self::section('Pengaturan', 'fa-gear', [
                    self::link('Toko & Kasir', null, 'settings.index', ['settings.*']),
                    $super ? self::link('Invoice', null, 'invoice-settings.index', ['invoice-settings.*']) : null,
                    $super ? self::link('Audit Log', null, 'audit-logs.index', ['audit-logs.*']) : null,
                    $super ? self::link('Import SQL', null, 'sql-import.index', ['sql-import.*']) : null,
                ]) : null,
            ]],
        ];

        return collect($groups)
            ->map(fn ($group) => ['label' => $group['label'], 'links' => array_values(array_filter($group['links']))])
            ->filter(fn ($group) => $group['links'])
            ->values()->all();
    }

    /** Tabs of the section the current page is in; empty when it stands alone. */
    public static function currentTabs(User $user): array
    {
        foreach (self::groups($user) as $group) {
            foreach ($group['links'] as $link) {
                if (count($link['tabs']) > 1 && request()->routeIs($link['active'])) {
                    return $link['tabs'];
                }
            }
        }

        return [];
    }

    private static function link(string $text, ?string $icon, string $route, array $active): array
    {
        return ['text' => $text, 'icon' => $icon, 'route' => $route, 'active' => $active, 'tabs' => []];
    }

    private static function section(string $text, string $icon, array $tabs): array
    {
        $tabs = array_values(array_filter($tabs));

        return ['tabs' => $tabs] + self::link($text, $icon, $tabs[0]['route'], array_merge(...array_column($tabs, 'active')));
    }
}
