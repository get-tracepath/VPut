<?php

namespace App\RoadAI\Http;

use App\RoadAI\Models\Conversation;
use App\RoadAI\Models\InboxItem;
use Illuminate\Http\Request;

class InboxController
{
    public function counts()
    {
        return response()->json(InboxItem::totals());
    }

    public function index(Request $r)
    {
        $unread = $r->boolean('unread');
        $items = InboxItem::mine()->alerts()->with(['sender:id,name', 'trip.points'])
            ->when($unread, fn ($q) => $q->whereNull('read_at'))->orderByDesc('id')->paginate(15)->withQueryString();

        return view('roadai.inbox.index', compact('items', 'unread'));
    }

    public function read(Request $r)
    {
        $data = $r->validate(['through' => 'required|integer|min:1']);
        InboxItem::mine()->alerts()->whereNull('read_at')->where('id', '<=', $data['through'])->update(['read_at' => now()]);

        return to_route('ra.notifications')->with('ok', 'Уведомления отмечены прочитанными.');
    }

    public function open(int $item)
    {
        $row = InboxItem::mine()->alerts()->findOrFail($item);
        if (! $row->read_at) {
            $row->update(['read_at' => now()]);
        }
        $trip = $row->trip;
        if ($row->kind === 'proposal') return to_route('ra.group',$trip);
        if (in_array($row->kind,['match','invitation'],true)) {
            return $trip && $trip->status === 'open' && $trip->isUpcoming() && !\App\RoadAI\Services\Trust::blocked($trip->user_id)
                ? to_route('ra.show',$trip) : to_route('ra.drivers');
        }
        if (in_array($row->kind, ['trip_started', 'arrival_requested', 'arrival_reminder', 'arrival_confirmed', 'arrival_disputed', 'arrival_resolved', 'trip_completed'], true)) {
            return redirect()->to(route('ra.show', $trip).($row->kind === 'trip_completed' ? '#reviews-trip' : '#lifecycle'));
        }
        if ($row->kind === 'review') {
            return redirect()->to(route('ra.account').'#reviews');
        }
        if (in_array($row->kind, ['declined', 'closed'], true)) {
            return to_route('ra.drivers');
        }
        if ($row->kind === 'accepted' && $row->member_id) {
            return to_route('ra.chat', $row->member_id);
        }
        if ($trip->user_id == auth()->id()) {
            return redirect()->to(route('ra.show', $trip).($row->member_id ? '#member-'.$row->member_id : '#crew'));
        }

        return to_route('ra.account');
    }

    public function list(Request $r)
    {
        $side = $r->validate(['side' => 'nullable|in:in,out'])['side'] ?? 'in';

        $dialogQuery = trim($r->validate(['q' => 'nullable|string|max:100'])['q'] ?? '');

        return view('roadai.people', ['side' => $side, 'dialogQuery' => $dialogQuery, 'threads' => Conversation::sidebar($dialogQuery)->withQueryString()]);
    }
}

