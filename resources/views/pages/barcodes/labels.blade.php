<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cetak Label Barcode</title>
    <link href="https://fonts.googleapis.com/css2?family=Fredoka:wght@500;600;700&family=Nunito:wght@800;900&family=Inter:wght@400;600;700;800&family=Roboto+Mono:wght@500&display=swap" rel="stylesheet">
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
        /* Solid black only: a thermal printer turns any colour into grey specks */
        :root { --ink: #000; --c1: #000; --c2: #000; --c3: #000; --c4: #000; }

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
        /* overflow: when printing, browsers shift text to a whole pixel; clipping there cut the digits off */
        .label .code svg { display: block; flex-shrink: 0; overflow: visible; }
        .label .price-row { flex-shrink: 0; display: flex; align-items: center; justify-content: center; gap: 0.35em; font-size: var(--price-size); }
        .label .price {
            flex-shrink: 0;
            font-size: var(--price-size);
            font-weight: 700;
            line-height: 1;
            white-space: nowrap;
        }
        .label .price .cur { font-size: 0.62em; font-weight: 600; margin-right: 0.15em; }

        /* ---------- Studio: the price on a stroke of paint, because the shop sells paint ----------
           No frame: the paper edge is the frame, so the barcode can use the full width.
           Nunito is the app's typeface; its round ends match the hand-lettered logo. */
        body.style-studio .label { font-family: 'Nunito', 'Segoe UI', sans-serif; text-align: left; }
        /* Short, wide labels: name left, price right */
        .label.studio .head { justify-content: space-between; align-items: center; gap: calc(var(--gap-in) * 1.4); }
        .label.studio .text { flex: 1; min-width: 0; }
        .label.studio .name { font-weight: 800; line-height: 1.12; text-wrap: pretty; }
        .label.studio .price { position: relative; color: #fff; font-weight: 900; padding: 0.24em 0.95em 0.26em 0.5em; font-variant-numeric: lining-nums; }
        .label.studio .price .cur { font-weight: 800; }
        .label.studio .price b { position: relative; font-weight: inherit; }
        .label.studio .paint { position: absolute; inset: 0; width: 100%; height: 100%; overflow: visible; }
        /* Most labels: stacked on the centre line */
        .label.studio.stack .head { flex-direction: column; justify-content: flex-start; }
        .label.studio.stack .text { flex: none; width: 100%; text-align: center; }

        /* ---------- Ceria: scalloped frame, ribbon banner, price tag with a hole ---------- */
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

        body.style-ceria .label:not(.compact) .head { padding: 0 1.2mm; } /* clear of the corner sparkle */

        /* ---------- Permen: candy-stripe header, stitched frame, hearts around the price ---------- */
        body.style-permen .label .bar { flex-shrink: 0; height: var(--bar-h); border-radius: 0.5mm; position: relative; overflow: hidden; }
        /* Drawn as SVG lines: a CSS gradient prints as grey specks on a thermal printer */
        .label .stripes { position: absolute; inset: 0; width: 100%; height: 100%; }
        body.style-permen .label .price {
            background: var(--ink);
            color: #fff;
            border-radius: 99px;
            padding: 0.2em 0.6em 0.16em;
        }
        body.style-permen .label .price-row::before,
        body.style-permen .label .price-row::after { content: '\2665'; color: var(--c1); font-size: 0.75em; }

        /* ---------- Konfeti: confetti border, wavy-underlined price ---------- */
        body.style-konfeti .label .price {
            color: var(--ink);
            position: relative;
            padding-bottom: 0.26em;
        }
        .label .price .wave { position: absolute; left: 0; bottom: 0; width: 100%; height: 0.2em; }

        /* ---------- Minimal: no decoration ---------- */
        body.style-minimal .label { font-family: 'Inter', sans-serif; }
        body.style-minimal .label .name { font-weight: 700; }
        body.style-minimal .label .price { background: #000; color: #fff; border-radius: 0.3em; padding: 0.16em 0.5em; font-weight: 800; }

        /* Short, wide labels: name and price share the top row so the barcode gets the height */
        .label.compact .head { justify-content: space-between; }
        .label.compact .name { flex: 1; min-width: 0; text-align: left; }
        body.hide-name .label.compact .head { justify-content: center; }
        body.hide-name .label .name, body.hide-price .label .price, body.hide-price .label .price-row { display: none; }
        body.hide-name .label:not(.compact):not(.studio) .head, body.hide-name.hide-price .label .head { display: none; }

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
                <option value="studio">Studio (harga di sapuan cat)</option>
                <option value="ceria">🎀 Ceria (pita &amp; label harga)</option>
                <option value="permen">🍬 Permen (garis permen &amp; hati)</option>
                <option value="konfeti">🎉 Konfeti (taburan konfeti)</option>
                <option value="minimal">Minimal (tanpa hiasan)</option>
            </select>
        </label>
        <label><input type="checkbox" id="fillPage" checked> <span id="fillLabel">Isi penuh baris</span></label>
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
        <div class="notice no-print" id="scanWarning" role="status" hidden></div>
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

    <script src="{{ asset('assets/js/plugins/jsbarcode.min.js') }}"></script>
    <script src="{{ asset('assets/js/plugins/qrcode.min.js') }}"></script>
    <script>
        const LABELS = @json($labels);
        const STYLES = ['studio', 'ceria', 'permen', 'konfeti', 'minimal'];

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

        // Tried in order, for the whole sheet at once, until every barcode is tall enough to scan
        const FIT_STEPS = [
            { text: 1, dropLines: 0 },
            { text: 0.88, dropLines: 0 },
            { text: 0.76, dropLines: 0 },
            { text: 0.76, dropLines: 1 },
        ];

        // Paper and text sizes for a label size. Small labels get small text, big labels are capped.
        // `fit` is one of FIT_STEPS: how much the text gives way to the barcode.
        function layout(size, style, fit = FIT_STEPS[0]) {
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
                gapIn: clamp(small * 0.04, 0.4, 2.5),
                nameSize: compact ? clamp(size.h * 0.12, 1.9, 3) : clamp(Math.min(size.h * 0.1, size.w * 0.08), 1.9, 6),
                priceSize: compact ? clamp(size.h * 0.13, 2.1, 3.4) : clamp(Math.min(size.h * 0.12, size.w * 0.095), 2.1, 8),
                nameLines: (size.h >= 60 ? 3 : 2) - fit.dropLines,
                minCode: clamp(size.h * 0.28, 5.5, 14), // room the barcode needs, digits included
            };
            if (style === 'studio') {
                // Stacked, so a long name gets the full width; only short, wide labels go side by side
                l.stack = size.h >= 24 || size.w < 38;
                l.compact = false;
                l.nameSize = clamp(Math.min(size.h * 0.11, size.w * (l.stack ? 0.072 : 0.058)), 1.9, 8);
                l.priceSize = clamp(Math.min(size.h * (l.stack ? 0.15 : 0.17), size.w * (l.stack ? 0.13 : 0.092)), 2.5, 14);
                l.nameLines = (l.stack && size.h < 60 ? 2 : 3) - fit.dropLines;
            }
            l.nameSize = Math.max(1.8, l.nameSize * fit.text);
            l.priceSize = Math.max(2, l.priceSize * fit.text);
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

        // Size in mm of the room left for the barcode (its share of the label, so any zoom works)
        function codeRoom(box, size) {
            const mmPerPx = size.w / Math.max(box.closest('.label').getBoundingClientRect().width, 1);
            const rect = box.getBoundingClientRect();
            return { w: Math.max(rect.width * mmPerPx, 1), h: Math.max(rect.height * mmPerPx, 1) };
        }

        // Bars of a code as a string of 1 (black) and 0 (white), one character per module
        function encode(label) {
            const read = format => {
                const out = {};
                JsBarcode(out, label.value, { format, flat: true, displayValue: false });
                return out.encodings.map(e => e.data).join('');
            };
            try { return { bars: read(label.type), ean: label.type === 'EAN13' }; }
            catch (e) { return { bars: read('CODE128'), ean: false }; } // e.g. bad EAN check digit
        }

        // Draw the code in the room left for it, sized in mm. Every module is a whole number of printer
        // dots wide, so a thermal printer prints sharp, even bars, and the white margin scanners need
        // (quiet zone) is part of the drawing. Returns false when the bars come out too thin to scan.
        function drawCode(box, label, size, dpi) {
            const room = codeRoom(box, size);
            const dot = 25.4 / dpi;
            const maxDots = Math.max(1, Math.round((room.w > 70 ? 0.63 : 0.5) / dot)); // wider bars only on the big labels
            const svg = (w, h, mod, inner) => {
                box.innerHTML = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${f2(w)} ${f2(h)}" style="width:${f2(w * mod)}mm;height:${f2(h * mod)}mm">${inner}</svg>`;
            };

            if (label.type === 'QR') {
                const qr = new QRCode(document.createElement('div'), { text: label.value, correctLevel: QRCode.CorrectLevel.M })._oQRCode;
                const n = qr.getModuleCount(), quiet = 2, total = n + quiet * 2;
                const side = Math.min(room.w, room.h);
                const dots = Math.min(Math.floor(side / (total * dot)), maxDots * 2);
                let d = '';
                for (let y = 0; y < n; y++) for (let x = 0; x < n; x++) if (qr.isDark(y, x)) d += `M${x + quiet} ${y + quiet}h1v1h-1z`;
                svg(total, total, dots >= 1 ? dots * dot : side / total, `<path d="${d}" fill="#000" shape-rendering="crispEdges"/>`);
                return dots >= 2;
            }

            const { bars, ean } = encode(label);
            const n = bars.length;
            // Quiet zones in modules [left, right]; the tight ones only where they keep the bars 2 dots wide.
            // EAN-13 prints its first digit in the left one.
            const full = ean ? [11, 7] : [10, 10], tight = ean ? [7, 3] : [3, 3];
            const dotsFor = q => Math.floor(room.w / ((q[0] + n + q[1]) * dot));
            const useFull = dotsFor(full) >= 2 || dotsFor(tight) < 2;
            const quiet = useFull ? full : tight;
            const total = quiet[0] + n + quiet[1];
            const dots = Math.min(dotsFor(quiet), maxDots);
            const mod = dots >= 1 ? dots * dot : room.w / total;

            // Digits under the bars (left out on a label too short for both)
            const text = label.value;
            let font = Math.max(1.6, Math.min(3.2, room.h * 0.22)) / mod;
            font = ean ? Math.min(font, 10) : Math.min(font, total / (text.length * 0.62));
            const gap = font * 0.15;
            const textH = room.h >= 4.5 ? gap + font * (ean ? 0.75 : 0.95) : 0; // EAN has digits only: nothing below the baseline
            const barH = Math.min(room.h / mod - textH, total * 0.6, 36 / mod);

            let d = '';
            for (const m of bars.matchAll(/1+/g)) {
                // EAN-13 guard bars (start, middle, end) reach down between the digits
                const guard = ean && (m.index < 3 || (m.index >= 45 && m.index < 50) || m.index >= 92);
                d += `M${quiet[0] + m.index} 0h${m[0].length}v${f2(barH + (guard ? textH * 0.5 : 0))}h-${m[0].length}z`;
            }
            let inner = `<path d="${d}" fill="#000" shape-rendering="crispEdges"/>`;
            if (textH) {
                const t = (x, str, width) => `<text x="${f2(x)}" y="${f2(barH + gap + font * 0.73)}" text-anchor="middle"${width ? ` textLength="${f2(width)}"` : ''}>${escapeHtml(str)}</text>`;
                const group = Math.min(38, font * 4.6);
                inner += `<g fill="#000" font-family="'Roboto Mono', Consolas, monospace" font-weight="500" font-size="${f2(font)}">`
                    + (ean
                        ? t(quiet[0] - 1.5 - font * 0.3, text[0]) + t(quiet[0] + 24, text.slice(1, 7), group) + t(quiet[0] + 71, text.slice(7), group)
                        : t(total / 2, text))
                    + '</g>';
            }
            svg(total, barH + textH, mod, inner);
            return dots >= 2;
        }

        function escapeHtml(text) {
            return String(text).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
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
        // Candy stripes for the Permen header, long enough for the widest label (the header clips them)
        function stripesSvg(W) {
            const px = 96 / 25.4, step = 1.6 * px, tall = 8 * px;
            let d = '';
            for (let x = -tall; x < W * px; x += step) d += `M${f2(x)} ${f2(tall)}L${f2(x + tall)} 0`;
            return `<svg class="stripes"><path d="${d}" fill="none" style="stroke:var(--c1)" stroke-width="${f2(0.55 * px)}"/></svg>`;
        }
        const WAVE = '<svg class="wave" viewBox="0 0 80 5" preserveAspectRatio="none"><path d="M1 2.5q2.4 -4 4.8 0' + 't4.8 0'.repeat(15)
            + '" fill="none" style="stroke:var(--c1)" stroke-width="1.6"/></svg>';

        // One loaded brush stroke, left to right, drying out at the end. Stretches to the price's width.
        const PAINT = '<svg class="paint" viewBox="0 0 100 30" preserveAspectRatio="none"><path fill="#000" d="'
            + 'M2.5 10C1 6 5 3.6 12 3.4C30 2.2 62 1.2 96 2.2L90.5 5.2L99 6.4L92.5 9L100 11.6L94 13.8L98 16.4L91.5 18.6L97 21.6L88 23.4L92 26.2'
            + 'C70 28.4 34 29 10 28.2C4 27.8 1.6 25.6 3 22.4C1 20 .6 17 2.2 15C1.2 13.4 1.4 11.6 2.5 10Z"/>'
            + '<path d="M88 8.2L96 7.9M86 15.3L95.5 15M87 21L93 20.8" fill="none" stroke="#fff" stroke-width="0.9"/></svg>';

        function makeStudioLabel(label, l) {
            const el = document.createElement('div');
            el.className = 'label studio' + (l.stack ? ' stack' : '');
            el.innerHTML = '<div class="card"><div class="head"><div class="text">'
                + '<div class="name"></div></div>'
                + (label.price > 0 ? `<div class="price">${PAINT}<b>${priceHtml(label.price)}</b></div>` : '')
                + '</div><div class="code"></div></div>';
            el.querySelector('.name').textContent = label.name;
            el._label = label;
            return el;
        }

        function makeLabel(label, l, style, deco) {
            if (style === 'studio') return makeStudioLabel(label, l);
            const compact = l.compact;
            const el = document.createElement('div');
            el.className = 'label' + (compact ? ' compact' : '');
            const price = label.price > 0 ? `<div class="price">${priceHtml(label.price)}${style === 'konfeti' ? WAVE : ''}</div>` : '';
            el.innerHTML = deco + '<div class="card">'
                + (style === 'permen' ? `<div class="bar">${stripesSvg(currentSize().w)}</div>` : '')
                + (compact
                    ? `<div class="head"><div class="name"></div>${price}</div><div class="code"></div>`
                    : `<div class="head"><div class="name"></div></div><div class="code"></div>${price ? `<div class="price-row">${price}</div>` : ''}`)
                + '</div>';
            el.querySelector('.name').textContent = label.name;
            el._label = label;
            return el;
        }

        function render() {
            const preview = $('preview');
            if (!preview) return;
            const size = currentSize();
            const style = $('styleSelect').value;
            const root = document.documentElement.style;
            document.body.classList.toggle('hide-name', !$('showName').checked);
            document.body.classList.toggle('hide-price', !$('showPrice').checked);
            STYLES.forEach(s => document.body.classList.toggle('style-' + s, s === style));

            // Give the text as much room as possible while every barcode stays tall enough to scan
            // and, where possible, no name is cut off.
            let l;
            const tryStep = fit => {
                l = layout(size, style, fit);
                const vars = {
                    '--w': size.w + 'mm', '--h': size.h + 'mm', '--cols': size.cols, '--gap': size.gap + 'mm',
                    '--inset': l.inset + 'mm', '--bar-h': l.barH + 'mm', '--radius': l.radius + 'mm', '--line': l.line + 'mm',
                    '--gap-in': l.gapIn + 'mm', '--name-size': l.nameSize + 'mm', '--price-size': l.priceSize + 'mm',
                    '--name-lines': l.nameLines, '--page-w': l.pageW + 'mm', '--page-h': l.pageH + 'mm', '--page-top': l.top + 'mm',
                };
                Object.entries(vars).forEach(([k, v]) => root.setProperty(k, v));
                const probe = document.createElement('div');
                probe.className = 'row';
                LABELS.forEach(label => probe.appendChild(makeLabel(label, l, style, '')));
                preview.replaceChildren(probe);
                const lowest = Math.min(...Array.from(probe.querySelectorAll('.code'), box => codeRoom(box, size).h));
                const cut = Array.from(probe.querySelectorAll('.name')).some(el => el.scrollHeight > el.clientHeight + 2);
                return { fit, tall: lowest >= l.minCode, cut };
            };
            const tries = [];
            for (const fit of FIT_STEPS) {
                tries.push(tryStep(fit));
                if (tries.at(-1).tall && !tries.at(-1).cut) break;
            }
            const best = tries.find(t => t.tall && !t.cut) || tries.find(t => t.tall) || tries.at(-1);
            if (best !== tries.at(-1)) tryStep(best.fit);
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
                    onPage.slice(r, r + size.cols).forEach(label => row.appendChild(makeLabel(label, l, style, deco)));
                    page.appendChild(row);
                }
                preview.appendChild(wrap);
            }

            // Draw each item's barcode once at this size, then copy it to its other labels
            const drawn = new Map(), thin = new Set();
            preview.querySelectorAll('.label').forEach(el => {
                const box = el.querySelector('.code');
                const key = el._label.value;
                if (!drawn.has(key)) {
                    if (!drawCode(box, el._label, size, dpi)) thin.add(el._label.name);
                    drawn.set(key, box.innerHTML);
                }
                else box.innerHTML = drawn.get(key);
            });

            $('scanWarning').hidden = thin.size === 0;
            $('scanWarning').textContent = thin.size === 0 ? ''
                : `Kode terlalu panjang untuk ukuran label ini, garisnya sangat tipis dan mungkin sulit di-scan: ${[...thin].join(', ')}. Pakai label yang lebih lebar.`;

            const extra = all.length - chosen;
            $('summary').textContent = `${pages} ${size.a4 ? 'halaman A4' : 'lembar label'} · ${all.length} label`
                + (extra > 0 ? ` (${chosen} dipilih + ${extra} tambahan untuk memenuhi ${size.a4 ? 'halaman' : 'baris'})` : '');

            store('size', size.id);
            store('fill', $('fillPage').checked ? '1' : '0');
            store('name', $('showName').checked ? '1' : '0');
            store('price', $('showPrice').checked ? '1' : '0');
            store('dpi', $('dpiSelect').value);
            store('look', style);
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
        $('dpiSelect').value = stored('dpi', '203') === '300' ? '300' : '203';
        // "look", not the old "style" key, so every browser starts on the Studio design once
        const savedStyle = stored('look', 'studio');
        $('styleSelect').value = STYLES.includes(savedStyle) ? savedStyle : 'studio';

        function onSizeChange() {
            $('customSize').classList.toggle('show', $('sizeSelect').value === 'custom');
            render();
            applyZoom(true);
        }
        $('sizeSelect').addEventListener('change', onSizeChange);
        ['styleSelect', 'fillPage', 'showName', 'showPrice', 'dpiSelect'].forEach(id => $(id).addEventListener('change', render));
        ['cW', 'cH', 'cCols', 'cGap'].forEach(id => $(id).addEventListener('input', () => { render(); applyZoom(true); }));
        if ($('zoomSelect')) $('zoomSelect').addEventListener('change', () => applyZoom(false));

        // Barcodes are measured on screen, so wait for the web font before the first draw
        // (the barcode digits' font is only used inside the SVGs, so ask for it explicitly)
        const fontsReady = document.fonts
            ? Promise.all([document.fonts.ready, document.fonts.load('500 10px "Roboto Mono"'), document.fonts.load('600 10px "Fredoka"'), document.fonts.load('800 10px "Nunito"'), document.fonts.load('900 10px "Nunito"')]).catch(() => {})
            : Promise.resolve();
        fontsReady.then(onSizeChange);
    </script>
</body>
</html>
