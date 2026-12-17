<?php

namespace App\Http\Controllers;

use App\Models\PushDelivery;
use App\Models\PushDevice;
use App\Models\PushMessage;
use App\Services\Push\FcmClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Pemantauan pengiriman push: ringkasan, filter, dan detail per perangkat. */
final class PushLogController
{
    public function index(Request $request, FcmClient $fcm): View
    {
        $filters = $request->validate([
            'status' => 'nullable|in:'.implode(',', PushMessage::STATUSES),
            'category' => 'nullable|in:task,sla,escalation,test',
            'level' => 'nullable|in:L1,L2,L3,L4',
            'q' => 'nullable|string|max:100',
            'from' => 'nullable|date',
            'to' => 'nullable|date',
        ]);

        $from = isset($filters['from']) ? now()->parse($filters['from'])->startOfDay() : now()->subDays(6)->startOfDay();
        $to = isset($filters['to']) ? now()->parse($filters['to'])->endOfDay() : now()->endOfDay();

        $base = PushMessage::query()->whereBetween('push_messages.created_at', [$from, $to]);

        $summary = (clone $base)->select('status', DB::raw('COUNT(*) as total'))->groupBy('status')->pluck('total', 'status');
        $byLevel = (clone $base)->whereNotNull('level')->select('level', DB::raw('COUNT(*) as total'))->groupBy('level')->pluck('total', 'level');
        $opened = (clone $base)->whereNotNull('opened_at')->count();

        $messages = (clone $base)
            ->with(['user:id_user,name,username,role_id', 'deliveries.device:id,platform,user_agent'])
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['category'] ?? null, fn ($q, $category) => $q->where('category', $category))
            ->when($filters['level'] ?? null, fn ($q, $level) => $q->where('level', $level))
            ->when($filters['q'] ?? null, function ($q, $term) {
                $q->where(fn ($w) => $w->where('title', 'like', "%{$term}%")->orWhere('body', 'like', "%{$term}%")
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$term}%")->orWhere('username', 'like', "%{$term}%")));
            })
            ->latest('id')
            ->paginate(50)
            ->withQueryString();

        $devices = [
            'active' => PushDevice::active()->count(),
            'users' => PushDevice::active()->distinct()->count('user_id'),
            'revoked_7d' => PushDevice::whereNotNull('revoked_at')->where('revoked_at', '>=', now()->subDays(7))->count(),
            'failed_24h' => PushDelivery::where('status', '!=', 'sent')->where('attempted_at', '>=', now()->subDay())->count(),
        ];

        return view('admin.push-log.index', [
            'messages' => $messages,
            'summary' => $summary,
            'byLevel' => $byLevel,
            'opened' => $opened,
            'devices' => $devices,
            'filters' => $filters + ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'pushEnabled' => (bool) config('push.enabled'),
            'firebaseConfigured' => $fcm->configured(),
            'lastSlaRun' => PushMessage::whereIn('category', ['sla', 'escalation'])->max('created_at'),
        ]);
    }
}
