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

    public function list()
    {
        $threads = Conversation::visible()->with(['trip.points', 'trip.owner:id,name', 'user:id,name'])
            ->where(fn ($q) => $q->whereIn('status', ['pending', 'accepted'])->orWhereHas('messages'))
            ->withCount(['messages as unread' => fn ($q) => $q->mine()->whereNull('read_at')])
            ->withMax('messages', 'id')
            ->orderByDesc('messages_max_id')->orderByDesc('id')->paginate(20);

        return view('roadai.inbox.list', compact('threads'));
    }
}
