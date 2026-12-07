<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Support\ActivityLogger;
use Illuminate\Http\Request;

/** سجل الحركات: من فعل ماذا ومتى (آخر 7 أيام) */
class ActivityController extends Controller
{
    public function index(Request $request)
    {
        ActivityLogger::prune();
        $f = $request->only(['actor', 'action', 'type', 'date', 'q']);
        $q = ActivityLog::query()
            ->when($f['actor'] ?? null, function ($w, $v) {
                [$t, $id] = array_pad(explode(':', $v, 2), 2, null);
                $w->where('actor_type', $t)->where('actor_id', $id);
            })
            ->when($f['action'] ?? null, fn ($w, $v) => $w->where('action', $v))
            ->when($f['type'] ?? null, fn ($w, $v) => $w->where('subject_type', $v))
            ->when($f['date'] ?? null, fn ($w, $v) => $w->whereDate('created_at', $v))
            ->when($f['q'] ?? null, fn ($w, $v) => $w->where(fn ($x) => $x->where('description', 'like', "%{$v}%")->orWhere('actor_name', 'like', "%{$v}%")));

        return view('admin.activity.index', [
            'logs' => (clone $q)->latest('id')->paginate(50)->withQueryString(),
            'total' => (clone $q)->count(),
            'f' => $f,
            'actors' => ActivityLog::whereNotNull('actor_id')->select('actor_type', 'actor_id', 'actor_name')->distinct()->orderBy('actor_name')->get(),
            'types' => ActivityLog::whereNotNull('subject_type')->distinct()->orderBy('subject_type')->pluck('subject_type'),
            'today' => ActivityLog::whereDate('created_at', today())->count(),
            'oldest' => ActivityLog::min('created_at'),
        ]);
    }
}
