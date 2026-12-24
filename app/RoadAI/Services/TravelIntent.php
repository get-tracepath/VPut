<?php

namespace App\RoadAI\Services;

use Carbon\CarbonImmutable;

/** Parse explicit changes only. Absent fields must not overwrite prior choices. */
final class TravelIntent
{
    private const DAYS = ['понедельник','вторник','сред','четверг','пятниц','суббот','воскресень'];
    private const NUMBERS = [
        'один'=>1,'одна'=>1,'два'=>2,'двое'=>2,'двоих'=>2,'вдвоем'=>2,'двух'=>2,
        'три'=>3,'трое'=>3,'троих'=>3,'втроем'=>3,'трех'=>3,
        'четыре'=>4,'четверо'=>4,'четверых'=>4,'вчетвером'=>4,'пять'=>5,'пятеро'=>5,'шесть'=>6,'шестеро'=>6,
    ];
    public const OPTIONS = ['pets'=>'с питомцем','smoke'=>'без курения','ac'=>'кондиционер','luggage'=>'багаж','seat'=>'детское кресло'];
    public const PERIODS = ['morning'=>'утром','day'=>'днём','evening'=>'вечером или ночью'];

    public static function read(string $prompt): array
    {
        $s = str_replace('ё','е',mb_strtolower(trim($prompt)));
        $data = [];
        // A via point must not replace the destination from the previous turn.
        $routeText=preg_replace('/(?:заехать в|заедем в|заезжай в|добавь остановку в)\s+[\pL-]+/u','',$s);
        $pair = CityPair::contextPair($routeText);
        if (preg_match('/(?<!\pL)([\pL-]+)\s*(?:→|->|—|–|\s-\s)\s*([\pL-]+)/u',$s,$m)) {
            $pair = CityPair::read($m[1].' → '.$m[2]) ?: $pair;
        }
        foreach (['from','to'] as $i=>$field) {
            if (isset($pair[$i])) $data[$field] = $pair[$i]['name'];
        }
        $today = CarbonImmutable::today(config('roadclub.zone'));
        if (preg_match('/\b(сегодня|завтра|послезавтра)\b/u',$s,$m)) {
            $data['date'] = $today->addDays(['сегодня'=>0,'завтра'=>1,'послезавтра'=>2][$m[1]])->toDateString();
        } elseif (preg_match('/\b(\d{1,2})[.\/](\d{1,2})(?:[.\/](\d{4}))?\b/u',$s,$m)) {
            $year = (int)($m[3] ?? $today->year);
            if (!checkdate((int)$m[2], (int)$m[1], $year)) $data['date']='invalid';
            else {
                $date=$today->setDate($year,(int)$m[2],(int)$m[1]);
                if (!isset($m[3]) && $date->lt($today)) $date=$date->addYear();
                $data['date']=$date->toDateString();
            }
        } else {
            foreach (self::DAYS as $i=>$day) {
                if (preg_match('/\b'.$day.'(?:у|а|е|ю|ы)?\b/u',$s)) {
                    $delta = ($i+8-$today->dayOfWeekIso)%7;
                    $data['date']=$today->addDays($delta ?: 7)->toDateString();
                    break;
                }
            }
        }
        if (preg_match('/\b(\d{4})-(\d\d)-(\d\d)\b/u',$s,$m)) {
            $data['date']=checkdate((int)$m[2],(int)$m[3],(int)$m[1]) ? $m[0] : 'invalid';
        }
        if (preg_match('/любая дата|любой день|без даты/u',$s)) $data['date']=null;
        if (preg_match('/\b(утр(?:ом|а|о)|днем|вечер(?:ом|а)?|ночью)\b/u',$s,$m)) {
            $data['depart']=[match(mb_substr($m[1],0,2)) {'ут'=>'morning','дн'=>'day',default=>'evening'}];
        }
        if (preg_match('/любое время|время не важно/u',$s)) $data['depart']=[];
        $number = '(\d{1,3}|'.implode('|',array_keys(self::NUMBERS)).')';
        if (preg_match('/\bнас\s+(?:(?:теперь|будет|уже|всего)\s+)*'.$number.'\b/u',$s,$m)
            || preg_match('/\b'.$number.'\s*(?:мест|чел|пассажир)/u',$s,$m)
            || preg_match('/\b(?:на|для)\s+'.$number.'\b(?![.\/]|\s*(?:дн|ден|руб|₽|тыс|км|час|мин|январ|феврал|март|апрел|мая|июн|июл|август|сентябр|октябр|ноябр|декабр|\d))/u',$s,$m)
            || preg_match('/\b(вдвоем|втроем|вчетвером)\b/u',$s,$m)) {
            $data['seats']=self::NUMBERS[$m[1]] ?? (int)$m[1];
        }
        if (preg_match('/(?:не дороже|до|максимум|бюджет(?:ом)?|не больше|лимит)\s*[:=]?\s*(\d{1,7}(?:[ \x{a0}]\d{3})?)(?:\s*(тыс|к\b))?(?![\d.\/]|[ ]*(?:час|дн|км|мест|чел|литр|:))/u',$s,$m)) {
            $data['max_price']=(int)preg_replace('/\D/','',$m[1])*(empty($m[2]) ? 1 : 1000);
        }
        if (isset($data['max_price']) && preg_match('/на всех|на всю группу|общий бюджет|за всех|за группу/u',$s)) $data['group_limit']=true;
        if (preg_match('/без (?:лимита|ограничени[яй] по цене)|любой бюджет/u',$s)) $data['max_price']=null;
        if (preg_match('/дешев|недорог|бюджетн|экономн/u',$s)) $data['sort']='price';
        if (preg_match('/раньше|по времени/u',$s)) $data['sort']='time';
        foreach (['pets'=>'собак|кошк|котом|питом|животн','smoke'=>'не кур|некур|без кур|не дым','ac'=>'кондицион','seat'=>'детск\pL* кресл','luggage'=>'багаж|чемодан'] as $key=>$pattern) {
            if (preg_match('/'.$pattern.'/u',$s)) {
                $data['options'][$key]=!preg_match('/(?:без |не нужен |не нужно )(?:'.$pattern.')/u',$s);
            }
        }
        if (preg_match('/без платн|избегай платн|объезжай платн/u',$s)) $data['avoid']=true;
        if (preg_match('/можно (?:по )?платн|разреши платн/u',$s)) $data['avoid']=false;
        return $data;
    }

    /** The model proposes filters, never SQL, ids, links or actual offers. */
    public static function modelFilters(array $input): array
    {
        $out=[];
        foreach (['from','to'] as $key) {
            if (is_string($input[$key]??null) && preg_match('/^[\pL][\pL .-]{0,79}$/uD',$input[$key])) $out[$key]=trim($input[$key]);
        }
        foreach (['seats','max_price'] as $key) {
            if (is_int($input[$key]??null) && $input[$key]>0) $out[$key]=$input[$key];
        }
        if (is_string($input['date']??null) && preg_match('/^(\d{4})-(\d\d)-(\d\d)$/D',$input['date'],$m) && checkdate((int)$m[2],(int)$m[3],(int)$m[1])) $out['date']=$input['date'];
        if (in_array($input['period']??'',array_keys(self::PERIODS),true)) $out['depart']=[$input['period']];
        if (is_array($input['amenities']??null)) {
            foreach ($input['amenities'] as $item) {
                if (is_string($item) && isset(self::OPTIONS[$item])) $out['options'][$item]=true;
            }
        }
        return $out;
    }
}
