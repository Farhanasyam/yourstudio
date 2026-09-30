<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;

/** Audit log, read only (Super Admin). */
class AuditLogController extends Controller
{
    public function index(Request $request)
    {
        // Subject filter uses the short class name in the URL
        $subjects = collect(AuditLog::SUBJECTS)->mapWithKeys(fn ($label, $class) => [class_basename($class) => $label]);

        $query = AuditLog::with('user:id,name,role')->orderByDesc('id');

        if ($request->filled('user_id')) {
            $query->where('user_id', $request->user_id);
        }
        if ($request->filled('event')) {
            $query->where('event', $request->event);
        }
        if ($request->filled('subject') && $subjects->has($request->subject)) {
            $query->where('auditable_type', 'App\\Models\\' . $request->subject);
        }
        if ($request->filled('start_date')) {
            $query->whereDate('created_at', '>=', $request->start_date);
        }
        if ($request->filled('end_date')) {
            $query->whereDate('created_at', '<=', $request->end_date);
        }
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('description', 'like', "%{$search}%")
                  ->orWhere('subject_label', 'like', "%{$search}%")
                  ->orWhere('ip_address', 'like', "%{$search}%");
            });
        }

        $logs = $query->paginate(30)->withQueryString();
        $users = User::orderBy('name')->pluck('name', 'id');

        return view('pages.audit-logs.index', compact('logs', 'users', 'subjects'));
    }
}
