@extends('layouts.app', ['class' => 'g-sidenav-show bg-gray-100'])

@section('content')
    @include('layouts.navbars.auth.topnav', ['title' => 'Pengaturan Invoice'])
    @include('components.alert')
    <div class="container-fluid py-4">
        <div class="row">
            <div class="col-lg-6 mb-4">
                <div class="card">
                    <div class="card-header pb-0 d-flex justify-content-between align-items-start flex-wrap gap-2">
                        <div>
                            <h6 class="mb-0">Teks Invoice</h6>
                            <p class="text-sm mb-0">Ubah teks yang tercetak di invoice kasir. Hanya Super Admin yang bisa mengubah halaman ini.</p>
                        </div>
                        @if($latestTransaction)
                        <a href="{{ route('kasir.invoice', $latestTransaction->id) }}" target="_blank" class="btn btn-outline-primary btn-sm mb-0">
                            <i class="fas fa-external-link-alt me-1"></i> Lihat Invoice Terakhir
                        </a>
                        @endif
                    </div>
                    <div class="card-body">
                        @if($errors->any())
                        <div class="alert alert-danger text-white text-sm">
                            @foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach
                        </div>
                        @endif

                        <form action="{{ route('invoice-settings.update') }}" method="POST" id="invoiceForm">
                            @csrf
                            @method('PUT')

                            @foreach($definitions as $key => [$default, $type, $label, $description])
                            @php $value = old("settings.$key", $values[$key]); @endphp
                            <div class="form-group mb-3">
                                @if($type === 'boolean')
                                <div class="form-check form-switch">
                                    <input type="hidden" name="settings[{{ $key }}]" value="0">
                                    <input class="form-check-input" type="checkbox" id="{{ $key }}" name="settings[{{ $key }}]" value="1" data-preview="{{ $key }}" {{ $value ? 'checked' : '' }}>
                                    <label class="form-check-label" for="{{ $key }}">{{ $label }}</label>
                                </div>
                                @else
                                <label class="form-control-label" for="{{ $key }}">{{ $label }}</label>
                                @if($type === 'textarea')
                                <textarea class="form-control" id="{{ $key }}" name="settings[{{ $key }}]" rows="3" maxlength="1000" data-preview="{{ $key }}">{{ $value }}</textarea>
                                @else
                                <input type="text" class="form-control" id="{{ $key }}" name="settings[{{ $key }}]" value="{{ $value }}" maxlength="{{ $key === 'invoice_title' ? 50 : ($key === 'invoice_number_prefix' ? 20 : 150) }}" data-preview="{{ $key }}" {{ $key === 'invoice_title' ? 'required' : '' }}>
                                @endif
                                @endif
                                @if($description)
                                <small class="text-muted text-xs">{{ $description }}</small>
                                @endif
                                @error("settings.$key")
                                <div class="text-danger text-xs">{{ $message }}</div>
                                @enderror
                            </div>
                            @endforeach

                            <div class="alert alert-light text-sm mb-3">
                                <i class="fas fa-info-circle me-1"></i>
                                Nama toko, alamat, telepon, dan Instagram diambil dari
                                @if(auth()->user()->isAdmin() || auth()->user()->isSuperAdmin())
                                <a href="{{ route('settings.index') }}" class="font-weight-bold">System Settings &rsaquo; Store</a>.
                                @else
                                System Settings &rsaquo; Store.
                                @endif
                            </div>

                            <div class="text-end">
                                <button type="submit" class="btn bg-gradient-primary mb-0">
                                    <i class="fas fa-save me-2"></i>Simpan Pengaturan
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-lg-6 mb-4">
                <div class="card position-sticky" style="top: 90px">
                    <div class="card-header pb-0">
                        <h6 class="mb-0">Pratinjau</h6>
                        <p class="text-sm mb-0">Contoh tampilan dengan data dummy; berubah saat Anda mengetik.</p>
                    </div>
                    <div class="card-body">
                        <div class="invoice-preview">
                            <div class="ip-head">
                                <div class="d-flex align-items-center gap-2">
                                    <img src="{{ asset('img/yourstudio.png') }}" alt="Logo">
                                    <div>
                                        <div class="ip-store">{{ $store['store_name'] ?? 'YOUR STUDIO' }}</div>
                                        <div class="ip-muted">{{ $store['store_address'] ?? '' }}</div>
                                        @if(!empty($store['store_phone']))<div class="ip-muted">Telp. {{ $store['store_phone'] }}</div>@endif
                                    </div>
                                </div>
                                <div class="text-end">
                                    <div class="ip-title" data-show="invoice_title"></div>
                                    <div class="ip-muted">No. <span data-show="invoice_number"></span></div>
                                    <div class="ip-muted" data-toggle="invoice_show_cashier">Kasir: Kasir Contoh</div>
                                    <span class="ip-badge">LUNAS</span>
                                </div>
                            </div>
                            <p class="ip-text mt-2" data-show="invoice_intro"></p>
                            <table class="ip-table">
                                <thead><tr><th>Barang</th><th class="text-center">Qty</th><th class="text-end">Subtotal</th></tr></thead>
                                <tbody>
                                    <tr><td>Kuas Lukis No. 6</td><td class="text-center">2</td><td class="text-end">Rp 30.000</td></tr>
                                    <tr><td>Cat Akrilik 75ml</td><td class="text-center">1</td><td class="text-end">Rp 45.000</td></tr>
                                    <tr class="ip-total"><td colspan="2">TOTAL</td><td class="text-end">Rp 75.000</td></tr>
                                </tbody>
                            </table>
                            <div class="ip-block" data-block="invoice_notes"><b>Catatan</b><div data-show="invoice_notes"></div></div>
                            <div class="d-flex justify-content-between align-items-end gap-2">
                                <div class="ip-pay" data-block="invoice_payment_info">
                                    <div class="ip-pay-title" data-show="invoice_payment_title"></div>
                                    <div data-show="invoice_payment_info"></div>
                                </div>
                                <div class="ip-sign" data-block="invoice_signature_label">
                                    <div data-show="invoice_signature_label"></div>
                                    <div class="ip-sign-name" data-show="invoice_signature_name"></div>
                                </div>
                            </div>
                            <div class="ip-footer" data-show="invoice_footer"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

<style>
    .invoice-preview { border: 1px solid #e8e2da; border-radius: 8px; padding: 16px; font-size: 11px; color: #2b2b2b; background: #fff; border-top: 4px solid #5b3a17; }
    .invoice-preview img { width: 52px; height: 52px; object-fit: contain; }
    .ip-head { display: flex; justify-content: space-between; gap: 12px; border-bottom: 1px solid #e8e2da; padding-bottom: 10px; }
    .ip-store { font-weight: 800; color: #5b3a17; font-size: 13px; }
    .ip-title { font-weight: 800; color: #5b3a17; font-size: 18px; letter-spacing: 2px; }
    .ip-muted { color: #7a7a7a; font-size: 10px; }
    .ip-badge { display: inline-block; border: 1.5px solid #2e9e5b; color: #2e9e5b; font-weight: 800; font-size: 9px; padding: 1px 6px; border-radius: 4px; letter-spacing: 1px; margin-top: 4px; }
    .ip-text { white-space: pre-line; margin-bottom: 8px; }
    .ip-table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
    .ip-table th { background: #5b3a17; color: #fff; padding: 5px 6px; font-size: 10px; }
    .ip-table td { padding: 5px 6px; border-bottom: 1px solid #e8e2da; }
    .ip-total td { font-weight: 800; color: #5b3a17; border-top: 2px solid #5b3a17; }
    .ip-block { background: #faf6f1; border-left: 3px solid #f4645f; padding: 6px 8px; margin-bottom: 6px; white-space: pre-line; }
    .ip-block b { color: #f4645f; font-size: 9px; text-transform: uppercase; letter-spacing: 1px; display: block; }
    .ip-sign { text-align: center; margin: 10px 0 0 auto; width: 140px; }
    .ip-pay { white-space: pre-line; font-weight: 600; margin-top: 10px; line-height: 1.6; }
    .ip-pay-title { font-weight: 800; color: #5b3a17; text-transform: uppercase; letter-spacing: .5px; }
    .ip-sign-name { margin-top: 28px; padding-top: 3px; font-weight: 700; }
    .ip-footer { text-align: center; color: #5b3a17; font-weight: 600; margin-top: 12px; white-space: pre-line; }
</style>
@endsection

@push('js')
<script>
    (function () {
        const form = document.getElementById('invoiceForm');
        const today = new Date();
        const ymd = today.getFullYear() + String(today.getMonth() + 1).padStart(2, '0') + String(today.getDate()).padStart(2, '0');

        function field(key) {
            const el = form.querySelector('[data-preview="' + key + '"]');
            if (!el) return '';
            return el.type === 'checkbox' ? el.checked : el.value.trim();
        }

        function render() {
            const values = {};
            form.querySelectorAll('[data-preview]').forEach(el => values[el.dataset.preview] = field(el.dataset.preview));
            values.invoice_number = (values.invoice_number_prefix ? values.invoice_number_prefix + '/' : '') + ymd + '/000123';
            if (!values.invoice_signature_name) values.invoice_signature_name = @json($store['store_name'] ?? 'YOUR STUDIO');

            document.querySelectorAll('[data-show]').forEach(el => el.textContent = values[el.dataset.show] || '');
            document.querySelectorAll('[data-block]').forEach(el => el.style.display = values[el.dataset.block] ? '' : 'none');
            document.querySelectorAll('[data-toggle]').forEach(el => el.style.display = values[el.dataset.toggle] ? '' : 'none');
        }

        form.addEventListener('input', render);
        form.addEventListener('change', render);
        render();
    })();
</script>
@endpush
