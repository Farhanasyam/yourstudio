<div class="table-responsive p-0">
    <table class="table align-items-center mb-0">
        <thead>
            <tr>
                <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">
                    Item</th>
                <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7 ps-2">
                    Category</th>
                <th class="text-center text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">
                    Stock</th>
                @if(auth()->user()->canViewCost())
                <th class="text-center text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">
                    Purchase Price</th>
                @endif
                <th class="text-center text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">
                    Selling Price</th>
                <th class="text-center text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">
                    Status</th>
                <th class="text-secondary opacity-7"></th>
            </tr>
        </thead>
        <tbody>
            @forelse($items as $item)
                <tr>
                    <td>
                        <div class="d-flex px-2 py-1">
                            <div class="icon icon-shape icon-sm me-3 bg-gradient-warning shadow text-center">
                                <i class="ni ni-box-2 text-white opacity-10"></i>
                            </div>
                            <div class="d-flex flex-column justify-content-center">
                                <h6 class="mb-0 text-sm">{{ $item->name }}</h6>
                                <p class="text-xs text-secondary mb-0">{{ $item->sku }}</p>
                            </div>
                        </div>
                    </td>
                    <td>
                        <p class="text-xs font-weight-bold mb-0">{{ $item->category->name ?? 'N/A' }}</p>
                    </td>
                    <td class="align-middle text-center text-sm">
                        @if($item->stock_quantity <= $item->minimum_stock)
                            <span class="badge badge-sm bg-gradient-danger">{{ $item->stock_quantity }} {{ $item->unit }}</span>
                        @elseif($item->stock_quantity == 0)
                            <span class="badge badge-sm bg-gradient-secondary">{{ $item->stock_quantity }} {{ $item->unit }}</span>
                        @else
                            <span class="badge badge-sm bg-gradient-success">{{ $item->stock_quantity }} {{ $item->unit }}</span>
                        @endif
                    </td>
                    @if(auth()->user()->canViewCost())
                    <td class="align-middle text-center">
                        <span class="text-secondary text-xs font-weight-bold">Rp {{ number_format($item->purchase_price, 0, ',', '.') }}</span>
                    </td>
                    @endif
                    <td class="align-middle text-center">
                        <span class="text-secondary text-xs font-weight-bold">Rp {{ number_format($item->selling_price, 0, ',', '.') }}</span>
                    </td>
                    <td class="align-middle text-center text-sm">
                        @if($item->is_active)
                            <span class="badge badge-sm bg-gradient-success">Active</span>
                        @else
                            <span class="badge badge-sm bg-gradient-secondary">Inactive</span>
                        @endif
                    </td>
                    <td class="align-middle">
                        <div class="d-flex align-items-center gap-1">
                            <a href="{{ route('items.show', $item) }}" class="btn btn-link text-info p-1 mb-0" title="View">
                                <i class="fas fa-eye text-sm"></i>
                            </a>
                            <a href="{{ route('items.edit', $item) }}" class="btn btn-link text-secondary p-1 mb-0" title="Edit">
                                <i class="fas fa-pencil-alt text-sm"></i>
                            </a>
                            <form id="delete-item-{{ $item->id }}" action="{{ route('items.destroy', $item) }}" method="POST" class="d-inline">
                                @csrf
                                @method('DELETE')
                                <button type="button" class="btn btn-link text-danger p-1 mb-0" title="Delete" onclick="deleteConfirmation('delete-item-{{ $item->id }}')">
                                    <i class="fas fa-trash text-sm"></i>
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="{{ auth()->user()->canViewCost() ? 7 : 6 }}" class="text-center py-4">
                        <div class="d-flex flex-column align-items-center">
                            <i class="ni ni-box-2 text-secondary opacity-10" style="font-size: 3rem;"></i>
                            <p class="text-secondary mt-2 mb-1">No items found</p>
                            @php $hasFilters = request()->hasAny(['category_id', 'supplier_id', 'stock_status', 'is_active', 'price_min', 'price_max']) && array_filter(request()->only(['category_id', 'supplier_id', 'stock_status', 'is_active', 'price_min', 'price_max'])); @endphp
                            @if($hasFilters)
                                <p class="text-xs text-muted mb-2">Tidak ada item yang cocok dengan filter. Coba ubah <strong>Status: All Status</strong> atau klik <strong>Clear All</strong>.</p>
                            @elseif(!request('search'))
                                <a href="{{ route('items.create') }}" class="btn btn-primary btn-sm">
                                    <i class="fas fa-plus"></i> Create First Item
                                </a>
                            @endif
                        </div>
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
