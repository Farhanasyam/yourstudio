<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cetak Label Barcode</title>
    <link href="https://fonts.googleapis.com/css2?family=Fredoka:wght@500;600;700&family=Inter:wght@400;600;700;800&family=Roboto+Mono:wght@500&display=swap" rel="stylesheet">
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
        /* Theme colours: black on a thermal printer, cheerful colours on a colour printer */
        :root { --ink: #000; --c1: #000; --c2: #000; --c3: #000; --c4: #000; --face: #fff; }
        body.colour { --ink: #2d2a4a; --c1: #ff4f8b; --c2: #ffbf1f; --c3: #1fb3a3; --c4: #7b5cff; --face: #ffbf1f; }

        .label {
            position: relative;
            width: var(--w);
            height: var(--h);
            padding: var(--inset);
            display: flex;
            overflow: hidden;
            text-align: center;
            color: #000;
            background: #fff;
            font-family: 'Fredoka', 'Inter', sans-serif;
            outline: 1px dashed #d0d5db; /* cut guide, screen only */
            outline-offset: -1px;
        }
        /* Frame, sparkles and confetti: one SVG in mm, behind the content */
        .label .deco { position: absolute; inset: 0; width: 100%; height: 100%; pointer-events: none; overflow: visible; }
        .label .card {
            position: relative;
            flex: 1;
            min-width: 0;
            min-height: 0;
            display: flex;
            flex-direction: column;
            align-items: stretch;
            justify-content: space-between;
            gap: var(--gap-in);
        }
        .label .brand {
            flex-shrink: 0;
            align-self: center;
            max-width: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: var(--brand-size);
            font-weight: 600;
            line-height: 1;
            letter-spacing: 0.12em;
            text-transform: uppercase;
            white-space: nowrap;
        }
        .label .brand span { overflow: hidden; text-overflow: ellipsis; }
        .label .head { display: flex; align-items: center; justify-content: center; gap: var(--gap-in); flex-shrink: 0; min-width: 0; }
        .label .name {
            font-size: var(--name-size);
            font-weight: 600;
            line-height: 1.1;
            max-width: 100%;
            overflow: hidden;
            display: -webkit-box;
            -webkit-line-clamp: var(--name-lines);
            -webkit-box-orient: vertical;
            word-break: break-word;
            color: var(--ink);
        }
        .label .code { flex: 1; min-height: 0; width: 100%; display: flex; align-items: center; justify-content: center; }
        .label .code svg { display: block; flex-shrink: 0; }
        .label .code img { display: block; flex-shrink: 0; }
        .label .code canvas { display: none; }
        .label .price-row { flex-shrink: 0; display: flex; align-items: center; justify-content: center; gap: 0.35em; font-size: var(--price-size); }
        .label .price {
            flex-shrink: 0;
            font-size: var(--price-size);
            font-weight: 700;
            line-height: 1;
            white-space: nowrap;
        }
        .label .price .cur { font-size: 0.62em; font-weight: 600; margin-right: 0.15em; }

        /* ---------- Ceria: scalloped frame, ribbon banner, price tag with a hole ---------- */
        body.style-ceria .label .brand {
            background: var(--c4);
            color: #fff;
            padding: 0.32em 1.25em 0.28em;
            clip-path: polygon(0 0, 100% 0, calc(100% - 0.6em) 50%, 100% 100%, 0 100%, 0.6em 50%);
        }
        body.style-ceria .label .price {
            position: relative;
            background: var(--c1);
            color: #fff;
            padding: 0.2em 0.5em 0.18em 1.05em;
            border-radius: 0 0.28em 0.28em 0;
            clip-path: polygon(0.55em 0, 100% 0, 100% 100%, 0.55em 100%, 0 50%);
        }
        body.style-ceria .label .price::before {
            content: '';
            position: absolute;
            left: 0.42em;
            top: 50%;
            width: 0.24em;
            height: 0.24em;
            margin-top: -0.12em;
            border-radius: 50%;
            background: #fff;
        }

        /* ---------- Permen: candy-stripe header, stitched frame, hearts around the price ---------- */
        body.style-permen .label .brand {
            align-self: stretch;
            padding: 0.32em 0.4em;
            border-radius: 0.5em;
            background: repeating-linear-gradient(-45deg, var(--c1) 0 0.42mm, #fff 0.42mm 1.15mm);
        }
        body.style-permen .label .brand span {
            background: #fff;
            color: var(--ink);
            border: var(--line) solid var(--ink);
            border-radius: 99px;
            padding: 0.2em 0.85em 0.16em;
        }
        body.style-permen .label .brand.bar { padding: 0; height: var(--bar-h); }
        body.style-permen .label .price {
            background: var(--ink);
            color: #fff;
            border-radius: 99px;
            padding: 0.2em 0.6em 0.16em;
        }
        body.style-permen .label .price-row::before,
        body.style-permen .label .price-row::after { content: '\2665'; color: var(--c1); font-size: 0.75em; }

        /* ---------- Konfeti: confetti border, smiley banner, wavy-underlined price ---------- */
        body.style-konfeti .label .brand { gap: 0.4em; color: var(--ink); }
        body.style-konfeti .label .brand svg { width: 1.15em; height: 1.15em; flex-shrink: 0; }
        body.style-konfeti .label .price {
            color: var(--ink);
            text-decoration: underline wavy var(--c1);
            text-decoration-thickness: 0.07em;
            text-underline-offset: 0.16em;
            text-decoration-skip-ink: none;
            padding-bottom: 0.18em;
        }

        /* ---------- Minimal: no decoration ---------- */
        body.style-minimal .label { font-family: 'Inter', sans-serif; }
        body.style-minimal .label .name { font-weight: 700; }
        body.style-minimal .label .price { background: #000; color: #fff; border-radius: 0.3em; padding: 0.16em 0.5em; font-weight: 800; }

        /* Short, wide labels: name and price share the top row so the barcode gets the height */
        .label.compact .head { justify-content: space-between; }
        .label.compact .name { flex: 1; min-width: 0; text-align: left; }
        body.hide-name .label.compact .head { justify-content: center; }
        body.hide-name .label .name, body.hide-price .label .price, body.hide-price .label .price-row { display: none; }
        body.hide-name .label:not(.compact) .head, body.hide-name.hide-price .label .head { display: none; }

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
        <label>Gaya
            <select id="styleSelect">
                <option value="ceria">🎀 Ceria (pita &amp; label harga)</option>
                <option value="permen">🍬 Permen (garis permen &amp; hati)</option>
                <option value="konfeti">🎉 Konfeti (taburan konfeti)</option>
                <option value="minimal">Minimal (tanpa hiasan)</option>
            </select>
        </label>
        <label title="Untuk printer warna. Printer thermal hanya bisa hitam, jadi biarkan mati."><input type="checkbox" id="colour"> Berwarna</label>
        <label><input type="checkbox" id="fillPage" checked> <span id="fillLabel">Isi penuh baris</span></label>
        <label title="Muncul di label yang tingginya minimal 25 mm"><input type="checkbox" id="showBrand" checked> Nama toko</label>
        <label><input type="checkbox" id="showName" checked> Nama barang</label>
        <label><input type="checkbox" id="showPrice" checked> Harga</label>
        <label>Printer
            <select id="dpiSelect">
                <option value="203">203 dpi (umum)</option>
                <option value="300">300 dpi</option>
            </select>
        </label>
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
        const STORE_NAME = @json($storeName);
        const STYLES = ['ceria', 'permen', 'konfeti', 'minimal'];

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
        function layout(size, style) {
            const small = Math.min(size.w, size.h);
            const side = size.cols > 1 ? 1 : 0;
            const rowW = size.cols * size.w + (size.cols - 1) * size.gap;
            const clamp = (v, min, max) => Math.max(min, Math.min(max, v));
            const compact = size.h < 24 && size.w >= 45;
            const pad = clamp(small * 0.06, 0.9, 3.5);
            // Decoration geometry (mm): f = margin outside the frame, r = scallop bump, b = confetti band
            const f = clamp(small * 0.025, 0.4, 1.5);
            const r = clamp(small * 0.03, 0.55, 2);
            const b = clamp(small * 0.1, 1.6, 7);
            const room = clamp(small * 0.035, 0.6, 2.5); // space between the decoration and the content
            const stitch = small >= 25; // inner stitched line, only where there is room
            const l = {
                compact,
                pad, f, r, b, stitch,
                inset: {
                    ceria: f + r + (stitch ? 0.9 : 0) + room,
                    permen: f + (stitch ? 0.8 : 0) + room + 0.2,
                    konfeti: f + b + room * 0.8,
                }[style] ?? pad,
                radius: clamp(small * 0.1, 1, 4),
                line: size.h >= 60 ? 0.35 : 0.25,
                barH: clamp(size.h * 0.07, 1, 3),
                brand: !compact && size.h >= 25 && size.w >= 30,
                brandSize: clamp(Math.min(size.h * 0.055, size.w * 0.045), 1.4, 3.2),
                gapIn: clamp(small * 0.04, 0.4, 2.5),
                nameSize: compact ? clamp(size.h * 0.12, 1.9, 3) : clamp(Math.min(size.h * 0.1, size.w * 0.08), 1.9, 6),
                priceSize: compact ? clamp(size.h * 0.13, 2.1, 3.4) : clamp(Math.min(size.h * 0.12, size.w * 0.095), 2.1, 8),
                nameLines: compact ? 1 : size.h >= 60 ? 3 : size.h >= 28 ? 2 : 1,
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

        // Draw the barcode in the room left for it on the label, sized in mm. Every bar is a whole
        // number of printer dots wide, so a thermal printer prints sharp, even bars that scan easily.
        function drawCode(box, label, size, dpi) {
            // Box size in mm, from its share of the label (works at any zoom)
            const labelRect = box.closest('.label').getBoundingClientRect();
            const rect = box.getBoundingClientRect();
            const mmPerPx = size.w / Math.max(labelRect.width, 1);
            const boxW = Math.max(rect.width * mmPerPx, 1), boxH = Math.max(rect.height * mmPerPx, 1);
            box.innerHTML = '';

            if (label.type === 'QR') {
                const side = Math.min(boxW, boxH);
                try { new QRCode(box, { text: label.value, width: 512, height: 512, correctLevel: QRCode.CorrectLevel.M }); } catch (e) { box.textContent = label.value; }
                box.querySelectorAll('img').forEach(img => { img.style.width = side + 'mm'; img.style.height = side + 'mm'; });
                return;
            }

            const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
            box.appendChild(svg);
            // Units: one unit = one module (the narrowest bar)
            const draw = (height, fontSize, textMargin) => {
                const opts = {
                    width: 1, height: height, margin: 0, fontSize: fontSize, textMargin: textMargin, displayValue: true,
                    font: '"Roboto Mono", "Consolas", monospace', fontOptions: '500', background: 'transparent', lineColor: '#000',
                };
                try { JsBarcode(svg, label.value, Object.assign({ format: label.type }, opts)); }
                catch (e) { JsBarcode(svg, label.value, Object.assign({ format: 'CODE128' }, opts)); } // e.g. bad EAN check digit
                return parseFloat(svg.getAttribute('width'));
            };
            const unitsW = draw(10, 10, 1);

            // Module width: as many whole dots as fit (max 0.5 mm); if even one dot is too wide, just fit the box
            const dot = 25.4 / dpi;
            const dots = Math.min(Math.floor(boxW / (unitsW * dot)), Math.max(1, Math.round(0.5 / dot)));
            const mod = dots >= 1 ? dots * dot : boxW / unitsW;

            const digitMm = Math.max(1.5, Math.min(3.2, boxH * 0.22));
            const gapMm = Math.max(0.2, digitMm * 0.12);
            let barMm = boxH - digitMm - gapMm;
            barMm = Math.max(3, Math.min(barMm, unitsW * mod * 0.6, 25));
            draw(barMm / mod, digitMm / mod, gapMm / mod);

            const w = parseFloat(svg.getAttribute('width')), h = parseFloat(svg.getAttribute('height'));
            svg.setAttribute('viewBox', `0 0 ${w} ${h}`);
            svg.setAttribute('shape-rendering', 'crispEdges');
            svg.removeAttribute('width');
            svg.removeAttribute('height');
            // Too tall for a very short label: shrink to fit (bars lose their whole-dot widths, but it fits)
            const fit = Math.min(1, boxH / (h * mod));
            svg.style.width = (w * mod * fit) + 'mm';
            svg.style.height = (h * mod * fit) + 'mm';
        }

        function priceHtml(price) {
            const n = Math.round(price).toLocaleString('id-ID');
            return `<span class="cur">Rp</span>${n}`;
        }

        // ---------- Decorations: one SVG per label, in mm (viewBox = label size) ----------
        const f2 = v => +v.toFixed(3);
        // Four-point sparkle
        function sparkle(cx, cy, s) {
            return `M${f2(cx)} ${f2(cy - s)}Q${f2(cx)} ${f2(cy)} ${f2(cx + s)} ${f2(cy)}Q${f2(cx)} ${f2(cy)} ${f2(cx)} ${f2(cy + s)}`
                + `Q${f2(cx)} ${f2(cy)} ${f2(cx - s)} ${f2(cy)}Q${f2(cx)} ${f2(cy)} ${f2(cx)} ${f2(cy - s)}Z`;
        }
        // Sparkle sitting on the frame: a white halo cuts the frame line behind it
        function frameSparkle(cx, cy, s, line, fill) {
            const d = sparkle(cx, cy, s);
            return `<path d="${d}" fill="#fff" stroke="#fff" stroke-width="${f2(line * 4)}" stroke-linejoin="round"/>`
                + `<path d="${d}" style="fill:var(${fill});stroke:var(--ink)" stroke-width="${f2(line * 0.6)}" stroke-linejoin="round"/>`;
        }
        function roundRect(x, y, w, h, rad, attrs) {
            return `<rect x="${f2(x)}" y="${f2(y)}" width="${f2(w)}" height="${f2(h)}" rx="${f2(rad)}" ${attrs}/>`;
        }
        // Rectangle whose edges are rows of half circles bulging outwards (a cookie / stamp edge)
        function scallopPath(x0, y0, x1, y1, bump) {
            const nx = Math.max(2, Math.round((x1 - x0) / (bump * 2)));
            const ny = Math.max(2, Math.round((y1 - y0) / (bump * 2)));
            const sx = (x1 - x0) / nx, sy = (y1 - y0) / ny;
            const arc = (dx, dy, rad) => `a${f2(rad)} ${f2(rad)} 0 0 1 ${f2(dx)} ${f2(dy)}`;
            let d = `M${f2(x0)} ${f2(y0)}`;
            for (let i = 0; i < nx; i++) d += arc(sx, 0, sx / 2);
            for (let i = 0; i < ny; i++) d += arc(0, sy, sy / 2);
            for (let i = 0; i < nx; i++) d += arc(-sx, 0, sx / 2);
            for (let i = 0; i < ny; i++) d += arc(0, -sy, sy / 2);
            return d + 'Z';
        }
        // Same confetti on every label of a size (seeded), so a sheet looks tidy
        function seeded(seed) {
            return () => { seed |= 0; seed = seed + 0x6D2B79F5 | 0; let t = Math.imul(seed ^ seed >>> 15, 1 | seed); t = t + Math.imul(t ^ t >>> 7, 61 | t) ^ t; return ((t ^ t >>> 14) >>> 0) / 4294967296; };
        }
        function confetti(W, H, l) {
            const rnd = seeded(Math.round(W * 31 + H * 17));
            const mid = l.f + l.b / 2;
            const x0 = mid, y0 = mid, x1 = W - mid, y1 = H - mid;
            const sides = [x1 - x0, y1 - y0, x1 - x0, y1 - y0];
            const per = sides.reduce((a, v) => a + v, 0);
            const n = Math.max(8, Math.floor(per / (l.b * 1.15)));
            const colours = ['--c1', '--c2', '--c3', '--c4'];
            let out = '';
            for (let i = 0; i < n; i++) {
                // A point along the band, jittered across it
                let t = ((i + 0.2 + rnd() * 0.6) / n) * per, side = 0;
                while (t > sides[side]) { t -= sides[side]; side++; }
                const j = (rnd() - 0.5) * l.b * 0.35;
                const [x, y] = [[x0 + t, y0 + j], [x1 + j, y0 + t], [x1 - t, y1 + j], [x0 + j, y1 - t]][side];
                const s = l.b * (0.3 + rnd() * 0.18);
                const c = colours[i % 4];
                const rot = Math.round(rnd() * 360);
                const g = `transform="translate(${f2(x)} ${f2(y)}) rotate(${rot})"`;
                switch (i % 5) {
                    case 0: out += `<circle ${g} r="${f2(s * 0.42)}" style="fill:var(${c})"/>`; break;
                    case 1: out += `<path ${g} d="M0 ${f2(-s * 0.55)}L${f2(s * 0.5)} ${f2(s * 0.35)}L${f2(-s * 0.5)} ${f2(s * 0.35)}Z" style="fill:var(${c})"/>`; break;
                    case 2: out += `<path d="${sparkle(x, y, s * 0.6)}" style="fill:var(${c})"/>`; break;
                    case 3: out += `<path ${g} d="M${f2(-s * 0.6)} 0q${f2(s * 0.3)} ${f2(-s * 0.45)} ${f2(s * 0.6)} 0t${f2(s * 0.6)} 0" fill="none" style="stroke:var(${c})" stroke-width="${f2(Math.max(l.line, s * 0.18))}" stroke-linecap="round"/>`; break;
                    default: out += `<rect ${g} x="${f2(-s * 0.45)}" y="${f2(-s * 0.18)}" width="${f2(s * 0.9)}" height="${f2(s * 0.36)}" rx="${f2(s * 0.1)}" style="fill:var(${c})"/>`;
                }
            }
            return out;
        }
        function decoSvg(style, W, H, l) {
            let inner = '';
            const ln = l.line;
            if (style === 'ceria') {
                const o = l.f + l.r; // the frame's base line; bumps reach out to f
                inner += `<path d="${scallopPath(o, o, W - o, H - o, l.r)}" fill="none" style="stroke:var(--c3)" stroke-width="${f2(ln * 1.3)}" stroke-linejoin="round"/>`;
                if (l.stitch) inner += roundRect(o + 0.9, o + 0.9, W - 2 * o - 1.8, H - 2 * o - 1.8, l.radius * 0.6, `fill="none" style="stroke:var(--ink)" stroke-width="${f2(ln * 0.7)}" stroke-dasharray="0.9 0.6"`);
                // Big sparkle on two corners, a small one beside it; kept inside the label's edge
                const s = Math.min(Math.max(1.1, Math.min(4.5, Math.min(W, H) * 0.075)), (o - 0.2) / 0.4);
                const k = s * 0.6;
                inner += frameSparkle(W - o - k, o + k, s, ln, '--c2');
                inner += frameSparkle(W - o - k - s * 1.5, o + s * 0.05, s * 0.45, ln, '--c1');
                inner += frameSparkle(o + k, H - o - k, s, ln, '--c2');
                inner += frameSparkle(o + k + s * 1.5, H - o - s * 0.05, s * 0.45, ln, '--c4');
            } else if (style === 'permen') {
                inner += roundRect(l.f, l.f, W - 2 * l.f, H - 2 * l.f, l.radius, `fill="none" style="stroke:var(--c1)" stroke-width="${f2(ln * 1.5)}"`);
                if (l.stitch) inner += roundRect(l.f + 0.8, l.f + 0.8, W - 2 * l.f - 1.6, H - 2 * l.f - 1.6, Math.max(0.3, l.radius - 0.6), `fill="none" style="stroke:var(--ink)" stroke-width="${f2(ln * 0.7)}" stroke-dasharray="1 0.7" stroke-linecap="round"`);
            } else if (style === 'konfeti') {
                inner += confetti(W, H, l);
                const o = l.f + l.b;
                inner += roundRect(o, o, W - 2 * o, H - 2 * o, l.radius * 0.7, `fill="none" style="stroke:var(--c4)" stroke-width="${f2(ln * 1.4)}" stroke-dasharray="0 ${f2(ln * 3.2)}" stroke-linecap="round"`);
            } else {
                return '';
            }
            return `<svg class="deco" viewBox="0 0 ${W} ${H}" preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg">${inner}</svg>`;
        }
        const SMILEY = '<svg viewBox="0 0 20 20"><circle cx="10" cy="10" r="8.6" style="fill:var(--face);stroke:var(--ink)" stroke-width="1.6"/>'
            + '<circle cx="7" cy="8" r="1.4" style="fill:var(--ink)"/><circle cx="13" cy="8" r="1.4" style="fill:var(--ink)"/>'
            + '<path d="M5.8 11.6q4.2 4.6 8.4 0" fill="none" style="stroke:var(--ink)" stroke-width="1.6" stroke-linecap="round"/></svg>';

        function makeLabel(label, compact, brand, style, deco) {
            const el = document.createElement('div');
            el.className = 'label' + (compact ? ' compact' : '');
            const price = label.price > 0 ? `<div class="price">${priceHtml(label.price)}</div>` : '';
            const smile = style === 'konfeti' ? SMILEY : '';
            el.innerHTML = deco + '<div class="card">'
                + (brand ? `<div class="brand">${smile}<span></span>${smile}</div>` : style === 'permen' ? '<div class="brand bar"></div>' : '')
                + (compact
                    ? `<div class="head"><div class="name"></div>${price}</div><div class="code"></div>`
                    : `<div class="head"><div class="name"></div></div><div class="code"></div>${price ? `<div class="price-row">${price}</div>` : ''}`)
                + '</div>';
            el.querySelector('.name').textContent = label.name;
            if (brand) el.querySelector('.brand span').textContent = STORE_NAME;
            el._label = label;
            return el;
        }

        function render() {
            const preview = $('preview');
            if (!preview) return;
            const size = currentSize();
            const style = $('styleSelect').value;
            const l = layout(size, style);
            const brand = l.brand && $('showBrand').checked;
            const root = document.documentElement.style;
            const vars = {
                '--w': size.w + 'mm', '--h': size.h + 'mm', '--cols': size.cols, '--gap': size.gap + 'mm',
                '--inset': l.inset + 'mm', '--bar-h': l.barH + 'mm', '--radius': l.radius + 'mm', '--line': l.line + 'mm',
                '--brand-size': l.brandSize + 'mm', '--gap-in': l.gapIn + 'mm', '--name-size': l.nameSize + 'mm', '--price-size': l.priceSize + 'mm',
                '--name-lines': l.nameLines, '--page-w': l.pageW + 'mm', '--page-h': l.pageH + 'mm', '--page-top': l.top + 'mm',
            };
            Object.entries(vars).forEach(([k, v]) => root.setProperty(k, v));
            document.body.classList.toggle('hide-name', !$('showName').checked);
            document.body.classList.toggle('hide-price', !$('showPrice').checked);
            document.body.classList.toggle('colour', $('colour').checked);
            STYLES.forEach(s => document.body.classList.toggle('style-' + s, s === style));
            const deco = decoSvg(style, size.w, size.h, l);
            const dpi = parseInt($('dpiSelect').value, 10) || 203;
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
                    onPage.slice(r, r + size.cols).forEach(label => row.appendChild(makeLabel(label, l.compact, brand, style, deco)));
                    page.appendChild(row);
                }
                preview.appendChild(wrap);
            }

            // Draw each item's barcode once at this size, then copy it to its other labels
            const drawn = new Map();
            preview.querySelectorAll('.label').forEach(el => {
                const box = el.querySelector('.code');
                const key = el._label.value;
                if (!drawn.has(key)) { drawCode(box, el._label, size, dpi); drawn.set(key, box.innerHTML); }
                else box.innerHTML = drawn.get(key);
            });

            const extra = all.length - chosen;
            $('summary').textContent = `${pages} ${size.a4 ? 'halaman A4' : 'lembar label'} · ${all.length} label`
                + (extra > 0 ? ` (${chosen} dipilih + ${extra} tambahan untuk memenuhi ${size.a4 ? 'halaman' : 'baris'})` : '');

            store('size', size.id);
            store('fill', $('fillPage').checked ? '1' : '0');
            store('name', $('showName').checked ? '1' : '0');
            store('price', $('showPrice').checked ? '1' : '0');
            store('colour', $('colour').checked ? '1' : '0');
            store('dpi', $('dpiSelect').value);
            store('style', style);
            store('brand', $('showBrand').checked ? '1' : '0');
            if (size.id === 'custom') store('custom', JSON.stringify({ w: size.w, h: size.h, cols: size.cols, gap: size.gap }));
        }

        function applyZoom(auto) {
            const preview = $('preview');
            if (!preview) return;
            if (auto) {
                // Small thermal labels are hard to see at real size: start zoomed in
                const size = currentSize();
                const pageW = layout(size, $('styleSelect').value).pageW;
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
        $('colour').checked = stored('colour', '0') === '1';
        $('dpiSelect').value = stored('dpi', '203') === '300' ? '300' : '203';
        const savedStyle = stored('style', 'ceria');
        $('styleSelect').value = STYLES.includes(savedStyle) ? savedStyle : 'ceria';
        $('showBrand').checked = stored('brand', '1') === '1';

        function onSizeChange() {
            $('customSize').classList.toggle('show', $('sizeSelect').value === 'custom');
            render();
            applyZoom(true);
        }
        $('sizeSelect').addEventListener('change', onSizeChange);
        ['styleSelect', 'fillPage', 'showBrand', 'showName', 'showPrice', 'colour', 'dpiSelect'].forEach(id => $(id).addEventListener('change', render));
        ['cW', 'cH', 'cCols', 'cGap'].forEach(id => $(id).addEventListener('input', () => { render(); applyZoom(true); }));
        if ($('zoomSelect')) $('zoomSelect').addEventListener('change', () => applyZoom(false));

        // Barcodes are measured on screen, so wait for the web font before the first draw
        // (the barcode digits' font is only used inside the SVGs, so ask for it explicitly)
        const fontsReady = document.fonts
            ? Promise.all([document.fonts.ready, document.fonts.load('500 10px "Roboto Mono"'), document.fonts.load('600 10px "Fredoka"')]).catch(() => {})
            : Promise.resolve();
        fontsReady.then(onSizeChange);
    </script>
</body>
</html>
