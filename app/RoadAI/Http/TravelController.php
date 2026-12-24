<?php

namespace App\RoadAI\Http;

use App\Models\Trip;
use App\Models\User;
use App\RoadAI\Services\Saved;
use App\RoadAI\Services\Trust;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class TravelController
{
    public function index()
    {
        $id=auth()->id();
        $saved=DB::table('ra_saved')->where('user_id',$id)->latest('id')->paginate(24);
        $blocked=Trust::excluded();
        foreach ($saved as $item) {
            $d=decrypt($item->payload);
            $item->label='Больше недоступно';
            $item->url=null;
            if ($item->kind==='trip') {
                $trip=Trip::with(['points','members'])->find($d['target']);
                if ($trip && !in_array($trip->user_id,$blocked) && Gate::allows('view',$trip)) {
                    $item->label=$trip->title().' · '.$trip->departure;
                    $item->url=route('ra.show',$trip);
                }
            } elseif ($item->kind==='person') {
                if (!in_array($d['target'],$blocked) && $person=User::find($d['target'])) {
                    $item->label=$person->name;
                    $item->url=route('ra.person',$person);
                }
            } elseif ($item->kind==='place') {
                $item->label=$d['name'];
                $item->url=route('ra.plan',['place'=>$item->id]);
            } else {
                $item->label=($d['from']??'Откуда угодно').' → '.($d['to']??'Куда угодно').' · '.($d['date']??'Любая дата');
                $item->url=route('ra.drivers',$d);
            }
        }
        $done=Trip::whereNull('cancelled_at')->whereNotNull('completed_at')
            ->where(fn ($q)=>$q->where('user_id',$id)->orWhereHas('members',fn ($m)=>$m->where('user_id',$id)
                ->where('status','accepted')->where(fn ($q)=>$q->whereNotNull('arrival_confirmed_at')->orWhereNull('ra_trips.arrival_requested_at'))));
        $totals=(clone $done)->selectRaw('count(*) as trips, sum(meters) as meters, sum(minutes) as minutes')->first();
        $points=DB::table('ra_points')->whereIn('trip_id',$done->select('id'))->orderByDesc('trip_id')->orderBy('position')
            ->get(['name','lat','lon'])->unique(fn ($p)=>mb_strtolower(trim($p->name)).':'.$p->lat.':'.$p->lon)->values();
        return view('roadai.travel',compact('saved','totals','points'));
    }

    public function save(Request $r)
    {
        $data=$r->validate(['kind'=>'required|in:trip,person,place','target'=>'required_unless:kind,place|integer|min:1',
            'name'=>'required_if:kind,place|string|max:140','lat'=>'required_if:kind,place|numeric|between:-85,85',
            'lon'=>'required_if:kind,place|numeric|between:-180,180']);
        if ($data['kind']==='trip') {
            $trip=Trip::findOrFail($data['target']);
            Gate::authorize('view',$trip);
            abort_if(Trust::blocked($trip->user_id),404);
        } elseif ($data['kind']==='person') {
            abort_if(Trust::blocked($data['target']),404);
            User::findOrFail($data['target']);
        }
        Saved::add($data['kind'],$data);
        return $r->expectsJson()?response()->json(['ok'=>true]):back()->with('ok','Добавлено в избранное.');
    }

    public function remove(int $item)
    {
        abort_unless(DB::table('ra_saved')->where('user_id',auth()->id())->where('id',$item)->delete(),404);
        return back()->with('ok','Запись удалена.');
    }
}
