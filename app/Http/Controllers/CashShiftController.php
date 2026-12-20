<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CashShift;
use App\Models\User;
use App\Notifications\OfflineShiftReviewNotification;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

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

    /**
     * Open a shift. The Kasir page sends JSON with a client_uuid, so a retry never opens a second one.
     * With `offline` the shift was opened in the browser earlier: it keeps the time it was opened
     * and is sent before the sales made in it.
     */
    public function store(Request $request)
    {
        $request->validate([
            'opening_cash' => 'required|numeric|min:0',
            'opening_note' => 'nullable|string|max:500',
            'client_uuid' => 'nullable|uuid',
            'offline' => 'nullable|boolean',
            'opened_at' => 'nullable|date',
        ], [
            'opening_cash.required' => 'Modal awal wajib diisi (isi 0 jika laci kosong).',
        ]);

        $offline = $request->boolean('offline') && $request->filled('client_uuid');
        $openedAt = now();
        $clockWrong = false;
        if ($offline && $request->filled('opened_at')) {
            $sent = Carbon::parse($request->opened_at)->setTimezone(config('app.timezone'));
            $clockWrong = !$sent->between(now()->subDays(30), now()->addMinutes(10));
            $openedAt = $clockWrong ? now() : $sent->min(now());
        }

        [$shift, $result] = DB::transaction(function () use ($request, $openedAt) {
            // Lock the cashier's row so a double click can't open two shifts
            User::whereKey(Auth::id())->lockForUpdate()->first();

            $uuid = $request->client_uuid;
            if ($uuid && ($sent = CashShift::where('client_uuid', $uuid)->first())) {
                return [$sent, 'repeat'];
            }
            if ($open = CashShift::openFor(Auth::id())) {
                return [$open, 'exists'];
            }

            return [CashShift::create([
                'client_uuid' => $uuid,
                'user_id' => Auth::id(),
                'status' => 'open',
                'opened_at' => $openedAt,
                'opening_cash' => $request->opening_cash,
                'opening_note' => $request->opening_note,
            ]), 'opened'];
        });
        abort_if($shift->user_id !== Auth::id(), 409, 'Kode shift sudah dipakai kasir lain.');

        $cash = 'Rp ' . number_format((float) $request->opening_cash, 0, ',', '.');
        if ($result === 'opened') {
            AuditLog::record('shift_opened', "Membuka shift dengan modal {$cash}"
                . ($offline ? ' (dibuka offline ' . $shift->opened_at->format('d/m/Y H:i') . ')' : ''), $shift);
            if ($clockWrong) {
                $this->notifyReview($shift, 'Jam perangkat salah saat shift dibuka offline, jadi dicatat dengan jam pengiriman. Periksa jam di perangkat kasir.');
            }
        } elseif ($result === 'exists' && $offline && Cache::add('offline_shift_' . $request->client_uuid, true, now()->addDays(30))) {
            $this->notifyReview($shift, 'Membuka shift offline ' . $openedAt->format('d/m/Y H:i') . " dengan modal {$cash}, padahal shift "
                . $shift->opened_at->format('d/m/Y H:i') . ' belum ditutup. Shift baru tidak dibuat; periksa hitungan kasnya.');
        }

        if ($request->expectsJson()) {
            $refused = $result === 'exists' && !$offline;

            return response()->json([
                'success' => !$refused,
                'message' => $refused ? 'Anda masih punya shift yang terbuka, jadi shift itu yang dipakai.' : 'Shift dibuka. Selamat bekerja!',
                'shift' => CashShift::stateFor(Auth::id()),
            ], $refused ? 409 : 200);
        }

        if ($result === 'exists') {
            return redirect()->route('shifts.index')->with('error', 'Anda masih punya shift yang terbuka. Tutup dulu sebelum membuka shift baru.');
        }

        return redirect()->route('kasir.index')->with('success', 'Shift dibuka. Selamat bekerja!');
    }

    private function notifyReview(CashShift $shift, string $issue): void
    {
        try {
            User::whereIn('role', ['admin', 'superadmin'])->where('is_active', true)->where('approval_status', 'approved')->get()
                ->each(fn (User $user) => $user->notify(new OfflineShiftReviewNotification($shift, $issue)));
        } catch (\Exception $e) {
            // The shift is already saved; a notification problem must not turn it into an error
            Log::error('Offline shift notification failed: ' . $e->getMessage());
        }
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
