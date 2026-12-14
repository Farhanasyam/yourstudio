@extends('layouts.app', ['class' => 'g-sidenav-show bg-gray-100'])

@section('content')
    @include('layouts.navbars.auth.topnav', ['title' => 'Kasir'])
    @include('components.alert')

    <div class="container-fluid py-4">
        <!-- Barcode Scanner Section -->
        <div class="row">
            <div class="col-12">
                <div class="card mb-3">
                    <div class="card-body p-3">
                        <div class="row align-items-center">
                            <div class="col-auto">
                                <div class="icon icon-shape bg-gradient-primary shadow text-center border-radius-md">
                                    <i class="fas fa-barcode text-lg opacity-10" aria-hidden="true"></i>
                                </div>
                            </div>
                            <div class="col position-relative">
                                <input type="text"
                                       id="barcodeInput"
                                       class="form-control form-control-lg"
                                       placeholder="Scan barcode atau ketik nama barang / SKU (12* lalu scan = 12 pcs)"
                                       autocomplete="off"
                                       role="combobox"
                                       aria-autocomplete="list"
                                       aria-controls="itemSuggestions"
                                       aria-expanded="false"
                                       autofocus>
                                {{-- Name/SKU suggestions from the local catalog (works offline) --}}
                                <div id="itemSuggestions" class="item-suggestions d-none" role="listbox"></div>
                            </div>
                        </div>
                        {{-- Connection / offline queue status (filled by the script below) --}}
                        <div class="d-flex flex-wrap align-items-center gap-2 mt-2 text-xs" id="kasirStatusBar">
                            <span class="badge bg-gradient-success" id="connectionBadge">
                                <i class="fas fa-wifi me-1"></i><span id="connectionText">Online</span>
                            </span>
                            <span class="badge bg-gradient-warning d-none" id="pendingBadge">
                                <i class="fas fa-clock me-1"></i><span id="pendingText">0 transaksi menunggu sinkron</span>
                            </span>
                            <button type="button" class="badge border-0 bg-gradient-danger d-none" id="failedBadge" onclick="showFailedSales()">
                                <i class="fas fa-exclamation-triangle me-1" aria-hidden="true"></i><span id="failedText">0 gagal sinkron</span>
                            </button>
                            @if($openShift)
                                <a href="{{ route('shifts.show', $openShift) }}" class="badge bg-gradient-info text-white" title="Lihat / tutup shift">
                                    <i class="fas fa-user-clock me-1"></i>Shift sejak {{ $openShift->opened_at->format('H:i') }}
                                </a>
                            @else
                                <a href="{{ route('shifts.index') }}" class="badge bg-gradient-{{ $requireShift ? 'danger' : 'secondary' }} text-white">
                                    <i class="fas fa-user-clock me-1"></i>Belum buka shift{{ $requireShift ? ' (wajib)' : '' }}
                                </a>
                            @endif
                            <span class="text-secondary" id="catalogText">Memuat data barang...</span>
                            <button type="button" class="btn btn-link btn-sm text-primary p-0 mb-0 ms-auto" id="syncButton" onclick="manualSync()">
                                <i class="fas fa-sync-alt me-1"></i>Sinkron
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <!-- Shopping Cart Section -->
            <div class="col-lg-8">
                <div class="card">
                    <div class="card-header pb-0">
                        <div class="d-flex align-items-center">
                            <h6 class="mb-0">Keranjang Belanja</h6>
                            <div class="ms-auto">
                                <span class="badge bg-gradient-success" id="cartItemCount">0 Item</span>
                                <button class="btn btn-link text-danger px-3 mb-0" onclick="clearCart()">
                                    <i class="fas fa-trash me-2"></i>Kosongkan
                                </button>
                            </div>
                        </div>
                    </div>
                    <div class="card-body px-0 pt-0 pb-2">
                        <div class="table-responsive p-0" style="max-height: calc(100vh - 400px); overflow-y: auto;">
                            <table class="table align-items-center mb-0">
                                <thead>
                                    <tr>
                                        <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7 ps-3">Produk</th>
                                        <th class="text-uppercase text-secondary text-xxs font-weight-bolder opacity-7 ps-2">Harga</th>
                                        <th class="text-center text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Qty</th>
                                        <th class="text-center text-uppercase text-secondary text-xxs font-weight-bolder opacity-7">Subtotal</th>
                                        <th class="text-secondary opacity-7"></th>
                                    </tr>
                                </thead>
                                <tbody id="cartItems">
                                    <!-- Cart items will be populated here -->
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Payment Section -->
            <div class="col-lg-4">
                <div class="card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between text-sm mb-1">
                            <span>Subtotal</span>
                            <span id="subtotalAmount">Rp 0</span>
                        </div>

                        <!-- Discount for the whole sale, in Rp or % -->
                        <div class="form-group mb-2">
                            <label class="form-control-label d-flex justify-content-between mb-1">
                                <span>Diskon</span>
                                <span class="text-danger text-sm" id="discountValue"></span>
                            </label>
                            <div class="input-group">
                                <input type="number" class="form-control" id="discountInput" placeholder="0" min="0" step="1" inputmode="numeric">
                                <select class="form-select" id="discountType" style="max-width: 90px;">
                                    <option value="amount">Rp</option>
                                    <option value="percent">%</option>
                                </select>
                            </div>
                        </div>

                        <div class="d-flex justify-content-between align-items-center mb-3 pt-2 border-top">
                            <h6 class="mb-0">Total Pembayaran</h6>
                            <h3 class="text-success mb-0" id="totalAmount">Rp 0</h3>
                        </div>

                        <div class="form-group mb-3">
                            <label class="form-control-label" for="customerName">Nama Pelanggan <span class="text-muted text-xs">(opsional)</span></label>
                            <input type="text" class="form-control" id="customerName" maxlength="100" autocomplete="off" placeholder="Untuk struk & invoice">
                        </div>

                        <!-- Payment Method -->
                        <div class="form-group mb-3">
                            <label class="form-control-label">Metode Pembayaran</label>
                            <select class="form-select" id="paymentMethod">
                                <option value="cash">Tunai</option>
                                <option value="card">Kartu Debit/Kredit</option>
                                <option value="transfer">Transfer Bank</option>
                                <option value="qris">QRIS</option>
                            </select>
                        </div>

                        <!-- Cash Payment Section -->
                        <div id="cashPaymentSection">
                            <div class="form-group mb-3">
                                <label class="form-control-label d-flex justify-content-between">
                                    <span>Jumlah Bayar</span>
                                    <button type="button" onclick="setExactAmount()" class="btn btn-link btn-sm p-0 m-0 text-sm">Uang Pas</button>
                                </label>
                                <input type="number" 
                                       class="form-control form-control-lg" 
                                       id="paidAmount" 
                                       placeholder="0"
                                       min="0"
                                       step="1000">
                            </div>

                            <!-- Quick Amount Buttons -->
                            <div class="row g-2 mb-3">
                                <div class="col-4">
                                    <button class="btn btn-outline-primary w-100" onclick="setQuickAmount(10000)">10K</button>
                                </div>
                                <div class="col-4">
                                    <button class="btn btn-outline-primary w-100" onclick="setQuickAmount(20000)">20K</button>
                                </div>
                                <div class="col-4">
                                    <button class="btn btn-outline-primary w-100" onclick="setQuickAmount(50000)">50K</button>
                                </div>
                                <div class="col-4">
                                    <button class="btn btn-outline-primary w-100" onclick="setQuickAmount(100000)">100K</button>
                                </div>
                                <div class="col-4">
                                    <button class="btn btn-outline-primary w-100" onclick="setQuickAmount(200000)">200K</button>
                                </div>
                                <div class="col-4">
                                    <button class="btn btn-outline-primary w-100" onclick="setQuickAmount(500000)">500K</button>
                                </div>
                            </div>

                            <div class="form-group mb-4">
                                <label class="form-control-label">Kembalian</label>
                                <input type="text" 
                                       class="form-control form-control-lg bg-light" 
                                       id="changeAmount" 
                                       readonly
                                       value="Rp 0">
                            </div>
                        </div>

                        <!-- Non-Cash Payment Section -->
                        <div id="nonCashPaymentSection" style="display: none;">
                            <div class="alert alert-info mb-4">
                                <div class="d-flex">
                                    <div class="text-white">
                                        <i class="fas fa-info-circle"></i>
                                    </div>
                                    <div class="ms-3">
                                        <span class="text-sm">Pastikan pembayaran sudah diterima (mesin EDC, QRIS, atau mutasi rekening untuk transfer) sebelum memproses.</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Action Buttons -->
                        <button class="btn btn-success btn-lg w-100 mb-2" 
                                id="processPaymentBtn" 
                                onclick="processPayment()">
                            <i class="fas fa-check-circle me-2"></i>Proses Pembayaran
                        </button>
                        <button class="btn btn-outline-secondary w-100" onclick="cancelTransaction()">
                            <i class="fas fa-times me-2"></i>Batalkan Transaksi
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<style>
    .item-suggestions {
        position: absolute;
        left: 12px;
        right: 12px;
        top: calc(100% + 4px);
        z-index: 1050;
        background: #fff;
        border: 1px solid #e9ecef;
        border-radius: 10px;
        box-shadow: 0 12px 28px rgba(0, 0, 0, .12);
        max-height: 340px;
        overflow-y: auto;
    }
    .item-suggestion {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 12px;
        padding: 10px 14px;
        cursor: pointer;
        border-bottom: 1px solid #f1f3f5;
    }
    .item-suggestion:last-child { border-bottom: 0; }
    .item-suggestion.active, .item-suggestion:hover { background: #f6f0e9; }
    .item-suggestion.disabled { opacity: .5; cursor: not-allowed; }
    .item-suggestion mark { padding: 0; background: #ffe8a3; }
    .item-suggestion .meta { font-size: 12px; color: #8392ab; }
    .item-suggestion .price { font-weight: 700; white-space: nowrap; text-align: right; }
</style>
<script>
// Cart management: keyed by item id, so one item scanned via different barcodes stays one line
let cart = {};

// Local item catalog (from /kasir/catalog, kept in the browser by kasir-offline.js):
// scanning looks items up here, so it is instant and works without a connection.
let catalogByCode = {};
let catalogItems = [];
let catalogSettings = {};
let cashierName = @json(auth()->user()->name);

function indexCatalog(catalog) {
    catalogByCode = {};
    catalogItems = [];
    if (!catalog || !catalog.items) return;
    catalog.items.forEach(function (item) {
        (item.codes || []).forEach(function (code) { catalogByCode[String(code)] = item; });
        // Lowercased name + SKU, searched when the cashier types instead of scanning
        item._search = (String(item.name || '') + ' ' + String(item.sku || '')).toLowerCase();
        catalogItems.push(item);
    });
    catalogSettings = catalog.settings || {};
    if (catalog.cashier && catalog.cashier.name) cashierName = catalog.cashier.name;
}

function escapeHtml(text) {
    return String(text).replace(/[&<>"']/g, function (c) {
        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
}

function formatRp(value) {
    return 'Rp ' + Math.round(value).toLocaleString('id-ID');
}

const PAYMENT_LABELS = { cash: 'Tunai', card: 'Kartu', transfer: 'Transfer', qris: 'QRIS' };

// Kasir discounts are capped by System Settings > Maksimal Diskon Kasir (admins are not)
const DISCOUNT_LIMITED = @json(auth()->user()->isKasir());

// Subtotal, discount (whole rupiah, never more than the subtotal) and total of the cart
function cartTotals() {
    let subtotal = 0;
    for (let key in cart) subtotal += cart[key].price * cart[key].quantity;

    const input = document.getElementById('discountInput');
    const type = document.getElementById('discountType');
    const value = Math.max(0, parseFloat(input && input.value) || 0);
    let discount = type && type.value === 'percent' ? subtotal * Math.min(value, 100) / 100 : value;
    discount = Math.min(Math.round(discount), subtotal);

    return { subtotal: subtotal, discount: discount, total: subtotal - discount };
}

function maxDiscountPercent() {
    const limit = parseFloat(catalogSettings.max_discount_percent);
    return DISCOUNT_LIMITED && !isNaN(limit) ? limit : 100;
}

function settingOn(key, fallback) {
    return ['1', 'true', 'on'].includes(String(catalogSettings[key] ?? fallback));
}

// System Settings > Boleh Jual Melebihi Stok: sell even when the recorded stock is too low
function allowOverStock() {
    return settingOn('allow_sell_without_stock', '0');
}

// ---------- Scan feedback: a short high beep when an item goes in, a low double buzz when not ----------
// Generated with Web Audio (no sound files, works offline). Browsers allow sound after the first key/click.
let audioCtx = null;
function beep(ok) {
    try {
        audioCtx = audioCtx || new (window.AudioContext || window.webkitAudioContext)();
        if (audioCtx.state === 'suspended') audioCtx.resume();
        const tones = ok ? [[1760, 0, 0.08]] : [[200, 0, 0.15], [200, 0.2, 0.15]];
        tones.forEach(function ([freq, start, duration]) {
            const osc = audioCtx.createOscillator();
            const gain = audioCtx.createGain();
            const t = audioCtx.currentTime + start;
            osc.type = ok ? 'sine' : 'square';
            osc.frequency.value = freq;
            gain.gain.setValueAtTime(ok ? 0.2 : 0.12, t);
            gain.gain.exponentialRampToValueAtTime(0.001, t + duration);
            osc.connect(gain).connect(audioCtx.destination);
            osc.start(t);
            osc.stop(t + duration);
        });
    } catch (e) { /* no audio: the toast still shows */ }
    if (!ok && navigator.vibrate) navigator.vibrate([80, 60, 80]);
}

// "12*8991234567890" or "3*cat merah": quantity first, then the code or name
function parseQuantityPrefix(value) {
    const m = String(value || '').match(/^(\d{1,4})\s*\*\s*(.*)$/);
    return m ? { qty: parseInt(m[1], 10), rest: m[2].trim() } : { qty: 1, rest: String(value || '').trim() };
}

function isValidEan13(code) {
    if (!/^\d{13}$/.test(code)) return false;
    let sum = 0;
    for (let i = 0; i < 12; i++) sum += parseInt(code[i], 10) * (i % 2 ? 3 : 1);
    return (10 - sum % 10) % 10 === parseInt(code[12], 10);
}

// Update cart display
function updateCart() {
    const cartBody = document.getElementById('cartItems');
    const totalElement = document.getElementById('totalAmount');
    const countElement = document.getElementById('cartItemCount');
    const processBtn = document.getElementById('processPaymentBtn');
    
    if (!cartBody || !totalElement || !countElement) {
        console.error('Cart elements not found');
        return;
    }
    
    // Clear table
    cartBody.innerHTML = '';
    
    let total = 0;
    let count = 0;
    
    // Add items to table
    for (let barcode in cart) {
        const item = cart[barcode];
        const subtotal = item.price * item.quantity;
        total += subtotal;
        count += item.quantity;
        
        const row = document.createElement('tr');
        row.innerHTML = `
            <td class="ps-3">
                <p class="text-sm font-weight-bold mb-0">${escapeHtml(item.name)}</p>
                <span class="text-xs text-secondary">${escapeHtml(item.code || '')}</span>
                ${typeof item.stock === 'number' && item.quantity > item.stock
                    ? `<span class="badge badge-sm bg-gradient-warning ms-1" title="Transaksi akan ditandai Perlu dicek">Stok tercatat ${item.stock}</span>` : ''}
            </td>
            <td class="text-sm text-end pe-2">Rp ${item.price.toLocaleString()}</td>
            <td class="text-center">
                <div class="d-flex align-items-center justify-content-center">
                    <button class="btn btn-sm btn-outline-secondary me-2" onclick="decreaseQuantity('${barcode}')">
                        <i class="fas fa-minus"></i>
                    </button>
                    <input type="number" 
                           class="form-control form-control-sm text-center" 
                           style="width: 60px;" 
                           value="${item.quantity}" 
                           min="1" 
                           max="999"
                           onchange="updateQuantity('${barcode}', this.value)"
                           onkeyup="if(event.key === 'Enter') this.blur()">
                    <button class="btn btn-sm btn-outline-secondary ms-2" onclick="increaseQuantity('${barcode}')">
                        <i class="fas fa-plus"></i>
                    </button>
                </div>
            </td>
            <td class="text-sm text-end pe-2">Rp ${subtotal.toLocaleString()}</td>
            <td class="text-center">
                <button class="btn btn-link text-danger mb-0" onclick="removeItem('${barcode}')">
                    <i class="fas fa-times"></i>
                </button>
            </td>
        `;
        cartBody.appendChild(row);
    }
    
    // Update totals (subtotal - discount)
    const totals = cartTotals();
    document.getElementById('subtotalAmount').textContent = formatRp(totals.subtotal);
    document.getElementById('discountValue').textContent = totals.discount > 0 ? '- ' + formatRp(totals.discount) : '';
    totalElement.textContent = formatRp(totals.total);
    countElement.textContent = `${count} Item`;
    
    // Update button states
    if (processBtn) {
        if (count > 0) {
            processBtn.disabled = false;
            processBtn.classList.remove('btn-secondary');
            processBtn.classList.add('btn-success');
        } else {
            processBtn.disabled = true;
            processBtn.classList.remove('btn-success');
            processBtn.classList.add('btn-secondary');
        }
    }
    
    // Update paid amount if cart is empty
    const paidInput = document.getElementById('paidAmount');
    if (paidInput && count === 0) {
        paidInput.value = '0';
    }
    
    // Recalculate change after cart update
    setTimeout(() => {
        calculateChange();
    }, 100);
}

// Add item to cart. `qty` comes from the "12*" prefix; `scanned` is the code the cashier scanned
// (sent with the sale and kept on the transaction line for auditing).
function addToCart(product, qty, scanned) {
    if (!product || !product.id) {
        console.error('Invalid product data');
        return;
    }
    qty = Math.max(1, parseInt(qty, 10) || 1);

    const barcode = 'i' + product.id; // cart key
    const line = cart[barcode] || {
        id: product.id,
        name: product.name,
        code: product.barcode || product.sku || '',
        price: parseFloat(product.selling_price),
        quantity: 0
    };
    line.stock = product.stock_quantity;
    if (scanned) line.scanned = scanned;

    if (!stockAllows(line, line.quantity + qty)) return;
    const isNew = line.quantity === 0;
    line.quantity += qty;
    cart[barcode] = line;
    showAlert(isNew && qty === 1 ? `${product.name} ditambahkan ke keranjang` : `${product.name} +${qty} (${line.quantity})`, 'success');

    updateCart();
}

// Check a requested quantity against the stock the catalog/scan reported.
// With "Boleh Jual Melebihi Stok" it is allowed and the cart row shows the recorded stock instead.
function stockAllows(line, quantity) {
    if (line && typeof line.stock === 'number' && quantity > line.stock && !allowOverStock()) {
        showAlert(line.stock > 0 ? `Stok ${line.name} hanya ${line.stock}` : `Stok ${line.name} habis`, 'error');
        return false;
    }
    return true;
}

function hasStockFor(barcode, quantity) {
    return stockAllows(cart[barcode], quantity);
}

// Increase quantity
function increaseQuantity(barcode) {
    if (cart[barcode]) {
        if (!hasStockFor(barcode, cart[barcode].quantity + 1)) return;
        cart[barcode].quantity++;
        updateCart();
        showAlert(`${cart[barcode].name} +1 (${cart[barcode].quantity})`, 'info');
    }
}

// Decrease quantity
function decreaseQuantity(barcode) {
    if (cart[barcode] && cart[barcode].quantity > 1) {
        cart[barcode].quantity--;
        updateCart();
        showAlert(`${cart[barcode].name} -1 (${cart[barcode].quantity})`, 'info');
    } else if (cart[barcode] && cart[barcode].quantity === 1) {
        removeItem(barcode);
    }
}

// Update quantity manually
function updateQuantity(barcode, newQuantity) {
    const quantity = parseInt(newQuantity);
    
    if (isNaN(quantity) || quantity < 1) {
        updateCart(); // Reset to previous value
        return;
    }
    
    if (cart[barcode]) {
        if (!hasStockFor(barcode, quantity)) {
            updateCart(); // Reset to previous value
            return;
        }
        cart[barcode].quantity = quantity;
        updateCart();
        showAlert(`${cart[barcode].name} quantity diubah ke ${quantity}`, 'info');
    }
}

// Remove item from cart
function removeItem(barcode) {
    if (cart[barcode]) {
        const itemName = cart[barcode].name;
        delete cart[barcode];
        updateCart();
        showAlert(`${itemName} dihapus dari keranjang`, 'warning');
    }
}

// Clear cart
function clearCart() {
    cart = {};
    updateCart();
    showAlert('Keranjang dikosongkan', 'info');
}

// Show alert with SweetAlert2 (a toast; success and error also beep so the cashier needn't look)
function showAlert(message, type = 'success') {
    if (type === 'success' || type === 'error') beep(type === 'success');
    // A toast would replace an open dialog (payment confirmation, sale done): only beep then
    if (blockingDialogOpen()) return;
    Swal.fire({
        text: message,
        icon: type,
        toast: true,
        position: 'top-end',
        showConfirmButton: false,
        timer: 2000,
        timerProgressBar: true
    });
}

// A SweetAlert dialog (not a toast) is open, e.g. the payment confirmation
function blockingDialogOpen() {
    if (!window.Swal || !Swal.isVisible()) return false;
    const popup = Swal.getPopup();
    // swal2-hide: the dialog is already closing (its promise resolves before the animation ends)
    return !!popup && !popup.classList.contains('swal2-toast') && !popup.classList.contains('swal2-hide');
}

// Put an item from the local catalog in the cart (after a scan or picking it by name)
function addCatalogItem(item, code, qty) {
    if (item.price <= 0) {
        showAlert(`Harga jual ${item.name} belum diatur. Atur harga di menu Barang.`, 'error');
        return;
    }
    if (item.stock <= 0 && !allowOverStock()) {
        showAlert(`Stok ${item.name} habis`, 'error');
        return;
    }
    addToCart({
        id: item.id,
        name: item.name,
        barcode: code || (item.codes && item.codes[0]) || '',
        sku: item.sku,
        selling_price: item.price,
        stock_quantity: item.stock
    }, qty, code);
}

// ---------- Manual input by item name / SKU ----------
// Every word typed must appear in the name or SKU ("cat merah" finds "Cat Akrilik Merah").
// Items starting with the query come first, then in-stock items, then alphabetical.
function searchCatalog(query, limit) {
    const words = query.toLowerCase().split(/\s+/).filter(Boolean);
    if (!words.length) return [];
    const first = words[0];
    return catalogItems
        .filter(item => words.every(w => item._search.includes(w)))
        .map(item => ({
            item: item,
            rank: (item.name.toLowerCase().startsWith(first) ? 0 : 2) + (item.stock > 0 && item.price > 0 ? 0 : 1)
        }))
        .sort((a, b) => a.rank - b.rank || a.item.name.localeCompare(b.item.name))
        .slice(0, limit || 8)
        .map(r => r.item);
}

let suggestionList = [];
let suggestionIndex = -1;
let suggestionQuery = ''; // the text suggestionList was built for

// Wrap the typed words in <mark>; matching runs on the raw text, escaping happens per piece
function highlightMatch(text, query) {
    text = String(text || '');
    const words = query.split(/\s+/).filter(Boolean).map(w => w.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'));
    if (!words.length) return escapeHtml(text);
    return text.split(new RegExp('(' + words.join('|') + ')', 'ig'))
        .map((part, i) => i % 2 ? '<mark>' + escapeHtml(part) + '</mark>' : escapeHtml(part))
        .join('');
}

function renderSuggestions(query) {
    const box = document.getElementById('itemSuggestions');
    const input = document.getElementById('barcodeInput');
    query = parseQuantityPrefix(query).rest; // "3*cat" searches for "cat"
    // Digits only = probably a barcode being scanned/typed: don't pop up a list for it
    if (query.length < 2 || /^\d+$/.test(query)) {
        hideSuggestions();
        return;
    }
    suggestionList = searchCatalog(query, 8);
    suggestionIndex = suggestionList.length ? 0 : -1;
    suggestionQuery = query;

    if (!suggestionList.length) {
        box.innerHTML = `<div class="item-suggestion disabled"><span class="text-sm">Tidak ada barang dengan nama "${escapeHtml(query)}"</span></div>`;
    } else {
        box.innerHTML = suggestionList.map((item, i) => {
            const unavailable = item.stock <= 0 || item.price <= 0;
            const note = item.price <= 0 ? 'Harga belum diatur' : (item.stock <= 0 ? 'Stok habis' : `Stok ${item.stock}${item.unit ? ' ' + escapeHtml(item.unit) : ''}`);
            return `<div class="item-suggestion${i === 0 ? ' active' : ''}${unavailable ? ' disabled' : ''}" role="option" data-index="${i}">
                <div>
                    <div class="text-sm font-weight-bold">${highlightMatch(item.name, query)}</div>
                    <div class="meta">${item.sku ? highlightMatch(item.sku, query) + ' · ' : ''}${note}</div>
                </div>
                <div class="price text-sm">${formatRp(item.price)}</div>
            </div>`;
        }).join('');
    }
    box.classList.remove('d-none');
    input.setAttribute('aria-expanded', 'true');
}

function moveSuggestion(step) {
    if (!suggestionList.length) return;
    suggestionIndex = (suggestionIndex + step + suggestionList.length) % suggestionList.length;
    document.querySelectorAll('#itemSuggestions .item-suggestion').forEach((el, i) => {
        el.classList.toggle('active', i === suggestionIndex);
        if (i === suggestionIndex) el.scrollIntoView({ block: 'nearest' });
    });
}

function pickSuggestion(index, qty) {
    const item = suggestionList[index];
    if (!item) return;
    const input = document.getElementById('barcodeInput');
    addCatalogItem(item, '', qty || parseQuantityPrefix(input.value).qty);
    input.value = '';
    hideSuggestions();
    input.focus();
}

function hideSuggestions() {
    const box = document.getElementById('itemSuggestions');
    if (!box) return;
    box.classList.add('d-none');
    box.innerHTML = '';
    suggestionList = [];
    suggestionIndex = -1;
    suggestionQuery = '';
    document.getElementById('barcodeInput').setAttribute('aria-expanded', 'false');
}

// Enter in the input: an exact barcode always wins (scanners type fast and end with Enter),
// otherwise add the highlighted suggestion, otherwise try it as a barcode on the server.
// "12*<code or name>" adds 12 at once.
function submitKasirInput(raw) {
    const parsed = parseQuantityPrefix(raw);
    const value = parsed.rest;
    const qty = parsed.qty;
    if (!value) {
        if (String(raw || '').trim()) showAlert('Ketik jumlah lalu scan, contoh: 12* lalu scan barcode', 'info');
        return;
    }
    if (qty < 1) {
        showAlert('Jumlah minimal 1', 'error');
        return;
    }
    if (catalogByCode[value]) {
        hideSuggestions();
        scanBarcode(value, qty);
        return;
    }
    if (suggestionQuery !== value) {
        // List missing or built for older text (Enter pressed before it refreshed)
        suggestionList = /^\d+$/.test(value) ? [] : searchCatalog(value, 8);
        suggestionIndex = suggestionList.length ? 0 : -1;
        suggestionQuery = value;
    }
    if (suggestionIndex >= 0 && suggestionList[suggestionIndex]) {
        pickSuggestion(suggestionIndex, qty);
        return;
    }
    hideSuggestions();
    scanBarcode(value, qty);
}

// Scan: look the barcode up in the local catalog (instant, works offline).
// Only a code that is not in the catalog yet (e.g. a barcode added a moment ago) asks the server.
function scanBarcode(barcode, qty) {
    barcode = String(barcode || '').trim();
    if (!barcode) {
        showAlert('Barcode tidak boleh kosong', 'error');
        return;
    }
    const item = catalogByCode[barcode];
    if (item) {
        addCatalogItem(item, barcode, qty);
        return;
    }
    if (!navigator.onLine) {
        showAlert('Produk tidak ditemukan di data barang offline', 'error');
        return;
    }
    fetch('/kasir/search-barcode', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            'Accept': 'application/json'
        },
        body: JSON.stringify({ barcode: barcode })
    })
    .then(response => {
        if (!response.ok) throw new Error(`HTTP error! status: ${response.status}`);
        return response.json();
    })
    .then(data => {
        if (data.success && data.data) {
            addToCart(data.data, qty, barcode);
            loadCatalog(); // the local catalog was missing this code
        } else {
            showAlert(data.message || 'Produk tidak ditemukan', 'error');
        }
    })
    .catch(error => {
        showAlert('Gagal memproses barcode: ' + error.message, 'error');
    });
}

// Event listeners
document.addEventListener('DOMContentLoaded', function() {
    const barcodeInput = document.getElementById('barcodeInput');
    
    if (!barcodeInput) {
        console.error('Barcode input not found');
        return;
    }
    
    // Barcode input handler
    barcodeInput.addEventListener('input', function() {
        const value = this.value.trim();
        clearTimeout(barcodeInput._autoTimer);
        clearTimeout(barcodeInput._suggestTimer);
        if (!value) { barcodeInput._typingStart = 0; hideSuggestions(); return; }
        if (!barcodeInput._typingStart) barcodeInput._typingStart = performance.now();

        // Scanners normally end with Enter, which submits. For scanners set up without Enter: a valid
        // EAN-13 that arrived at scanner speed is submitted once no more characters follow for a moment.
        // Waiting means a longer code (GTIN-14, CODE128 of digits) is never cut off at 13 characters,
        // and a code typed by hand still needs Enter.
        const code = parseQuantityPrefix(value).rest;
        const scannerSpeed = performance.now() - barcodeInput._typingStart < 400;
        if (isValidEan13(code) && scannerSpeed) {
            hideSuggestions();
            barcodeInput._autoTimer = setTimeout(function () {
                const pending = barcodeInput.value;
                barcodeInput.value = '';
                barcodeInput._typingStart = 0;
                closeSaleDone();
                submitKasirInput(pending);
            }, 80);
            return;
        }
        // Only "12*" so far (typed by hand): measure scanner speed from the code that follows
        if (/^\d{1,4}\s*\*$/.test(value)) {
            barcodeInput._typingStart = 0;
            hideSuggestions();
            return;
        }

        // Typing a name: show matching items (short delay so a fast scanner doesn't flash the list)
        barcodeInput._suggestTimer = setTimeout(() => renderSuggestions(this.value.trim()), 120);
    });

    // Enter / arrows / Escape
    barcodeInput.addEventListener('keydown', function(e) {
        if (e.key === 'ArrowDown') { e.preventDefault(); moveSuggestion(1); return; }
        if (e.key === 'ArrowUp') { e.preventDefault(); moveSuggestion(-1); return; }
        if (e.key === 'Escape') { hideSuggestions(); return; }
        if (e.key === 'Enter') {
            e.preventDefault();
            clearTimeout(barcodeInput._suggestTimer);
            clearTimeout(barcodeInput._autoTimer);
            barcodeInput._typingStart = 0;
            const value = this.value;
            // Only "12*" so far: keep it and wait for the scan
            if (/^\s*\d{1,4}\s*\*\s*$/.test(value)) {
                showAlert(`Sekarang scan barangnya (${parseInt(value, 10)} pcs)`, 'info');
                return;
            }
            this.value = '';
            closeSaleDone();
            submitKasirInput(value);
        }
    });

    setupScannerCapture(barcodeInput);

    // Click a suggestion (mousedown so the input doesn't lose focus first)
    document.getElementById('itemSuggestions').addEventListener('mousedown', function(e) {
        const option = e.target.closest('.item-suggestion[data-index]');
        if (!option) return;
        e.preventDefault();
        pickSuggestion(parseInt(option.dataset.index, 10));
    });

    // Close the list when clicking elsewhere
    document.addEventListener('mousedown', function(e) {
        if (!e.target.closest('#itemSuggestions, #barcodeInput')) hideSuggestions();
    });

    // Keep focus on the barcode input, except when the cashier clicks another field
    // (payment amount, method, qty) or a dialog
    document.addEventListener('click', function(e) {
        if (e.target.closest('input, select, textarea, .modal, .swal2-container')) return;
        barcodeInput.focus();
    });

    // Initialize cart display
    updateCart();

    // Setup payment handlers
    setupPaymentHandlers();

    // Local catalog: use the saved copy immediately, then refresh from the server
    if (window.KasirOffline) {
        indexCatalog(KasirOffline.getCatalog());
        loadCatalog();
        setInterval(loadCatalog, 5 * 60 * 1000);
        document.addEventListener('kasir-offline:changed', renderStatus);
        document.addEventListener('kasir-offline:catalog', function (e) { indexCatalog(e.detail); renderStatus(); });
        renderStatus();
    }

    // Keep this page available offline
    if ('serviceWorker' in navigator) {
        navigator.serviceWorker.register('/sw.js').catch(function (e) {
            console.warn('Service worker tidak aktif (butuh HTTPS):', e.message);
        });
    }
});

// ---------- Scans while the cursor is somewhere else ----------
// A USB/Bluetooth scanner types like a keyboard into whatever has focus. Without this, a scan while the
// cashier is in "Jumlah Bayar" would type the barcode as the payment and its Enter would start the payment.
// A scanner types a key every few milliseconds, people much slower: a burst of fast keys ending in Enter
// is taken out of that field and handled as a scan.
const SCAN_KEY_GAP_MS = 35;   // max time between two keys of one scan
const SCAN_MIN_LENGTH = 4;    // shortest code treated as a scan

function setupScannerCapture(barcodeInput) {
    let burst = null; // { chars, held, el, before, last }
    let flushTimer = null;

    const isField = el => el && (el.tagName === 'INPUT' || el.tagName === 'TEXTAREA' || el.tagName === 'SELECT');

    // The burst was a fast typist after all (no Enter): give the held-back keys to the field
    function flush() {
        if (burst && burst.held && isField(burst.el) && burst.el.tagName !== 'SELECT' && document.contains(burst.el)) {
            const el = burst.el;
            const text = burst.chars.slice(burst.chars.length - burst.held);
            try {
                el.setRangeText(text, el.selectionStart, el.selectionEnd, 'end');
            } catch (e) {
                el.value += text; // number inputs have no text selection
            }
            el.dispatchEvent(new Event('input', { bubbles: true }));
        }
        burst = null;
    }

    document.addEventListener('keydown', function (e) {
        if (e.target === barcodeInput) return; // the barcode input handles its own keys
        if (e.ctrlKey || e.altKey || e.metaKey || e.isComposing) return;
        if (e.key === 'Shift' || e.key === 'CapsLock') return; // scanners press Shift for capital letters
        const now = performance.now();

        if (e.key === 'Enter') {
            const scan = burst;
            clearTimeout(flushTimer);
            // A known code, or something long enough to be one: fast typing such as "50000" + Enter in
            // Jumlah Bayar stays a payment amount
            const looksLikeCode = scan && (catalogByCode[scan.chars] || scan.chars.length >= 8);
            if (!scan || scan.chars.length < SCAN_MIN_LENGTH || !looksLikeCode || now - scan.last > 100) {
                flush(); // a person pressing Enter: give back any held keys first
                return;
            }
            burst = null;

            // It was a scan: keep the Enter away from buttons/dialogs and undo what reached the field
            e.preventDefault();
            e.stopPropagation();
            if (isField(scan.el) && scan.el.value !== scan.before && document.contains(scan.el)) {
                scan.el.value = scan.before;
                scan.el.dispatchEvent(new Event(scan.el.tagName === 'SELECT' ? 'change' : 'input', { bubbles: true }));
            }

            if (blockingDialogOpen() && !saleDoneOpen) {
                // e.g. the payment confirmation is open: adding items now would change a sale being paid
                beep(false);
                return;
            }
            closeSaleDone(); // next customer is already being scanned
            barcodeInput.focus();
            submitKasirInput(scan.chars);
            return;
        }

        if (e.key.length !== 1 || e.repeat) { clearTimeout(flushTimer); flush(); return; }

        if (!burst || now - burst.last > SCAN_KEY_GAP_MS) {
            clearTimeout(flushTimer);
            flush();
            burst = { chars: '', held: 0, el: e.target, before: isField(e.target) ? e.target.value : null, last: now };
        }
        burst.chars += e.key;
        burst.last = now;
        // From the third fast key on it is almost surely a scanner: keep the rest out of the field
        if (burst.chars.length >= 3) {
            e.preventDefault();
            burst.held++;
        }
        clearTimeout(flushTimer);
        flushTimer = setTimeout(flush, 120);
    }, true);
}

function loadCatalog() {
    if (!window.KasirOffline || !navigator.onLine) { renderStatus(); return Promise.resolve(); }
    return KasirOffline.refreshCatalog().catch(function () { renderStatus(); });
}

// Connection, pending queue and catalog age shown above the cart
function renderStatus() {
    if (!window.KasirOffline) return;
    const s = KasirOffline.status();
    const badge = document.getElementById('connectionBadge');
    badge.className = 'badge ' + (s.online ? 'bg-gradient-success' : 'bg-gradient-secondary');
    document.getElementById('connectionText').textContent = s.online ? 'Online' : 'Offline - transaksi disimpan di perangkat ini';

    const pending = document.getElementById('pendingBadge');
    pending.classList.toggle('d-none', s.pending === 0);
    document.getElementById('pendingText').textContent = (s.syncing ? 'Mengirim ' : '') + s.pending + ' transaksi menunggu sinkron';

    const failed = document.getElementById('failedBadge');
    failed.classList.toggle('d-none', s.failed.length === 0);
    document.getElementById('failedText').textContent = s.failed.length + ' gagal sinkron (klik)';

    const itemCount = Object.keys(catalogByCode).length ? (KasirOffline.getCatalog() || { items: [] }).items.length : 0;
    document.getElementById('catalogText').textContent = s.catalogAt
        ? `Data barang: ${itemCount} item, diperbarui ${new Date(s.catalogAt).toLocaleString('id-ID', { dateStyle: 'short', timeStyle: 'short' })}`
        : 'Data barang belum tersedia offline - buka halaman ini saat online';
}

function manualSync() {
    if (!navigator.onLine) {
        showAlert('Masih offline. Transaksi akan dikirim otomatis saat online.', 'warning');
        return;
    }
    Promise.all([KasirOffline.syncQueue(), loadCatalog()]).then(function () {
        const s = KasirOffline.status();
        showAlert(s.pending === 0 && s.failed.length === 0 ? 'Semua transaksi sudah tersinkron' : `${s.pending} transaksi masih menunggu`, s.pending === 0 ? 'success' : 'warning');
    });
}

// Sales the server refused when syncing (e.g. an item was deleted meanwhile): show and allow retry
function showFailedSales() {
    const failed = KasirOffline.status().failed;
    if (!failed.length) return;
    const list = failed.map(s => `<li><b>${escapeHtml(s.transaction_code)}</b> (${formatRp(s.total_amount)}): ${escapeHtml(s.error || '')}</li>`).join('');
    Swal.fire({
        title: 'Transaksi gagal sinkron',
        html: `<ul class="text-start text-sm">${list}</ul><p class="text-sm">Laporkan ke admin. Transaksi tetap tersimpan di perangkat ini.</p>`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Coba kirim ulang',
        cancelButtonText: 'Tutup'
    }).then(function (r) { if (r.isConfirmed) KasirOffline.retryFailed(); });
}

// Setup payment handlers
function setupPaymentHandlers() {
    const paidInput = document.getElementById('paidAmount');
    paidInput.addEventListener('input', calculateChange);
    paidInput.addEventListener('keypress', function(e) {
        if (e.key === 'Enter') processPayment();
    });

    // Discount changes the total: redraw the cart totals
    ['discountInput', 'discountType'].forEach(function (id) {
        document.getElementById(id).addEventListener('input', updateCart);
        document.getElementById(id).addEventListener('change', updateCart);
    });

    // Card / QRIS / Transfer: hide cash inputs and treat the payment as exact
    document.getElementById('paymentMethod').addEventListener('change', function() {
        const isCash = this.value === 'cash';
        document.getElementById('cashPaymentSection').style.display = isCash ? '' : 'none';
        document.getElementById('nonCashPaymentSection').style.display = isCash ? 'none' : '';
        if (!isCash) setExactAmount();
    });

    calculateChange();
}

// Set quick amount (called by HTML onclick)
function setQuickAmount(amount) {
    const paidInput = document.getElementById('paidAmount');
    paidInput.value = amount;
    calculateChange();
    paidInput.focus();
}

// Set exact amount (total payment)
function setExactAmount() {
    setQuickAmount(cartTotals().total);
}

// Calculate change
function calculateChange() {
    const paidInput = document.getElementById('paidAmount');
    const changeElement = document.getElementById('changeAmount');
    if (!paidInput || !changeElement) return;

    const change = (parseInt(paidInput.value) || 0) - cartTotals().total;
    changeElement.value = formatRp(change);
    // Red when short, green when exact, blue when there is change to give
    changeElement.style.color = change < 0 ? '#dc3545' : (change === 0 ? '#28a745' : '#17a2b8');
}

// Process payment
function processPayment() {
    const totals = cartTotals();
    const methodSelect = document.getElementById('paymentMethod');
    const isCash = methodSelect.value === 'cash';
    // Non-cash payments are always for the exact amount (cart may have changed after selecting the method)
    const paid = isCash ? (parseInt(document.getElementById('paidAmount').value) || 0) : totals.total;

    if (totals.subtotal <= 0) {
        showAlert('Keranjang belanja kosong', 'error');
        return;
    }

    const limit = maxDiscountPercent();
    if (totals.discount > 0 && totals.discount > Math.floor(totals.subtotal * limit / 100)) {
        showAlert(`Diskon maksimal ${limit}% (${formatRp(Math.floor(totals.subtotal * limit / 100))})`, 'error');
        return;
    }

    if (isCash && paid <= 0 && totals.total > 0) {
        showAlert('Masukkan jumlah pembayaran', 'error');
        return;
    }

    if (paid < totals.total) {
        showAlert('Pembayaran kurang dari total belanja', 'error');
        return;
    }

    const customer = document.getElementById('customerName').value.trim();
    Swal.fire({
        title: 'Konfirmasi Pembayaran',
        html: `
            <div class="text-start">
                ${customer ? `<p><strong>Pelanggan:</strong> ${escapeHtml(customer)}</p>` : ''}
                <p><strong>Subtotal:</strong> ${formatRp(totals.subtotal)}</p>
                ${totals.discount > 0 ? `<p><strong>Diskon:</strong> - ${formatRp(totals.discount)}</p>` : ''}
                <p><strong>Total Belanja:</strong> ${formatRp(totals.total)}</p>
                <p><strong>Jumlah Bayar:</strong> ${formatRp(paid)} (${escapeHtml(methodSelect.options[methodSelect.selectedIndex].text)})</p>
                <p><strong>Kembalian:</strong> ${formatRp(paid - totals.total)}</p>
            </div>
        `,
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Proses Pembayaran',
        cancelButtonText: 'Batal',
        reverseButtons: true
    }).then((result) => {
        if (result.isConfirmed) {
            processPaymentTransaction(totals, paid);
        }
    });
}

// Prevent double submit
let paymentInProgress = false;

// The "sale done" dialog is open; scanning the next customer's first item closes it
let saleDoneOpen = false;

function closeSaleDone() {
    if (!saleDoneOpen) return;
    saleDoneOpen = false;
    Swal.close();
}

function autoPrintEnabled() {
    return settingOn('auto_print_receipt', '1');
}

// Print the server receipt from a hidden frame, so the cashier stays on this page.
// embed=1 stops the receipt page printing itself; this page decides when to print.
function printReceiptFrame(transactionId) {
    let frame = document.getElementById('receiptFrame');
    if (!frame) {
        frame = document.createElement('iframe');
        frame.id = 'receiptFrame';
        frame.title = 'Struk';
        frame.style.cssText = 'position:fixed;width:0;height:0;border:0;right:0;bottom:0;';
        document.body.appendChild(frame);
    }
    const print = function () {
        try { frame.contentWindow.focus(); frame.contentWindow.print(); }
        catch (e) { window.open(`/kasir/receipt/${transactionId}`, '_blank'); }
        // Not while the "sale done" dialog is open: its buttons must keep the focus (Enter = Transaksi Baru)
        if (!blockingDialogOpen()) document.getElementById('barcodeInput').focus();
    };
    if (frame.dataset.transactionId === String(transactionId) && frame.dataset.loaded === '1') {
        print(); // reprint: already loaded
        return;
    }
    frame.dataset.transactionId = String(transactionId);
    frame.dataset.loaded = '0';
    frame.onload = function () { frame.dataset.loaded = '1'; setTimeout(print, 300); };
    frame.src = `/kasir/receipt/${transactionId}?embed=1`;
}

// After a saved sale: cart is already empty and ready for the next customer
function showSaleDone(data, totals, paid) {
    const id = data.transaction_id;
    const change = paid - totals.total;
    const autoPrint = autoPrintEnabled();
    if (autoPrint) printReceiptFrame(id);

    saleDoneOpen = true;
    Swal.fire({
        title: 'Pembayaran berhasil',
        html: `<div class="text-sm mb-2">${escapeHtml(data.transaction_code || '')}</div>`
            + (change > 0 ? `<div class="text-sm">Kembalian</div><div class="h2 font-weight-bolder mb-0">${formatRp(change)}</div>` : '')
            + (data.needs_review ? '<div class="text-xs text-warning mt-2">Ditandai "Perlu dicek" (stok tercatat kurang)</div>' : '')
            + '<div class="text-xs text-secondary mt-3">Scan barang berikutnya untuk langsung mulai transaksi baru</div>',
        icon: 'success',
        showDenyButton: true,
        showCancelButton: true,
        confirmButtonText: 'Transaksi Baru',
        denyButtonText: autoPrint ? 'Cetak Ulang' : 'Cetak Struk',
        cancelButtonText: 'Invoice A4',
        denyButtonColor: '#5b3a17',
        cancelButtonColor: '#8392ab',
        returnFocus: false,
        focusConfirm: true
    }).then(function (r) {
        saleDoneOpen = false;
        if (r.isDenied) printReceiptFrame(id);
        else if (r.dismiss === Swal.DismissReason.cancel) window.open(`/kasir/invoice/${id}`, '_blank');
        document.getElementById('barcodeInput').focus();
    });
}

function resetPaymentButton() {
    paymentInProgress = false;
    const btn = document.getElementById('processPaymentBtn');
    if (btn) { btn.disabled = false; btn.innerHTML = '<i class="fas fa-check-circle me-2"></i>Proses Pembayaran'; }
}

// Empty cart, discount, customer and payment fields for the next customer
function resetSaleForm() {
    cart = {};
    document.getElementById('discountInput').value = '';
    document.getElementById('discountType').value = 'amount';
    document.getElementById('customerName').value = '';
    document.getElementById('paidAmount').value = '0';
    // Back to cash, or the next sale would be recorded with this customer's method
    const method = document.getElementById('paymentMethod');
    method.value = 'cash';
    method.dispatchEvent(new Event('change')); // shows the cash fields again
    updateCart();
}

function clearAfterSale() {
    resetSaleForm();
    resetPaymentButton();
}

// Process payment transaction.
// Every sale gets a client_uuid. If the server can't be reached (offline, timeout, server down,
// expired session) the sale goes into the offline queue with that same id, gets an offline
// receipt, and is sent automatically later. The server ignores a second copy of the same id,
// so a sale that did reach the server before the connection dropped is never counted twice.
function processPaymentTransaction(totals, paid) {
    if (paymentInProgress) return;
    paymentInProgress = true;
    const btn = document.getElementById('processPaymentBtn');
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Memproses...';
    }

    const items = [];
    for (let key in cart) {
        const item = cart[key];
        items.push({ id: item.id, name: item.name, price: item.price, quantity: item.quantity, barcode: item.scanned || '' });
    }

    const paymentMethodSelect = document.getElementById('paymentMethod');
    const now = new Date();
    const sale = {
        client_uuid: KasirOffline.uuid(),
        transaction_code: KasirOffline.offlineCode(now), // only used if it ends up as an offline sale
        created_at: now.toISOString(),
        items: items,
        subtotal: totals.subtotal,
        discount_amount: totals.discount,
        total_amount: totals.total,
        paid_amount: paid,
        change_amount: paid - totals.total,
        payment_method: (paymentMethodSelect && paymentMethodSelect.value) ? paymentMethodSelect.value : 'cash',
        customer_name: document.getElementById('customerName').value.trim(),
        cashier_name: cashierName,
    };

    if (!navigator.onLine) {
        saveOfflineSale(sale, 'Perangkat sedang offline');
        return;
    }

    KasirOffline.postSale(sale)
        .then(function (res) {
            if (res.status === 419 || res.status === 401 || res.redirected) {
                return saveOfflineSale(sale, 'Sesi login berakhir, login ulang agar transaksi terkirim');
            }
            if (res.status >= 500) {
                return saveOfflineSale(sale, 'Server sedang bermasalah');
            }
            return res.json().then(function (data) {
                if (res.ok && data.success) {
                    KasirOffline.adjustCatalogStock(items);
                    indexCatalog(KasirOffline.getCatalog());
                    clearAfterSale();
                    showSaleDone(data, totals, paid);
                } else {
                    // The server checked the sale and refused it (stock, price...): nothing to retry
                    resetPaymentButton();
                    showAlert(data.message || 'Gagal memproses transaksi', 'error');
                }
            });
        })
        .catch(function () {
            // No answer (connection dropped or timed out): the sale may or may not have been saved,
            // the queue's client_uuid makes the retry safe either way
            saveOfflineSale(sale, 'Koneksi terputus');
        });
}

function saveOfflineSale(sale, reason) {
    const queued = Object.assign({}, sale, { offline: true, queued_at: new Date().toISOString() });
    if (!KasirOffline.enqueue(queued)) {
        resetPaymentButton();
        Swal.fire('Gagal menyimpan offline', 'Penyimpanan browser penuh atau diblokir. Jangan serahkan barang; coba lagi saat online.', 'error');
        return;
    }
    KasirOffline.adjustCatalogStock(sale.items);
    indexCatalog(KasirOffline.getCatalog());
    clearAfterSale();

    const autoPrint = autoPrintEnabled();
    if (autoPrint) printOfflineReceipt(queued);
    saleDoneOpen = true;
    const change = sale.paid_amount - sale.total_amount;
    Swal.fire({
        title: 'Transaksi disimpan offline',
        html: `${escapeHtml(reason)}.<br>Struk <b>${escapeHtml(sale.transaction_code)}</b> tersimpan di perangkat ini dan akan dikirim otomatis saat online.`
            + (change > 0 ? `<div class="text-sm mt-3">Kembalian</div><div class="h2 font-weight-bolder mb-0">${formatRp(change)}</div>` : ''),
        icon: 'info',
        showCancelButton: true,
        confirmButtonText: autoPrint ? 'Cetak ulang struk' : 'Cetak struk',
        cancelButtonText: 'Transaksi baru',
        returnFocus: false
    }).then(function (r) {
        saleDoneOpen = false;
        if (r.isConfirmed) printOfflineReceipt(queued);
        document.getElementById('barcodeInput').focus();
    });
    renderStatus();
}

// Receipt printed from the browser for offline sales (same store details as the server receipt)
function printOfflineReceipt(sale) {
    const s = catalogSettings;
    const lines = sale.items.map(i => `
        <tr><td colspan="2">${escapeHtml(i.name)}</td></tr>
        <tr><td>${i.quantity} x ${formatRp(i.price)}</td><td class="r">${formatRp(i.price * i.quantity)}</td></tr>`).join('');
    const when = new Date(sale.created_at).toLocaleString('id-ID', { dateStyle: 'short', timeStyle: 'short' });
    const html = `<!DOCTYPE html><html><head><meta charset="utf-8"><title>${escapeHtml(sale.transaction_code)}</title>
<style>
  @page { size: 58mm auto; margin: 2mm; }
  body { font-family: 'Courier New', monospace; font-size: 11px; width: 54mm; margin: 0 auto; color: #000; }
  .c { text-align: center; } .r { text-align: right; } .b { font-weight: bold; }
  table { width: 100%; border-collapse: collapse; } td { vertical-align: top; padding: 1px 0; }
  hr { border: 0; border-top: 1px dashed #000; margin: 4px 0; }
</style></head><body>
  <div class="c b" style="font-size:13px">${escapeHtml(s.store_name || 'YOUR STUDIO')}</div>
  ${s.store_address ? `<div class="c">${escapeHtml(s.store_address)}</div>` : ''}
  ${s.store_phone ? `<div class="c">Telp. ${escapeHtml(s.store_phone)}</div>` : ''}
  ${s.store_instagram ? `<div class="c">IG ${escapeHtml(s.store_instagram)}</div>` : ''}
  <hr>
  <div>No   : ${escapeHtml(sale.transaction_code)}</div>
  <div>Tgl  : ${escapeHtml(when)}</div>
  <div>Kasir: ${escapeHtml(sale.cashier_name || '')}</div>
  ${sale.customer_name ? `<div>Plgn : ${escapeHtml(sale.customer_name)}</div>` : ''}
  <hr>
  <table>${lines}</table>
  <hr>
  <table>
    ${sale.discount_amount > 0 ? `<tr><td>Subtotal</td><td class="r">${formatRp(sale.subtotal)}</td></tr>
    <tr><td>Diskon</td><td class="r">- ${formatRp(sale.discount_amount)}</td></tr>` : ''}
    <tr class="b"><td>TOTAL</td><td class="r">${formatRp(sale.total_amount)}</td></tr>
    <tr><td>Bayar (${escapeHtml(PAYMENT_LABELS[sale.payment_method] || String(sale.payment_method).toUpperCase())})</td><td class="r">${formatRp(sale.paid_amount)}</td></tr>
    <tr><td>Kembali</td><td class="r">${formatRp(sale.change_amount)}</td></tr>
  </table>
  <hr>
  ${s.receipt_header ? `<div class="c">"${escapeHtml(s.receipt_header)}"</div>` : ''}
  ${s.receipt_footer ? `<div class="c">${escapeHtml(s.receipt_footer)}</div>` : ''}
  <div class="c" style="margin-top:4px">(transaksi offline)</div>
</body></html>`;

    let frame = document.getElementById('offlineReceiptFrame');
    if (!frame) {
        frame = document.createElement('iframe');
        frame.id = 'offlineReceiptFrame';
        frame.style.cssText = 'position:fixed;width:0;height:0;border:0;right:0;bottom:0;';
        document.body.appendChild(frame);
    }
    const doc = frame.contentWindow.document;
    doc.open();
    doc.write(html);
    doc.close();
    setTimeout(function () { frame.contentWindow.focus(); frame.contentWindow.print(); }, 300);
}

// Cancel transaction
function cancelTransaction() {
    Swal.fire({
        title: 'Batalkan Transaksi?',
        text: 'Semua item di keranjang akan dihapus',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Ya, Batalkan',
        cancelButtonText: 'Tidak',
        reverseButtons: true
    }).then((result) => {
        if (result.isConfirmed) {
            resetSaleForm();
            showAlert('Transaksi dibatalkan', 'info');
        }
    });
}
</script>
@endpush