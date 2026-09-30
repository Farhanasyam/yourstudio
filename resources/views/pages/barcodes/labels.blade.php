<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cetak Label Barcode</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Inter', -apple-system, 'Segoe UI', sans-serif; background: #e3e7ec; color: #222; }

        .controls {
            position: sticky;
            top: 0;
            z-index: 10;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 10px 18px;
            padding: 12px 20px;
            background: #fff;
            border-bottom: 1px solid #dde1e6;
            box-shadow: 0 2px 6px rgba(0,0,0,.05);
        }
        .controls .title { font-weight: 700; margin-right: auto; }
        .controls .title small { display: block; font-weight: 400; color: #6c757d; font-size: 12px; }
        .controls label { font-size: 13px; display: inline-flex; align-items: center; gap: 6px; }
        .controls select, .controls input[type=number] { padding: 7px 8px; border: 1px solid #ced4da; border-radius: 6px; font: inherit; font-size: 13px; }
        .controls input[type=number] { width: 64px; }
        .custom-size { display: none; gap: 10px; flex-wrap: wrap; align-items: center; width: 100%; padding-top: 4px; }
        .custom-size.show { display: flex; }
        .btn { border: 0; border-radius: 8px; padding: 9px 16px; font: 600 13px 'Inter', sans-serif; cursor: pointer; }
        .btn-print { background: #2dce89; color: #fff; }
        .btn-print:disabled { opacity: .5; cursor: not-allowed; }
        .btn-close { background: #e9ecef; color: #344767; }
        .hint { width: 100%; font-size: 12px; color: #6c757d; }
        .hint b { color: #344767; }
        .notice { margin: 16px auto 0; max-width: 210mm; padding: 10px 14px; border-radius: 8px; background: #fff4e5; color: #8a5300; font-size: 13px; }
        .empty { text-align: center; padding: 80px 20px; color: #6c757d; }

        .preview-bar {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 14px;
            flex-wrap: wrap;
            padding: 14px 16px 0;
            font-size: 13px;
            color: #495057;
        }
        .preview-bar b { color: #222; }

        /* Preview: each page exactly the paper size (mm), zoomed on screen only */
        .preview { padding: 16px 16px 48px; display: flex; flex-direction: column; align-items: center; gap: 18px; overflow-x: auto; }
        .page-wrap { display: flex; flex-direction: column; align-items: center; gap: 4px; }
        .page-no { font-size: calc(11px / var(--zoom, 1)); color: #6c757d; }
        .page {
            width: var(--page-w);
            height: var(--page-h);
            background: #fff;
            box-shadow: 0 2px 10px rgba(0,0,0,.12);
            outline: 1px solid #c7ccd3;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            align-items: center;
            padding-top: var(--page-top);
        }
        .row {
            display: grid;
            grid-template-columns: repeat(var(--cols), var(--w));
            column-gap: var(--gap);
            height: var(--h);
            flex-shrink: 0;
        }
        .label {
            width: var(--w);
            height: var(--h);
            padding: var(--pad);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            text-align: center;
            outline: 1px dashed #d0d5db; /* cut guide, screen only */
            outline-offset: -1px;
        }
        .label .name {
            font-size: var(--name-size);
            font-weight: 700;
            line-height: 1.15;
            max-width: 100%;
            overflow: hidden;
            display: -webkit-box;
            -webkit-line-clamp: var(--name-lines);
            -webkit-box-orient: vertical;
            word-break: break-word;
            flex-shrink: 0;
        }
        .label .code { flex: 1; min-height: 0; width: 100%; display: flex; align-items: center; justify-content: center; padding: calc(var(--pad) * 0.6) 0; }
        .label .code svg { display: block; height: auto; max-width: 100%; max-height: 100%; }
        .label .code img { display: block; height: auto; max-width: 100%; max-height: 100%; }
        .label .code canvas { display: none; }
        .label .price { font-size: var(--price-size); font-weight: 700; line-height: 1.1; flex-shrink: 0; }
        body.hide-name .label .name, body.hide-price .label .price { display: none; }

        @media print {
            body { background: #fff; }
            .no-print { display: none !important; }
            .preview { padding: 0; gap: 0; display: block; overflow: visible; zoom: 1 !important; }
            .page-wrap { display: block; }
            .page { box-shadow: none; outline: none; break-after: page; page-break-after: always; }
            .page-wrap:last-child .page { break-after: auto; page-break-after: auto; }
            .label { outline: none; }
            * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        }
    </style>
    <style id="pageSize">@page { size: A4; margin: 0; }</style>
</head>
<body>
    @php $total = collect($labels)->sum('qty'); @endphp

    <div class="controls no-print">
        <div class="title">
            Cetak Label Barcode
            <small>{{ count($labels) }} barang · {{ $total }} label dipilih</small>
        </div>
        <label>Ukuran kertas
            <select id="sizeSelect"></select>
        </label>
        <label><input type="checkbox" id="fillPage" checked> <span id="fillLabel">Isi penuh baris</span></label>
        <label><input type="checkbox" id="showName" checked> Nama barang</label>
        <label><input type="checkbox" id="showPrice" checked> Harga</label>
        <button type="button" class="btn btn-print" onclick="window.print()" {{ $total ? '' : 'disabled' }}>🖨 Cetak</button>
        <button type="button" class="btn btn-close" onclick="window.close()">Tutup</button>

        <div class="custom-size" id="customSize">
            <label>Lebar label <input type="number" id="cW" min="10" max="210" step="1"> mm</label>
            <label>Tinggi label <input type="number" id="cH" min="8" max="297" step="1"> mm</label>
            <label>Kolom <input type="number" id="cCols" min="1" max="6" step="1"></label>
            <label>Jarak antar kolom <input type="number" id="cGap" min="0" max="10" step="0.5"> mm</label>
        </div>
        <div class="hint" id="printHint"></div>
    </div>

    @if($skipped)
        <div class="notice no-print">
            Tidak dicetak karena belum punya barcode: <b>{{ implode(', ', $skipped) }}</b>.
            Buat barcodenya dulu di halaman Barcode.
        </div>
    @endif

    @if($total === 0)
        <div class="empty">Tidak ada label untuk dicetak. Pilih barang di halaman Barcode.</div>
    @else
        <div class="preview-bar no-print">
            <span>Pratinjau hasil cetak: <b id="summary"></b></span>
            <label>Zoom
                <select id="zoomSelect">
                    <option value="1">100% (ukuran asli)</option>
                    <option value="1.5">150%</option>
                    <option value="2">200%</option>
                    <option value="3">300%</option>
                </select>
            </label>
        </div>
        <div class="preview" id="preview"></div>
    @endif

    <script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.5/dist/JsBarcode.all.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <script>
        const LABELS = @json($labels);

        // Label sizes. Thermal rolls: every printed "page" is one row of `cols` labels (the roll's pitch).
        // A4: rows of labels fill an A4 sheet.
        const SIZES = [
            { id: '33x19x3', name: 'Thermal 33 × 19 mm · 3 kolom', w: 33, h: 19, cols: 3, gap: 2 },
            { id: '40x30', name: 'Thermal 40 × 30 mm', w: 40, h: 30, cols: 1, gap: 0 },
            { id: '50x20', name: 'Thermal 50 × 20 mm', w: 50, h: 20, cols: 1, gap: 0 },
            { id: '50x30', name: 'Thermal 50 × 30 mm', w: 50, h: 30, cols: 1, gap: 0 },
            { id: '55x40', name: 'Thermal 55 × 40 mm', w: 55, h: 40, cols: 1, gap: 0 },
            { id: '80x80', name: 'Thermal 80 × 80 mm', w: 80, h: 80, cols: 1, gap: 0 },
            { id: '78x100', name: 'Thermal 78 × 100 mm', w: 78, h: 100, cols: 1, gap: 0 },
            { id: '100x100', name: 'Thermal 100 × 100 mm', w: 100, h: 100, cols: 1, gap: 0 },
            { id: '100x150', name: 'Thermal 100 × 150 mm', w: 100, h: 150, cols: 1, gap: 0 },
            { id: 'a4-3', name: 'Kertas A4 · 3 kolom (64 × 38 mm)', w: 64, h: 38, cols: 3, gap: 2, a4: true },
            { id: 'a4-4', name: 'Kertas A4 · 4 kolom (48 × 25 mm)', w: 48, h: 25, cols: 4, gap: 2, a4: true },
            { id: 'custom', name: 'Ukuran lain (atur sendiri)…', w: 50, h: 30, cols: 1, gap: 2 },
        ];
        const A4 = { w: 210, h: 297, top: 10, bottom: 10 };

        const $ = id => document.getElementById(id);
        function store(key, value) { try { localStorage.setItem('labels.' + key, value); } catch (e) {} }
        function stored(key, fallback) { try { const v = localStorage.getItem('labels.' + key); return v === null ? fallback : v; } catch (e) { return fallback; } }
        function num(v, min, max, fallback) { v = parseFloat(v); return isNaN(v) ? fallback : Math.min(max, Math.max(min, v)); }
        function formatRp(v) { return 'Rp ' + Math.round(v).toLocaleString('id-ID'); }

        function currentSize() {
            const preset = SIZES.find(s => s.id === $('sizeSelect').value) || SIZES[3];
            if (preset.id !== 'custom') return preset;
            return Object.assign({}, preset, {
                w: num($('cW').value, 10, 210, 50),
                h: num($('cH').value, 8, 297, 30),
                cols: Math.round(num($('cCols').value, 1, 6, 1)),
                gap: num($('cGap').value, 0, 10, 2),
            });
        }

        // Paper and text sizes for a label size. Small labels get small text, big labels are capped.
        function layout(size) {
            const small = Math.min(size.w, size.h);
            const side = size.cols > 1 ? 1 : 0;
            const rowW = size.cols * size.w + (size.cols - 1) * size.gap;
            const l = {
                pad: Math.max(0.8, Math.min(3, small * 0.05)),
                nameSize: Math.max(1.9, Math.min(7, size.h * 0.1, size.w * 0.085)),
                priceSize: Math.max(2, Math.min(8, size.h * 0.11, size.w * 0.09)),
                nameLines: size.h >= 28 ? 2 : 1,
            };
            if (size.a4) {
                l.pageW = A4.w; l.pageH = A4.h; l.top = A4.top;
                l.rowsPerPage = Math.max(1, Math.floor((A4.h - A4.top - A4.bottom) / size.h));
            } else {
                l.pageW = rowW + 2 * side; l.pageH = size.h; l.top = 0;
                l.rowsPerPage = 1;
            }
            l.perPage = l.rowsPerPage * size.cols;
            return l;
        }

        // Draw the barcode so it fills the room left for it on the label. Only the box's proportions
        // are used, so the result is the same at any zoom and when printed.
        function drawCode(box, label) {
            const rect = box.getBoundingClientRect();
            const boxW = Math.max(rect.width, 1), boxH = Math.max(rect.height, 1);
            box.innerHTML = '';
            if (label.type === 'QR') {
                const pct = Math.min(1, boxH / boxW) * 100;
                try { new QRCode(box, { text: label.value, width: 512, height: 512 }); } catch (e) { box.textContent = label.value; }
                box.querySelectorAll('img').forEach(img => { img.style.width = pct + '%'; });
                return;
            }
            const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
            box.appendChild(svg);
            const draw = (height, fontSize) => {
                const opts = { width: 2, height: height, margin: 0, fontSize: fontSize, textMargin: 1, displayValue: true };
                try { JsBarcode(svg, label.value, Object.assign({ format: label.type }, opts)); }
                catch (e) { JsBarcode(svg, label.value, Object.assign({ format: 'CODE128' }, opts)); } // e.g. bad EAN check digit
                return parseFloat(svg.getAttribute('width'));
            };
            // First pass gives the barcode's width in its own units; then choose bar height to fill the box
            const unitsW = draw(50, 16);
            const fontSize = Math.max(10, Math.round(unitsW / 11));
            let barH = boxH * unitsW / boxW - fontSize - 1;
            barH = Math.max(12, Math.min(barH, unitsW * 0.8));
            draw(Math.round(barH), fontSize);
            const w = parseFloat(svg.getAttribute('width')), h = parseFloat(svg.getAttribute('height'));
            svg.setAttribute('viewBox', `0 0 ${w} ${h}`);
            svg.removeAttribute('width');
            svg.removeAttribute('height');
            // Width as a share of the box (height follows the viewBox), capped so it also fits the height
            const fitW = Math.min(1, (boxH / boxW) * (w / h));
            svg.style.width = (fitW * 100) + '%';
        }

        function makeLabel(label) {
            const el = document.createElement('div');
            el.className = 'label';
            el.innerHTML = '<div class="name"></div><div class="code"></div><div class="price"></div>';
            el.querySelector('.name').textContent = label.name;
            el.querySelector('.price').textContent = label.price > 0 ? formatRp(label.price) : '';
            el._label = label;
            return el;
        }

        function render() {
            const preview = $('preview');
            if (!preview) return;
            const size = currentSize();
            const l = layout(size);
            const root = document.documentElement.style;
            const vars = {
                '--w': size.w + 'mm', '--h': size.h + 'mm', '--cols': size.cols, '--gap': size.gap + 'mm',
                '--pad': l.pad + 'mm', '--name-size': l.nameSize + 'mm', '--price-size': l.priceSize + 'mm',
                '--name-lines': l.nameLines, '--page-w': l.pageW + 'mm', '--page-h': l.pageH + 'mm', '--page-top': l.top + 'mm',
            };
            Object.entries(vars).forEach(([k, v]) => root.setProperty(k, v));
            document.body.classList.toggle('hide-name', !$('showName').checked);
            document.body.classList.toggle('hide-price', !$('showPrice').checked);
            $('fillLabel').textContent = size.a4 ? 'Isi penuh halaman' : 'Isi penuh baris';
            $('pageSize').textContent = `@page { size: ${size.a4 ? 'A4' : l.pageW + 'mm ' + l.pageH + 'mm'}; margin: 0; }`;
            $('printHint').innerHTML = size.a4
                ? 'Di jendela cetak: kertas <b>A4</b>, margin <b>None</b>, skala <b>100%</b>.'
                : `Di jendela cetak: pilih printer thermal, ukuran kertas <b>${l.pageW} × ${l.pageH} mm</b> (sama dengan roll label), margin <b>None</b>, skala <b>100%</b>.`;

            // Every label to print, then fill the last row/page with copies of the last one if asked
            const all = [];
            LABELS.forEach(label => { for (let i = 0; i < label.qty; i++) all.push(label); });
            const chosen = all.length;
            if ($('fillPage').checked && all.length) {
                const unit = size.a4 ? l.perPage : size.cols;
                while (all.length % unit !== 0) all.push(all[all.length - 1]);
            }

            // Pages
            preview.innerHTML = '';
            const pages = Math.ceil(all.length / l.perPage);
            for (let p = 0; p < pages; p++) {
                const wrap = document.createElement('div');
                wrap.className = 'page-wrap';
                wrap.innerHTML = `<div class="page-no no-print">${size.a4 ? 'Halaman' : 'Label'} ${p + 1} dari ${pages}</div><div class="page"></div>`;
                const page = wrap.querySelector('.page');
                const onPage = all.slice(p * l.perPage, (p + 1) * l.perPage);
                for (let r = 0; r < onPage.length; r += size.cols) {
                    const row = document.createElement('div');
                    row.className = 'row';
                    onPage.slice(r, r + size.cols).forEach(label => row.appendChild(makeLabel(label)));
                    page.appendChild(row);
                }
                preview.appendChild(wrap);
            }

            // Draw each item's barcode once at this size, then copy it to its other labels
            const drawn = new Map();
            preview.querySelectorAll('.label').forEach(el => {
                const box = el.querySelector('.code');
                const key = el._label.value;
                if (!drawn.has(key)) { drawCode(box, el._label); drawn.set(key, box.innerHTML); }
                else box.innerHTML = drawn.get(key);
            });

            const extra = all.length - chosen;
            $('summary').textContent = `${pages} ${size.a4 ? 'halaman A4' : 'lembar label'} · ${all.length} label`
                + (extra > 0 ? ` (${chosen} dipilih + ${extra} tambahan untuk memenuhi ${size.a4 ? 'halaman' : 'baris'})` : '');

            store('size', size.id);
            store('fill', $('fillPage').checked ? '1' : '0');
            store('name', $('showName').checked ? '1' : '0');
            store('price', $('showPrice').checked ? '1' : '0');
            if (size.id === 'custom') store('custom', JSON.stringify({ w: size.w, h: size.h, cols: size.cols, gap: size.gap }));
        }

        function applyZoom(auto) {
            const preview = $('preview');
            if (!preview) return;
            if (auto) {
                // Small thermal labels are hard to see at real size: start zoomed in
                const size = currentSize();
                const pageW = layout(size).pageW;
                $('zoomSelect').value = size.a4 ? '1' : pageW <= 60 ? '3' : pageW <= 110 ? '2' : '1.5';
            }
            preview.style.zoom = $('zoomSelect').value;
            document.documentElement.style.setProperty('--zoom', $('zoomSelect').value); // keeps page numbers readable
        }

        // Controls
        SIZES.forEach(s => $('sizeSelect').add(new Option(s.name, s.id)));
        // ?size=40x30 in the address picks a size (e.g. a bookmark per printer); otherwise the last one used
        const savedSize = new URLSearchParams(location.search).get('size') || stored('size', '50x30');
        $('sizeSelect').value = SIZES.some(s => s.id === savedSize) ? savedSize : '50x30';
        let custom = {};
        try { custom = JSON.parse(stored('custom', '{}')) || {}; } catch (e) {}
        $('cW').value = custom.w || 50;
        $('cH').value = custom.h || 30;
        $('cCols').value = custom.cols || 1;
        $('cGap').value = custom.gap ?? 2;
        $('fillPage').checked = stored('fill', '1') === '1';
        $('showName').checked = stored('name', '1') === '1';
        $('showPrice').checked = stored('price', '1') === '1';

        function onSizeChange() {
            $('customSize').classList.toggle('show', $('sizeSelect').value === 'custom');
            render();
            applyZoom(true);
        }
        $('sizeSelect').addEventListener('change', onSizeChange);
        ['fillPage', 'showName', 'showPrice'].forEach(id => $(id).addEventListener('change', render));
        ['cW', 'cH', 'cCols', 'cGap'].forEach(id => $(id).addEventListener('input', () => { render(); applyZoom(true); }));
        if ($('zoomSelect')) $('zoomSelect').addEventListener('change', () => applyZoom(false));

        // Barcodes are measured on screen, so wait for the web font before the first draw
        (document.fonts ? document.fonts.ready : Promise.resolve()).then(onSizeChange);
    </script>
</body>
</html>
