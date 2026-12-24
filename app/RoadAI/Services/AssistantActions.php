<?php

namespace App\RoadAI\Services;

use App\Models\Car;
use Illuminate\Support\Arr;

final class AssistantActions
{
    private array $state;
    private array $changes;
    private string $text;

    public function __construct(private string $key, string $prompt, private string $city)
    {
        $this->text = mb_strtolower(trim($prompt));
        $this->changes = TravelIntent::read($prompt);
        $this->state = session($key, []);
    }

    private function save(array $state): void
    {
        $this->state = $state;
        session()->put($this->key, $state);
    }

    private function reply(string $answer, array $extra=[]): array
    {
        return $extra + ['answer'=>$answer,'points'=>[],'source'=>'VPut'];
    }

    public function local(): ?array
    {
        $s=$this->text;
        if (preg_match('/^(сбрось фильтры|сначала|начать заново|новый поиск)[.!]?$/u',$s)) {
            $this->save([]);
            return $this->reply('Условия сброшены. Откуда и куда едем?');
        }
        $mode=$this->state['mode']??null;
        $pair=isset($this->changes['from'],$this->changes['to']);
        $search=preg_match('/(?:найди|поищи|покажи|ищу|подбери|есть ли|нуж(?:на|ен|ны)|хочу найти).{0,55}(?:поездк|водител|попутк|попутчи|машин[ау]|мест[ао])|еду пассажиром|ищу как пассажир/u',$s);
        $plan=preg_match('/без платн|через |бензин|топлив|маршрут|на сво[её]й|за рул[её]м|гараж|расход топлив|сколько.*бензин/u',$s);
        if ($search && !$pair && config('roadai.yandex_ai_key') && config('roadai.yandex_ai_folder')
            && preg_match('/\b(?:из|до|в)\s+\pL+/u',$s) && !$mode) {
            // Let the model inflect towns outside the local dictionary.
            return null;
        }
        if ($search && preg_match('/без платн/u',$s)) {
            return $this->reply('У опубликованных поездок нельзя надёжно проверить объезд платных дорог. Могу построить собственный маршрут с объездом или поискать без этого условия.');
        }
        if (!$plan && ($search || ($pair && (isset($this->changes['seats']) || isset($this->changes['options']) || preg_match('/хочу (?:в |уехать|завтра|поехать)|подвез|подброс/u',$s)))
            || ($mode==='search' && ($this->changes || preg_match('/ещ[её] варианты|повтори поиск|обнови поездки/u',$s)) && !preg_match('/погод|экскурси|достопримечательн/u',$s)))) {
            return $this->search([]);
        }
        if ($mode==='search' && !$plan && !empty($this->state['missing']) && mb_strlen($s)<70) {
            $point=CityPair::contextPair('из '.$s)[0]??null;
            if ($point) return $this->search([$this->state['missing']=>$point['name']]);
        }
        $edit=preg_match('/через |зае(?:хать|дем|дь|зжай) |добавь остановку|без платн|гараж|поменяй машин|смени авто|сколько (?:выйдет|стоит)|рассчитай|посчитай|бензин|топлив/u',$s);
        if ($mode==='plan' && !empty($this->state['chooseCar']) && preg_match('/^(привет|спасибо|как дела|помощь)/u',$s)) return null;
        if (($mode==='plan' && ($edit || isset($this->changes['seats']) || isset($this->changes['avoid']) || isset($this->state['chooseCar'])))
            || ($pair && $edit) || ($mode==='search' && $plan)) {
            return $this->plan();
        }
        return null;
    }

    public function search(array $proposed): array
    {
        $old=$this->state['filters']??[];
        if (preg_match('/новый поиск|заново/u',$this->text)) $old=[];
        if (!$old && !empty($this->state['points'])) {
            $p=$this->state['points'];
            $old=['from'=>$p[0]['name'],'to'=>end($p)['name']];
        }
        $changes=array_replace_recursive($proposed,$this->changes);
        if (!empty($changes['group_limit'])) {
            // Keep the new direction and passenger count until clarification.
            unset($changes['max_price'],$old['max_price']);
        }
        $opts=array_fill_keys($old['amenities']??[],true);
        foreach ($changes['options']??[] as $name=>$yes) $opts[$name]=$yes;
        $filters=array_replace($old,Arr::only($changes,['from','to','date','depart','seats','max_price','sort']));
        $filters['amenities']=array_keys(array_filter($opts));
        $filters['from']??=$this->city;
        $filters['seats']??=1;
        $filters=array_filter($filters,fn($v)=>$v!==null && $v!=='' && $v!==[]);
        $save=['mode'=>'search','filters'=>$filters];
        foreach (['from'=>'Откуда выезжаем?', 'to'=>'В какой город хотите поехать?'] as $key=>$question) {
            if (empty($filters[$key])) {
                $this->save($save+['missing'=>$key]);
                return $this->reply($question.' Например, «из Тюмени в Екатеринбург».');
            }
        }
        if (RouteEnds::same($filters['from'],$filters['to'])) return $this->reply('Укажите разные города посадки и высадки.');
        if ($filters['seats']<1 || $filters['seats']>12) return $this->reply('Сколько нужно пассажирских мест? Можно выбрать от 1 до 12.');
        if (isset($filters['date']) && ($filters['date']==='invalid' || $filters['date']<today(config('roadclub.zone'))->toDateString())) return $this->reply('Проверьте дату выезда. Напишите, например, «завтра» или «25.12».');
        if (isset($filters['max_price']) && ($filters['max_price']<1 || $filters['max_price']>1000000)) return $this->reply('Укажите лимит от 1 до 1 000 000 ₽ на человека.');
        $this->save($save);
        if (!empty($changes['group_limit'])) {
            return $this->reply('Поиск принимает лимит на человека. Уточните сумму на одного пассажира, например «до 500 рублей с человека».');
        }
        $n=$filters['seats'];
        $query=RideSearch::query($filters,auth()->id())->with(['points','members','estimate','owner'])
            ->whereHas('estimate')->whereDoesntHave('members',fn($m)=>$m->where('user_id',auth()->id())->whereIn('status',['accepted','pending']));
        $rides=[];
        foreach ($query->orderBy('departure')->orderBy('leave_time')->orderBy('id')->limit(3)->get() as $trip) {
            $a=intdiv((int)$trip->matched_leg,100);
            $b=$trip->matched_leg%100;
            $shares=array_slice($trip->cost($n)['shares'],-$n);
            $rides[]=[
                'route'=>$trip->points[$a]->name.' → '.$trip->points[$b]->name,
                'when'=>$trip->departureTime()->format('d.m.Y H:i').($a ? ' · старт маршрута' : ''),
                'driver'=>$trip->owner->name,'vehicle'=>$trip->vehicle,
                'free'=>$trip->freeSeats($a,$b),'total'=>array_sum($shares),'seats'=>$n,
                'tollKnown'=>$trip->tollKnown(),
                'url'=>route('ra.show',[$trip,'pickup'=>$a,'dropoff'=>$b,'seats_count'=>$n]),
            ];
        }
        $labels=[$filters['from'].' → '.$filters['to'],'мест · '.$n];
        if (isset($filters['date'])) $labels[]=\Carbon\Carbon::parse($filters['date'])->format('d.m.Y');
        if (isset($filters['depart'][0])) $labels[]=TravelIntent::PERIODS[$filters['depart'][0]];
        if (isset($filters['max_price'])) $labels[]='до '.$filters['max_price'].' ₽ с человека';
        foreach ($filters['amenities']??[] as $a) $labels[]=TravelIntent::OPTIONS[$a];
        if (($filters['sort']??'')==='price') $labels[]='сначала дешевле';
        $message=$rides ? 'Подходящие поездки. Сумма рассчитана для вашей группы и может измениться.' :
            'Свободных поездок по этим условиям пока нет. Попробуйте «любая дата» или «без лимита».';
        return $this->reply(implode(' · ',$labels)."\n".$message,['rides'=>$rides,'filters'=>$filters,'searchUrl'=>route('ra.drivers',$filters)]);
    }

    public function rememberRoute(array $points): array
    {
        $settings=['crew'=>max(1,min(20,$this->changes['seats']??1)),'avoid'=>$this->changes['avoid']??false];
        if (!empty($this->changes['date']) && $this->changes['date']!=='invalid') $settings['departure']=$this->changes['date'];
        $this->save(['mode'=>'plan','points'=>$points,'settings'=>$settings]);
        return $settings;
    }

    private function plan(): array
    {
        $s=$this->text;
        $prev=$this->state;
        $points=$prev['points']??[];
        $pair=CityPair::contextPair($s);
        if (!$points && isset($prev['filters']['from'],$prev['filters']['to'])) {
            $points=CityPair::read($prev['filters']['from'].' → '.$prev['filters']['to']);
        }
        if (isset($this->changes['from'],$this->changes['to'])) $points=CityPair::read($this->changes['from'].' → '.$this->changes['to']);
        if (!$points && isset($pair[1]) && $this->city) $points=CityPair::read($this->city.' → '.$pair[1]['name']);
        if (count($points)<2) return $this->reply('Укажите начало и конец маршрута, например «Тюмень → Екатеринбург».');
        if (preg_match('/(?:через|заехать в|заедем в|заезжай в|добавь остановку в)\s+(.+)/u',$s,$m)) {
            $stop=CityPair::contextPair('в '.$m[1])[1]??null;
            if (!$stop) return $this->reply('Не нашёл остановку в справочнике. Добавьте её на карте.',['points'=>$points,'settings'=>$prev['settings']??[]]);
            if (count($points)>=8 || in_array($stop['name'],array_column($points,'name'),true)) return $this->reply('Точка уже в маршруте или достигнут предел в восемь точек.');
            array_splice($points,-1,0,[$stop]);
        }
        $settings=$prev['settings']??['crew'=>$prev['filters']['seats']??1,'avoid'=>false];
        $date=$this->changes['date']??$prev['filters']['date']??null;
        if ($date && $date!=='invalid') $settings['departure']=$date;
        if (isset($this->changes['seats'])) $settings['crew']=$this->changes['seats'];
        if ($settings['crew']<1 || $settings['crew']>20) return $this->reply('Укажите от 1 до 20 участников вместе с водителем.');
        $settings['avoid']=$this->changes['avoid']??$settings['avoid'];
        $lines=[implode(' → ',array_column($points,'name')),'Человек с водителем · '.$settings['crew']];
        if ($settings['avoid']) $lines[]='Запрошен объезд платных дорог. Возможность объезда проверит маршрутизатор.';
        $cars=Car::where('user_id',auth()->id())->orderBy('id')->get();
        $car=$cars->first(fn($c)=>mb_strlen($c->model)>1 && mb_stripos($s,$c->model)!==false);
        if (!$car && preg_match('/поменяй|смени/u',$s) && isset($settings['vehicle']) && $cars->count()===2) {
            $car=$cars->first(fn($item)=>$item->id!==$settings['vehicle']);
        }
        if (!$car && !preg_match('/поменяй|смени/u',$s)) $car=$cars->firstWhere('id',$settings['vehicle']??0);
        if (!$car && $cars->count()===1) $car=$cars->first();
        unset($settings['vehicle']);
        $state=['mode'=>'plan','points'=>$points,'settings'=>$settings];
        if (!$car && $cars->count()>1) {
            $lines[]='Какую машину взять из гаража? Напишите модель: '.$cars->pluck('model')->implode(', ').'.';
            $state['chooseCar']=true;
        } elseif (!$car) {
            $lines[]='Для расчёта топлива добавьте машину в гараж или укажите расход в планировщике.';
        } else {
            $settings['vehicle']=$car->id;
            $state['settings']=$settings;
            $lines[]=$car->model.' · '.$car->fuel.' · '.(float)$car->consumption.' л/100 км';
            if ($car->passenger_capacity!==null && $settings['crew']>$car->passenger_capacity+1) {
                $lines[]='В этой машине недостаточно мест для всех участников.';
            } else {
                $lines[]=$this->estimate($points,$settings,$car);
            }
        }
        $this->save($state);
        return $this->reply(implode("\n",$lines),compact('points','settings'));
    }

    private function estimate(array $points,array $settings,Car $car): string
    {
        $price=app(FuelPrices::class)->cachedForCity($points[0]['name']);
        $grade=match($car->fuel) {'Дизель','ДТ'=>'diesel',default=>str_replace('АИ-','',$car->fuel)};
        $rub=$price['prices'][$grade]??null;
        if (!$rub || !$car->consumption) return 'Нет свежей цены или расхода для расчёта. Уточните данные в планировщике.';
        try {
            $route = RoutePlans::get(app(RoadNetwork::class), $points, $settings['avoid'])[0];
            $meters = $route['meters'];
        } catch (\Throwable) {
            return 'Не удалось подтвердить дорожный маршрут. Проверьте его на карте.';
        }
        if (!$meters || $meters>20000000) return 'Расстояние вне диапазона расчёта.';
        $c=Budget::calculate(['consumption'=>$car->consumption,'price'=>(int)round($rub*100),'factor'=>1,'days'=>1,'food'=>0,'nights'=>0,'rooms'=>1,'night'=>0,'toll'=>(int) round(($route['toll_rub'] ?? 0)*100),'extra'=>0],(int)$meters,$settings['crew']);
        $money=fn($v)=>number_format($v/100,2,',',' ').' ₽';
        $share=$money(min($c['shares']));
        if (min($c['shares'])!==max($c['shares'])) $share.='–'.$money(max($c['shares']));
        $label = isset($route['toll_rub']) ? 'Топливо '.$money($c['fuel']).', дороги '.$money($c['toll']).'. Итого' : 'Только топливо';
        return 'Около '.round($meters/1000,1).' км · '.round($c['litres'],1).' л по '.$rub.' ₽/л ('.$price['region'].', '.$price['date'].'). '.$label.' ≈ '.$money($c['total']).', с человека '.$share.'.';
    }
}
