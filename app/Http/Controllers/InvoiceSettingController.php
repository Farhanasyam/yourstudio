<?php

namespace App\Http\Controllers;

use App\Models\SystemSetting;
use App\Models\Transaction;
use App\Support\InvoiceSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Pengaturan Invoice (Super Admin only): the texts printed on the kasir invoice.
 */
class InvoiceSettingController extends Controller
{
    public function index()
    {
        $definitions = InvoiceSettings::definitions();
        $values = InvoiceSettings::values();
        $store = SystemSetting::whereIn('key', ['store_name', 'store_address', 'store_phone', 'store_instagram'])
            ->pluck('value', 'key');
        $latestTransaction = Transaction::latest('id')->first(['id']);

        return view('pages.invoice-settings.index', compact('definitions', 'values', 'store', 'latestTransaction'));
    }

    public function update(Request $request)
    {
        $definitions = InvoiceSettings::definitions();

        $rules = [];
        foreach ($definitions as $key => [, $type]) {
            $rules["settings.$key"] = match ($type) {
                'boolean' => 'nullable|in:0,1,on',
                'textarea' => 'nullable|string|max:1000',
                default => 'nullable|string|max:150',
            };
        }
        $rules['settings.invoice_title'] = 'required|string|max:50';
        $rules['settings.invoice_number_prefix'] = ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9\-]*$/'];

        $validated = $request->validate($rules, [
            'settings.invoice_title.required' => 'Judul invoice wajib diisi.',
            'settings.invoice_number_prefix.regex' => 'Awalan nomor invoice hanya boleh huruf, angka, dan tanda minus.',
        ]);
        $input = $validated['settings'] ?? [];

        foreach (InvoiceSettings::rows() as $row) {
            $key = $row['key'];
            $value = $input[$key] ?? '';
            if ($row['type'] === 'boolean') {
                $value = in_array($value, ['1', 'on'], true) ? '1' : '0';
            }

            SystemSetting::updateOrCreate(['key' => $key], array_merge($row, ['value' => trim((string) $value)]));
            Cache::forget('setting.' . $key);
        }

        return redirect()->route('invoice-settings.index')
            ->with('success', 'Pengaturan invoice berhasil disimpan');
    }
}
