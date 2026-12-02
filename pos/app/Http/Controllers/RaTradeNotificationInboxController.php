<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RaTradeNotificationInboxController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless($user && $user->ra_status === 'active' && !$user->trashed(), 403);
        abort_unless(in_array($user->ra_role, ['owner', 'manager'], true) && $user->ra_shop_id, 403);
        $shop = (int) $user->ra_shop_id;
        abort_unless(DB::table('ra_shops')->where('id', $shop)->where('status', 'approved')->exists(), 403);
        $providerIds = DB::table('ra_trade_provider_applications')
            ->where('ra_shop_id', $shop)->where('status', 'approved')->pluck('id')->all();
        $filter = $request->query('filter', 'unread');
        if (!in_array($filter, ['unread', 'all', 'read'], true)) $filter = 'unread';
        $direction = $request->query('direction', 'all');
        if (!in_array($direction, ['all', 'sender', 'provider'], true)) $direction = 'all';
        $items = DB::table('ra_trade_job_notifications as n')
            ->join('ra_trade_jobs as j', 'j.id', '=', 'n.job_id')
            ->select('n.id', 'n.job_id', 'n.title', 'n.message', 'n.created_at', 'n.read_at', 'n.recipient_shop_id', 'n.recipient_provider_application_id');
        if ($direction === 'sender') {
            $items->where('n.recipient_shop_id', $shop)->where('j.sender_shop_id', $shop);
        } elseif ($direction === 'provider') {
            $items->whereIn('n.recipient_provider_application_id', $providerIds ?: [-1])
                ->whereIn('j.provider_application_id', $providerIds ?: [-1]);
        } else {
            $items->where(function ($q) use ($shop, $providerIds) {
                $q->where(function ($x) use ($shop) { $x->where('n.recipient_shop_id', $shop)->where('j.sender_shop_id', $shop); })
                    ->orWhere(function ($x) use ($providerIds) { $x->whereIn('n.recipient_provider_application_id', $providerIds ?: [-1])->whereIn('j.provider_application_id', $providerIds ?: [-1]); });
            });
        }
        if ($filter === 'unread') $items->whereNull('n.read_at');
        if ($filter === 'read') $items->whereNotNull('n.read_at');
        $notifications = $items->orderByDesc('n.id')->paginate(30)->withQueryString();
        return view('ra.trade.notification_inbox', compact('notifications', 'filter', 'direction'));
    }
}
