/**
 * Scan / search box that adds items as rows of a form table.
 * Used by Stok Masuk, Opname and Pindah Stok (see resources/views/components/item-lines.blade.php).
 * ItemLines.escape(text) makes text safe inside the HTML that cells() returns.
 *
 * ItemLines({
 *   items,               // ItemStock::pickerItems()
 *   lines,               // rows to start with: [{ item_id, ... }]
 *   cells(item, line, field) // <td>s between the item name and the remove button; field('quantity') = input name
 *   onAgain(row),        // the same item was scanned again (default: just go to its row)
 *   onNew(text, isBarcode, added), // ask for an unregistered item; call added(item, line) to put it in the list.
 *                        // Without it "Tambah barang baru" opens the full form in another tab.
 *   onChange(rows)       // a row was added, removed or edited; rows = [{ row, item }]
 * })
 */
window.ItemLines = function (options) {
    'use strict';

    const search = document.getElementById('itemSearch');
    const list = document.getElementById('itemResults');
    const body = document.getElementById('itemRows');
    const empty = document.getElementById('itemRowsEmpty');
    const status = document.getElementById('itemSearchStatus');
    const addLink = document.getElementById('itemAddNew');
    const esc = ItemLines.escape;
    let byId = {}, byCode = {}, items = [], results = [], active = -1, next = 0;

    function load(data) {
        items = data;
        byId = {};
        byCode = {};
        items.forEach(function (item) {
            byId[item.id] = item;
            item.codes.forEach(code => { byCode[String(code).toLowerCase()] = item; });
            item.text = (item.name + ' ' + item.codes.join(' ')).toLowerCase();
        });
    }

    // ---------- Rows ----------

    const rows = () => Array.from(body.rows).map(row => ({ row: row, item: byId[row.dataset.id] }));
    const firstInput = row => row.querySelector('input[type="number"]');

    function changed() {
        empty.classList.toggle('d-none', body.rows.length > 0);
        if (options.onChange) options.onChange(rows());
    }

    function addRow(item, line) {
        const index = next++;
        const row = document.createElement('tr');
        row.dataset.id = item.id;
        row.innerHTML = `
            <td>
                <div>
                    <input type="hidden" name="items[${index}][item_id]" value="${item.id}">
                    <span class="text-sm font-weight-bold d-block">${esc(item.name)}</span>
                    <span class="text-xs text-secondary">${esc(item.sku)}</span>
                </div>
            </td>
            ${options.cells(item, line || {}, name => `items[${index}][${name}]`)}
            <td class="text-end">
                <button type="button" class="btn btn-link text-danger p-1 mb-0 remove-line" aria-label="Hapus ${esc(item.name)} dari daftar">
                    <i class="fas fa-times" aria-hidden="true"></i>
                </button>
            </td>`;
        body.appendChild(row);
        return row;
    }

    function pick(item, line) {
        search.value = '';
        hide();
        let row = Array.from(body.rows).find(r => r.dataset.id === String(item.id));
        if (row) {
            if (options.onAgain) options.onAgain(row);
            status.textContent = item.name + ' sudah ada di daftar.';
        } else {
            row = addRow(item, line);
            status.textContent = item.name + ' ditambahkan.';
        }
        changed();
        firstInput(row).focus();
    }

    body.addEventListener('click', function (e) {
        const button = e.target.closest('.remove-line');
        if (!button) return;
        button.closest('tr').remove();
        changed();
        search.focus();
    });
    body.addEventListener('input', changed);
    body.addEventListener('focusin', function (e) {
        if (e.target.type !== 'number') return;
        e.target.dataset.before = e.target.value;
        e.target.select();
    });
    body.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter' || e.target.type !== 'number') return;
        e.preventDefault(); // Enter moves on; only the button saves the form
        // The next barcode was scanned while the cursor was still in this number field
        const typed = e.target.value;
        if (typed.length >= 8 && /^\d+$/.test(typed)) {
            e.target.value = e.target.dataset.before || '';
            changed();
            submitCode(typed);
            return;
        }
        const inputs = Array.from(e.target.closest('tr').querySelectorAll('input[type="number"]'));
        (inputs[inputs.indexOf(e.target) + 1] || search).focus();
    });

    // ---------- Search box ----------

    function hide() {
        results = [];
        active = -1;
        list.classList.add('d-none');
        search.setAttribute('aria-expanded', 'false');
        search.removeAttribute('aria-activedescendant');
    }

    function show() {
        const words = search.value.trim().toLowerCase().split(/\s+/).filter(Boolean);
        if (!words.length) { hide(); return; }
        results = items.filter(item => words.every(word => item.text.includes(word))).slice(0, 8);
        active = results.length ? 0 : -1;
        list.innerHTML = results.length
            ? results.map((item, i) => `
                <div class="item-result" role="option" id="itemResult${i}" data-index="${i}">
                    ${esc(item.name)} <span class="text-xs text-secondary d-block">${esc(item.sku)}</span>
                </div>`).join('')
            : '<div class="item-result text-secondary">Barang tidak ditemukan.</div>';
        list.classList.remove('d-none');
        search.setAttribute('aria-expanded', 'true');
        mark();
    }

    function mark() {
        list.querySelectorAll('[role="option"]').forEach((el, i) => {
            el.classList.toggle('active', i === active);
            el.setAttribute('aria-selected', i === active ? 'true' : 'false');
            if (i === active) {
                search.setAttribute('aria-activedescendant', el.id);
                el.scrollIntoView({ block: 'nearest' });
            }
        });
    }

    // An exact code (a scan) wins over the marked suggestion. Long digits are a scan too: an unknown
    // barcode must not pick some other item that happens to match.
    function submitCode(typed) {
        const item = byCode[typed.toLowerCase()] || (/^\d{8,}$/.test(typed) ? null : results[active]);
        if (item) {
            pick(item);
            return;
        }
        search.value = typed;
        hide();
        status.textContent = `"${typed}" tidak ditemukan.`;
        search.focus();
        search.select();
        if (options.onNew && /^\d{8,}$/.test(typed)) askNew(typed, true);
    }

    function askNew(text, isBarcode) {
        options.onNew(text, isBarcode, function (item, line) {
            load(items.concat([item]));
            pick(item, line);
        });
    }

    search.addEventListener('input', show);
    search.addEventListener('blur', hide);
    search.addEventListener('keydown', function (e) {
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            e.preventDefault();
            if (!results.length) return;
            active = (active + (e.key === 'ArrowDown' ? 1 : -1) + results.length) % results.length;
            mark();
        } else if (e.key === 'Escape') {
            hide();
        } else if (e.key === 'Enter') {
            e.preventDefault();
            if (search.value.trim()) submitCode(search.value.trim());
        }
    });
    list.addEventListener('mousedown', function (e) {
        e.preventDefault(); // keep the focus in the box
        const option = e.target.closest('[data-index]');
        if (option) pick(results[option.dataset.index]);
    });

    // "Tambah barang baru" opens another tab: know the new item when the user comes back.
    // Only new items are taken over: the stock shown for the others is what the user has been counting against.
    let refresh = false;
    addLink.addEventListener('click', function (e) {
        if (!options.onNew) { refresh = true; return; }
        e.preventDefault();
        const text = search.value.trim();
        askNew(text, /^\d{8,}$/.test(text));
    });
    window.addEventListener('focus', function () {
        if (!refresh) return;
        refresh = false;
        fetch(addLink.dataset.itemsUrl, { headers: { Accept: 'application/json' } })
            .then(res => res.ok ? res.json() : Promise.reject())
            .then(data => load(items.concat(data.filter(item => !byId[item.id]))))
            .catch(() => {
                refresh = true;
                status.textContent = 'Daftar barang gagal diperbarui. Periksa koneksi internet.';
            });
    });

    load(options.items);
    (options.lines || []).forEach(line => { if (byId[line.item_id]) addRow(byId[line.item_id], line); });
    changed();

    return {
        refresh: changed,
        focus: () => (body.rows.length ? firstInput(body.rows[0]) : search).focus(),
    };
};

ItemLines.escape = text => String(text ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
