<?php

namespace App\RoadAI\Services;

use App\Models\Trip;

final class RideSearch
{
    // Encode the pair in one scalar so pagination retains one row per trip.
    public static function query(array $filters, int $viewer)
    {
        $sql = "select a.position*100+b.position from ra_points a join ra_points b
            on a.trip_id=b.trip_id and a.position<b.position where a.trip_id=ra_trips.id";
        $params = [];
        foreach (['from'=>'a','to'=>'b'] as $side=>$alias) {
            if (filled($filters[$side] ?? null)) {
                $sql .= " and $alias.name like ? escape '!'";
                $params[] = '%'.strtr($filters[$side],['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
            } else {
                $sql .= $side === 'from' ? ' and a.position=0' :
                    ' and b.position=(select max(z.position) from ra_points z where z.trip_id=a.trip_id)';
            }
        }
        $sql .= " and not exists (select 1 from ra_points p where p.trip_id=a.trip_id
            and p.position>=a.position and p.position<b.position
            and ra_trips.seats - (select coalesce(sum(m.seats_count),0) from ra_members m
                where m.trip_id=p.trip_id and m.status='accepted' and m.pickup<=p.position and m.dropoff>p.position) < ?)
            order by a.position,b.position desc limit 1";
        $params[] = (int)($filters['seats'] ?? 1);
        $base=Budget::prospectiveShareSql();
        $fare=str_replace('a.position*100+b.position','greatest(1,round(ra_trips.seat_price*(b.route_ppm-a.route_ppm)/1000000))',$sql);
        $price="if(ra_trips.by_distance,($fare),$base)";
        $bindings=[...$params,$viewer];
        $query = Trip::query()->select('ra_trips.*')->selectRaw("($sql) as matched_leg", $params)
            ->whereRaw("($sql) is not null", $params)->distinctEnds()
            ->whereNotIn('user_id', Trust::excluded($viewer))->where('user_id','!=',$viewer)
            ->where('status','open')->upcoming();
        if (! empty($filters['date'])) {
            $query->whereDate('departure', $filters['date']);
        }
        $options = ['smoke' => 'Не курить', 'pets' => 'Можно с животными', 'ac' => 'Есть кондиционер', 'luggage' => 'Большой багаж', 'seat' => 'Есть детское кресло'];
        foreach ($filters['amenities'] ?? [] as $key) {
            $query->where('conditions->'.$key, $options[$key]);
        }
        if (! empty($filters['verified'])) {
            $query->whereIn('user_id', \App\RoadAI\Models\Identity::where('license', 'approved')->select('user_id'));
        }
        if (! empty($filters['depart'])) {
            $query->where(function ($times) use ($filters) {
                foreach ($filters['depart'] as $period) {
                    $times->orWhere(fn ($q) => match ($period) {
                        'morning' => $q->whereTime('leave_time', '>=', '06:00')->whereTime('leave_time', '<', '12:00'),
                        'day' => $q->whereTime('leave_time', '>=', '12:00')->whereTime('leave_time', '<', '18:00'),
                        'evening' => $q->where(fn ($v) => $v->whereTime('leave_time', '>=', '18:00')->orWhereTime('leave_time', '<', '06:00')),
                    });
                }
            });
        }
        if (($filters['sort']??null)==='price') $query->orderByRaw($price,$bindings);
        if (! empty($filters['max_price'])) {
            $query->whereRaw("$price <= ?", [...$bindings, $filters['max_price'] * 100]);
        }
        return $query;
    }
}
