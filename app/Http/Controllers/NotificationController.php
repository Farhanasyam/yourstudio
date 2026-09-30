<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Models\SystemSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class NotificationController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'approved']);
    }
    public function index()
    {
        $user = Auth::user();
        $notifications = $user->notifications()->paginate(20);
        $stockAlert = self::stockAlert();

        return view('pages.notifications.index', compact('notifications', 'stockAlert'));
    }

    public function markAsRead($id)
    {
        $user = Auth::user();
        $notification = $user->notifications()->findOrFail($id);
        
        $notification->markAsRead();
        
        // Redirect ke URL yang ada di notification data
        $actionUrl = $notification->data['action_url'] ?? route('notifications.index');
        
        return redirect($actionUrl);
    }

    public function markAsReadAjax(Request $request, $id)
    {
        $user = Auth::user();
        $notification = $user->notifications()->findOrFail($id);
        
        $notification->markAsRead();
        
        return response()->json([
            'success' => true,
            'action_url' => $notification->data['action_url'] ?? null
        ]);
    }

    public function markAllAsRead()
    {
        $user = Auth::user();
        $user->unreadNotifications->markAsRead();
        
        return response()->json(['success' => true]);
    }

    public function getUnreadCount()
    {
        $user = Auth::user();
        // The stock alert counts as one item while it lasts
        $count = $user->unreadNotifications()->count() + (self::stockAlert() ? 1 : 0);

        return response()->json(['count' => $count]);
    }

    public function getNotifications()
    {
        $user = Auth::user();
        $notifications = $user->unreadNotifications()->latest()->take(5)->get();

        return response()->json(['notifications' => $notifications, 'stock_alert' => self::stockAlert()]);
    }

    /**
     * Current low / out of stock items, for admins. Unlike the low stock notification (sent once
     * when a sale takes an item below its minimum), this reflects the stock right now, so it also
     * covers items imported or adjusted to zero, and goes away once the items are restocked.
     * Same definition as the dashboard: at or below the item's minimum stock.
     */
    public static function stockAlert(): ?array
    {
        $user = Auth::user();
        if (!$user || !$user->canManageItems() || !SystemSetting::get('enable_low_stock_notification', true)) {
            return null;
        }

        $low = Item::whereColumn('stock_quantity', '<=', 'minimum_stock')->count();
        if ($low === 0) {
            return null;
        }
        $out = Item::where('stock_quantity', '<=', 0)->count();

        return [
            'title' => $out > 0 ? 'Stok Perlu Diisi' : 'Stok Menipis',
            'message' => $out > 0
                ? "{$out} barang habis" . ($low > $out ? ' dan ' . ($low - $out) . ' barang menipis' : '') . '. Segera catat stok masuk.'
                : "{$low} barang stoknya di bawah batas minimum.",
            'low_count' => $low,
            'out_count' => $out,
            'action_url' => route('items.index', ['stock_status' => $out > 0 ? 'out_of_stock' : 'low_stock']),
        ];
    }
}
