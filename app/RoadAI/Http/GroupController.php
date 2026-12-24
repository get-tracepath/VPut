<?php

namespace App\RoadAI\Http;

use App\Models\Trip;
use App\RoadAI\Services\TripEvents;
use App\RoadAI\Services\Trust;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class GroupController
{
    private function check(Trip $t): void
    {
        Gate::authorize('view',$t);
        abort_if(Trust::blocked($t->user_id),404);
        abort_unless($t->user_id==auth()->id() || $t->accepted()->contains('user_id',auth()->id()),403);
    }

    public function invite(Request $request, Trip $trip)
    {
        $target=(int)$request->validate(['person'=>'required|integer|exists:users,id'])['person'];
        DB::transaction(function () use ($trip,$target) {
            $t=Trip::lockForUpdate()->findOrFail($trip->id);
            Gate::authorize('manage',$t);
            \App\RoadAI\Models\Identity::requirePhone();
            abort_if($target===auth()->id() || Trust::blocked($target),403);
            abort_unless($t->status==='open' && $t->isUpcoming() && $t->freeSeats()>0,409);
            abort_if($t->members()->where('user_id',$target)->exists(),409);
            if (!DB::table('ra_inbox')->where(['user_id'=>$target,'trip_id'=>$t->id,'kind'=>'invitation'])->exists()) {
                TripEvents::emit($t,'invitation',$target);
            }
        });
        return back()->with('ok','Приглашение обработано. Для участия нужна заявка пассажира.');
    }

    public function index(Trip $trip)
    {
        $this->check($trip);
        $items=DB::table('ra_proposals as p')->join('users as u','u.id','=','p.user_id')
            ->where('p.trip_id',$trip->id)->whereNotIn('p.user_id',Trust::excluded())
            ->select('p.*','u.name')->selectSub(DB::table('ra_votes')->whereColumn('proposal_id','p.id')->selectRaw('count(*)'),'votes')
            ->latest('p.id')->paginate(30);
        $total=DB::table('ra_proposals')->where(['trip_id'=>$trip->id,'state'=>'approved','kind'=>'expense'])->sum('amount');
        return view('roadai.group',compact('trip','items','total'));
    }

    public function store(Request $r,Trip $trip)
    {
        $d=$r->validate(['kind'=>'required|in:stop,hotel,expense,note','body'=>'required|string|max:400',
            'amount'=>'nullable|required_if:kind,expense|integer|between:1,1000000']);
        DB::transaction(function () use ($trip,$d) {
            $t=Trip::lockForUpdate()->findOrFail($trip->id);
            $this->check($t);
            abort_unless($t->state()==='active',409);
            DB::table('ra_proposals')->insert(['trip_id'=>$t->id,'user_id'=>auth()->id(),'kind'=>$d['kind'],
                'amount'=>$d['kind']==='expense'?100*$d['amount']:null,'body'=>encrypt($d['body']),
                'state'=>$d['kind']==='note'?'posted':'pending','created_at'=>now(),'updated_at'=>now()]);
            if ($t->user_id!=auth()->id()) TripEvents::emit($t,'proposal',$t->user_id);
        });
        return back()->with('ok','Добавлено в общий план.');
    }

    public function decide(Request $r,Trip $trip,int $id)
    {
        $action=$r->validate(['action'=>'required|in:vote,approved,declined'])['action'];
        DB::transaction(function () use ($trip,$id,$action) {
            $t=Trip::lockForUpdate()->findOrFail($trip->id);
            $this->check($t);
            abort_unless($t->state()==='active',409);
            $q=DB::table('ra_proposals')->where(['trip_id'=>$t->id,'id'=>$id,'state'=>'pending']);
            $item=$q->first();
            abort_unless($item && !Trust::blocked($item->user_id),404);
            if ($action==='vote') {
                $key=['user_id'=>auth()->id(),'proposal_id'=>$id];
                if (!DB::table('ra_votes')->where($key)->delete()) DB::table('ra_votes')->insert($key);
                return;
            }
            Gate::authorize('manage',$t);
            $q->update(['state'=>$action,'updated_at'=>now()]);
        });
        return back();
    }
}
