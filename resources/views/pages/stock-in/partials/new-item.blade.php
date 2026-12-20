{{-- "Barang baru" without leaving Stok Masuk: opened by an unknown barcode or the link next to the scan box.
     Outside the stock-in form, because forms can't be nested. The stock comes from the stock-in itself. --}}
<div class="modal fade" id="newItemModal" tabindex="-1" aria-labelledby="newItemTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="newItemForm" novalidate>
            <div class="modal-header">
                <h6 class="modal-title" id="newItemTitle">Barang baru</h6>
                <button type="button" class="btn-close text-dark" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-danger text-white text-sm d-none" role="alert" id="newItemError"></div>
                <div class="form-group">
                    <label for="newItemName" class="form-control-label">Nama barang</label>
                    <input type="text" class="form-control" id="newItemName" name="name" maxlength="255" required autocomplete="off">
                </div>
                <div class="form-group">
                    <label for="newItemCategory" class="form-control-label">Kategori</label>
                    <select class="form-select" id="newItemCategory" name="category_id" required>
                        <option value="">Pilih kategori</option>
                        @foreach($categories as $category)
                            <option value="{{ $category->id }}">{{ $category->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="row">
                    <div class="col-6">
                        <div class="form-group">
                            <label for="newItemCost" class="form-control-label">Harga beli (Rp)</label>
                            <input type="number" class="form-control" id="newItemCost" name="purchase_price" min="0" step="0.01" inputmode="decimal" required>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="form-group">
                            <label for="newItemPrice" class="form-control-label">Harga jual (Rp)</label>
                            <input type="number" class="form-control" id="newItemPrice" name="selling_price" min="0" step="0.01" inputmode="decimal" required>
                        </div>
                    </div>
                </div>
                <div class="form-group mb-0">
                    <label for="newItemBarcode" class="form-control-label">Barcode di kemasan <span class="text-muted">(opsional)</span></label>
                    <input type="text" class="form-control" id="newItemBarcode" name="barcode_value" maxlength="100" autocomplete="off" aria-describedby="newItemBarcodeHelp">
                    <small class="text-muted" id="newItemBarcodeHelp">Kalau dikosongkan, barcode dibuat otomatis.</small>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary mb-0" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary mb-0" id="newItemSave">Simpan &amp; Masukkan</button>
            </div>
        </form>
    </div>
</div>
<script>
    // newItem(text, isBarcode, added): ask for the new item; added(item, purchasePrice) runs once it is saved
    window.newItem = (function () {
        const el = document.getElementById('newItemModal');
        const form = document.getElementById('newItemForm');
        const error = document.getElementById('newItemError');
        const save = document.getElementById('newItemSave');
        let added = null, saved = null;

        function fail(message, field) {
            error.textContent = message;
            error.classList.remove('d-none');
            (field || form.elements.name).focus();
        }

        el.addEventListener('shown.bs.modal', () => form.elements.name.focus());
        // After closing, so the focus goes to the new row and not back into the dialog
        el.addEventListener('hidden.bs.modal', function () {
            if (saved) added(saved, form.elements.purchase_price.value);
            else document.getElementById('itemSearch').focus();
        });

        // Enter goes to the next field, also when it comes from the scanner; on the last price it saves
        form.addEventListener('keydown', function (e) {
            if (e.key !== 'Enter' || e.target.tagName === 'BUTTON' || e.target === form.elements.selling_price) return;
            e.preventDefault();
            const fields = ['name', 'category_id', 'purchase_price', 'selling_price'].map(name => form.elements[name]);
            (fields[fields.indexOf(e.target) + 1] || save).focus();
        });

        form.addEventListener('submit', function (e) {
            e.preventDefault();
            if (save.disabled) return;
            const missing = Array.from(form.elements).find(field => field.willValidate && !field.checkValidity());
            if (missing) {
                fail(`${missing.labels[0].textContent.trim()}: ${missing.value ? 'isinya belum benar' : 'wajib diisi'}.`, missing);
                return;
            }
            save.disabled = true;
            const data = Object.assign(Object.fromEntries(new FormData(form)), { stock_quantity: 0 });
            fetch(@json(route('items.store')), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                body: JSON.stringify(data),
            }).then(res => res.json().then(function (body) {
                if (res.status === 422) {
                    const name = Object.keys(body.errors)[0];
                    fail(body.errors[name][0], form.elements[name]);
                } else if (!res.ok) {
                    fail(res.status === 419 || res.status === 401 ? 'Sesi login berakhir. Login lagi di tab lain, lalu coba simpan.' : 'Barang gagal disimpan. Coba lagi.');
                } else {
                    saved = body.item;
                    bootstrap.Modal.getOrCreateInstance(el).hide();
                }
            })).catch(() => fail('Barang gagal disimpan. Periksa koneksi internet, lalu coba lagi.'))
                .finally(() => { save.disabled = false; });
        });

        return function (text, isBarcode, whenAdded) {
            added = whenAdded;
            saved = null;
            const category = form.elements.category_id.value; // new items often come in the same category
            form.reset();
            form.elements.category_id.value = category;
            form.elements.name.value = isBarcode ? '' : text;
            form.elements.barcode_value.value = isBarcode ? text : '';
            document.getElementById('newItemTitle').textContent = isBarcode ? `Barcode ${text} belum terdaftar` : 'Barang baru';
            error.classList.add('d-none');
            bootstrap.Modal.getOrCreateInstance(el).show();
        };
    })();
</script>
