<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CashShift;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Shift kasir. A cashier sees and closes their own shifts; admins see all of them
 * and can close a shift someone forgot to close.
 */
class CashShiftController extends Controller
{
    public function index(Request $request)
    {
        $user = Auth::user();

        $query = CashShift::with(['user', 'closedBy'])->orderByDesc('opened_at');
        if ($user->isKasir()) {
            $query->where('user_id', $user->id);
        } elseif ($request->filled('user_id')) {
            $query->where('user_id', $request->user_id);
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('start_date')) {
            $query->whereDate('opened_at', '>=', $request->start_date);
        }
        if ($request->filled('end_date')) {
            $query->whereDate('opened_at', '<=', $request->end_date);
        }

        $shifts = $query->paginate(20)->withQueryString();
        $openShift = CashShift::openFor($user->id);
        $cashiers = $user->isKasir() ? collect() : User::whereIn('id', CashShift::select('user_id'))->orderBy('name')->pluck('name', 'id');

        return view('pages.shifts.index', compact('shifts', 'openShift', 'cashiers'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'opening_cash' => 'required|numeric|min:0',
            'opening_note' => 'nullable|string|max:500',
        ], [
            'opening_cash.required' => 'Modal awal wajib diisi (isi 0 jika laci kosong).',
        ]);

        $shift = DB::transaction(function () use ($request) {
            // Lock the cashier's row so a double click can't open two shifts
            User::whereKey(Auth::id())->lockForUpdate()->first();
            if (CashShift::openFor(Auth::id())) {
                return null;
            }

            return CashShift::create([
                'user_id' => Auth::id(),
                'status' => 'open',
                'opened_at' => now(),
                'opening_cash' => $request->opening_cash,
                'opening_note' => $request->opening_note,
            ]);
        });

        if (!$shift) {
            return redirect()->route('shifts.index')->with('error', 'Anda masih punya shift yang terbuka. Tutup dulu sebelum membuka shift baru.');
        }

        AuditLog::record('shift_opened', 'Membuka shift dengan modal Rp ' . number_format($shift->opening_cash, 0, ',', '.'), $shift);

        return redirect()->route('kasir.index')->with('success', 'Shift dibuka. Selamat bekerja!');
    }

    public function show(CashShift $shift)
    {
        $this->authorizeShift($shift);

        $shift->load(['user', 'closedBy']);
        $summary = $shift->summary();
        $transactions = $shift->transactions()->orderByDesc('transaction_date')->paginate(25);

        // Cash for sales of earlier shifts (a non-cash settlement moved none)
        $movements = $shift->movements()->where('amount', '!=', 0)->orderByDesc('id')->get();

        return view('pages.shifts.show', compact('shift', 'summary', 'transactions', 'movements'));
    }

    public function close(Request $request, CashShift $shift)
    {
        $this->authorizeShift($shift);

        $request->validate([
            'counted_cash' => 'required|numeric|min:0',
            'closing_note' => 'nullable|string|max:500',
        ], [
            'counted_cash.required' => 'Jumlah uang tunai di laci wajib diisi.',
        ]);

        $closed = DB::transaction(function () use ($request, $shift) {
            $locked = CashShift::whereKey($shift->id)->lockForUpdate()->first();
            if (!$locked->isOpen()) {
                return null;
            }

            $summary = $locked->summary();
            $locked->update([
                'status' => 'closed',
                'closed_at' => now(),
                'closed_by' => Auth::id(),
                'transaction_count' => $summary['transaction_count'],
                'cash_sales' => $summary['cash_sales'],
                'non_cash_sales' => $summary['non_cash_sales'],
                'unpaid_sales' => $summary['unpaid_sales'],
                'expected_cash' => $summary['expected_cash'],
                'counted_cash' => $request->counted_cash,
                'cash_difference' => $request->counted_cash - $summary['expected_cash'],
                'closing_note' => $request->closing_note,
            ]);
            return $locked;
        });

        if (!$closed) {
            return redirect()->route('shifts.show', $shift)->with('error', 'Shift ini sudah ditutup.');
        }

        $difference = (float) $closed->cash_difference;
        AuditLog::record('shift_closed', 'Menutup shift, selisih kas ' . CashShift::signedRupiah($difference), $closed,
            null, ['expected_cash' => $closed->expected_cash, 'counted_cash' => $closed->counted_cash, 'cash_difference' => $closed->cash_difference]);

        $message = $difference == 0
            ? 'Shift ditutup. Uang di laci sesuai.'
            : 'Shift ditutup dengan selisih kas ' . CashShift::signedRupiah($difference) . '.';

        return redirect()->route('shifts.show', $closed)->with($difference == 0 ? 'success' : 'warning', $message);
    }

    private function authorizeShift(CashShift $shift): void
    {
        $user = Auth::user();
        abort_if($user->isKasir() && $shift->user_id !== $user->id, 403, 'Anda hanya dapat melihat shift Anda sendiri.');
    }
}
