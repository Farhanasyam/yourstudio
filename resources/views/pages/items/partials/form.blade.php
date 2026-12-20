{{--
    Fields of the Tambah / Edit Barang form. $item is null when adding.
    Only what every item needs is in view; the rest has a sensible default and sits in "Opsi lanjutan".
--}}
@php
    $advancedFields = ['sku', 'supplier_id', 'minimum_stock', 'unit', 'description'];
    $showAdvanced = $item || $errors->hasAny($advancedFields);
    $showCost = !$item || auth()->user()->canViewCost();
@endphp
<div class="row">
    <div class="col-md-8">
        <div class="form-group">
            <label for="name" class="form-control-label">Nama barang</label>
            <input class="form-control @error('name') is-invalid @enderror" type="text" id="name" name="name"
                   value="{{ old('name', $item?->name) }}" maxlength="255" required @unless($item) autofocus @endunless>
            @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
    </div>
    <div class="col-md-4">
        <div class="form-group">
            <label for="category_id" class="form-control-label">Kategori</label>
            <select class="form-select @error('category_id') is-invalid @enderror" id="category_id" name="category_id" required>
                <option value="">Pilih kategori</option>
                @foreach($categories as $category)
                    <option value="{{ $category->id }}" @selected(old('category_id', $item?->category_id) == $category->id)>{{ $category->name }}</option>
                @endforeach
            </select>
            @error('category_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
    </div>
</div>

<div class="row">
    {{-- Harga beli is the owner's: admins set it when adding and in Stok Masuk, but don't see it here --}}
    @if($showCost)
    <div class="col-md-4">
        <div class="form-group">
            <label for="purchase_price" class="form-control-label">Harga beli (Rp)</label>
            <input class="form-control @error('purchase_price') is-invalid @enderror" type="number" id="purchase_price" name="purchase_price"
                   value="{{ old('purchase_price', $item?->purchase_price) }}" min="0" step="0.01" inputmode="decimal" required>
            @error('purchase_price')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
    </div>
    @endif
    <div class="col-md-4">
        <div class="form-group">
            <label for="selling_price" class="form-control-label">Harga jual (Rp)</label>
            <input class="form-control @error('selling_price') is-invalid @enderror" type="number" id="selling_price" name="selling_price"
                   value="{{ old('selling_price', $item?->selling_price) }}" min="0" step="0.01" inputmode="decimal" required>
            @error('selling_price')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
    </div>
    <div class="col-md-4">
        <div class="form-group">
            <label for="stock_quantity" class="form-control-label">{{ $item ? 'Stok di toko' : 'Stok awal di toko' }}</label>
            <input class="form-control @error('stock_quantity') is-invalid @enderror" type="number" id="stock_quantity" name="stock_quantity"
                   value="{{ old('stock_quantity', $item?->stock_quantity ?? 0) }}" min="{{ min(0, $item?->stock_quantity ?? 0) }}" inputmode="numeric" required>
            @error('stock_quantity')<div class="invalid-feedback">{{ $message }}</div>@enderror
            @if($item)
                {{-- Stock when this form was opened: saving applies only the change typed here, so sales made meanwhile are kept --}}
                <input type="hidden" name="original_stock_quantity" value="{{ old('original_stock_quantity', $item->stock_quantity) }}">
                <small class="text-muted">Untuk hasil hitung fisik, pakai <a href="{{ route('stock-opname.create', ['item_id' => $item->id]) }}">Opname</a>.</small>
            @endif
        </div>
    </div>
</div>

@unless($item)
<div class="form-group">
    <label for="barcode_value" class="form-control-label">Barcode di kemasan <span class="text-muted">(opsional)</span></label>
    <input class="form-control @error('barcode_value') is-invalid @enderror" type="text" id="barcode_value" name="barcode_value"
           value="{{ old('barcode_value') }}" maxlength="100" autocomplete="off" aria-describedby="barcodeHelp">
    @error('barcode_value')<div class="invalid-feedback">{{ $message }}</div>@enderror
    <small class="text-muted" id="barcodeHelp">Scan kalau kemasannya punya barcode. Kalau dikosongkan, barcode dibuat otomatis.</small>
</div>
@endunless

<details class="mb-3" @if($showAdvanced) open @endif>
    <summary class="text-sm font-weight-bold mb-3">Opsi lanjutan (SKU, supplier, stok minimum, satuan, deskripsi)</summary>
    <div class="row">
        <div class="col-md-6">
            <div class="form-group">
                <label for="sku" class="form-control-label">SKU</label>
                <input class="form-control @error('sku') is-invalid @enderror" type="text" id="sku" name="sku"
                       value="{{ old('sku', $item?->sku) }}" maxlength="100" placeholder="{{ $item ? '' : 'Kosongkan untuk dibuat otomatis' }}" @if($item) required @endif>
                @error('sku')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
        </div>
        <div class="col-md-6">
            <div class="form-group">
                <label for="supplier_id" class="form-control-label">Supplier</label>
                <select class="form-select @error('supplier_id') is-invalid @enderror" id="supplier_id" name="supplier_id">
                    <option value="">Tidak ada</option>
                    @foreach($suppliers as $supplier)
                        <option value="{{ $supplier->id }}" @selected(old('supplier_id', $item?->supplier_id) == $supplier->id)>{{ $supplier->name }}</option>
                    @endforeach
                </select>
                @error('supplier_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
        </div>
        <div class="col-md-6">
            <div class="form-group">
                <label for="minimum_stock" class="form-control-label">Stok minimum</label>
                <input class="form-control @error('minimum_stock') is-invalid @enderror" type="number" id="minimum_stock" name="minimum_stock"
                       value="{{ old('minimum_stock', $item?->minimum_stock ?? 0) }}" min="0" inputmode="numeric" required>
                @error('minimum_stock')<div class="invalid-feedback">{{ $message }}</div>@enderror
                <small class="text-muted">Anda diberi tahu saat stok mencapai angka ini.</small>
            </div>
        </div>
        <div class="col-md-6">
            <div class="form-group">
                <label for="unit" class="form-control-label">Satuan</label>
                <input class="form-control @error('unit') is-invalid @enderror" type="text" id="unit" name="unit"
                       value="{{ old('unit', $item?->unit ?? 'pcs') }}" maxlength="50" placeholder="pcs, kg, lusin" required>
                @error('unit')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
        </div>
        <div class="col-12">
            <div class="form-group">
                <label for="description" class="form-control-label">Deskripsi</label>
                <textarea class="form-control @error('description') is-invalid @enderror" id="description" name="description" rows="3">{{ old('description', $item?->description) }}</textarea>
                @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
        </div>
    </div>
</details>

@if($item)
<div class="form-check form-switch ps-0 ms-4 mb-3">
    {{-- Unchecked checkboxes are not submitted; this makes "off" reach the server --}}
    <input type="hidden" name="is_active" value="0">
    <input class="form-check-input ms-auto" type="checkbox" id="is_active" name="is_active" value="1" @checked(old('is_active', $item->is_active))>
    <label class="form-check-label ms-2" for="is_active">Aktif (tampil dan bisa dijual di kasir)</label>
</div>
@endif
