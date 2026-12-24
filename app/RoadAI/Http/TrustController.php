<?php

namespace App\RoadAI\Http;

use App\Models\Review;
use App\Models\Trip;
use App\Models\User;
use App\RoadAI\Models\Identity;
use App\RoadAI\Services\PersonName;
use App\RoadAI\Services\PhoneCode;
use App\RoadAI\Services\Photo;
use App\RoadAI\Services\TripEvents;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

class TrustController
{
    private function account($text)
    {
        return redirect(route('ra.account').'#security')->with('ok', $text);
    }

    public function sms(Request $r)
    {
        $phone = PhoneCode::normalize($r->input('phone'));
        if (! $phone) {
            throw ValidationException::withMessages(['phone' => 'Введите номер с кодом страны, например +7 999 123-45-67.']);
        }
        if (auth()->check()) {
            abort_if(Identity::mine()->verified_at, 403);
        }
        PhoneCode::issue($phone);

        return ['message' => config('roadclub.sms') === 'file' ? 'Проверьте storage/app/private/road-sms в локальном проекте.' : 'Код отправлен. Введите его в течение 5 минут.'];
    }

    public function verify(Request $r)
    {
        $phone = PhoneCode::normalize($r->input('phone'));
        if (! $phone || ! PhoneCode::valid($phone, $r->input('otp'))) {
            throw ValidationException::withMessages([$phone ? 'otp' : 'phone' => 'Проверьте телефон и код подтверждения.']);
        }
        try {
            DB::transaction(function () use ($phone) {
                User::lockForUpdate()->findOrFail(auth()->id());
                abort_if(Identity::mine()->verified_at, 409);
                PhoneCode::bind(auth()->id(), $phone);
            });
        } catch (UniqueConstraintViolationException) {
            return $this->account('Этот номер уже связан с аккаунтом.');
        }

        return $this->account('Телефон подтверждён.');
    }

    public function email(Request $r)
    {
        $user = $r->user();
        $url = URL::temporarySignedRoute('ra.confirm', now()->addMinutes(30), ['id' => $user->id, 'hash' => hash('sha256', $user->email)]);
        try {
            Mail::raw("Подтвердите адрес для VPut. Откройте ссылку в браузере с активной сессией в течение 30 минут.\n".$url, fn ($m) => $m->to($user->email)->subject('VPut · подтверждение почты'));
        } catch (\Throwable) {
            return $this->account('Письмо не отправлено. Проверьте настройку почты.');
        }

        return $this->account('Проверьте почту. Ссылка действует 30 минут.');
    }

    public function confirm(Request $r, int $id, string $hash)
    {
        abort_unless($r->user()->id == $id && hash_equals(hash('sha256', $r->user()->email), $hash), 403);
        Identity::mine()->forceFill(['verified_email' => $r->user()->email])->save();

        return $this->account('Почта подтверждена.');
    }

    public function edit(Request $r)
    {
        $d = $r->validate(['birthday' => 'nullable|date_format:Y-m-d|before:today|after:1900-01-01', 'gender' => 'nullable|in:Мужской,Женский', 'bio' => 'nullable|string|max:350', 'picture' => Photo::RULE, 'remove_photo' => 'sometimes|boolean'], [
            'birthday.date_format' => 'Введите корректную дату рождения.',
            'birthday.before' => 'Дата рождения должна быть в прошлом.',
            'birthday.after' => 'Введите дату рождения после 1 января 1900 года.',
            'gender.in' => 'Выберите пол из списка или оставьте поле пустым.',
            'bio.max' => 'Описание должно содержать не более 350 символов.',
        ]);
        $name = null;
        if ($r->hasAny(['name', 'surname'])) {
            $rules = PersonName::rules();
            $name = PersonName::join($r->validate(['name' => $rules, 'surname' => $rules], PersonName::messages()));
        }
        $i = Identity::mine();
        $old = $i->photo;
        if ($r->hasFile('picture')) {
            $path = Photo::store($r->file('picture'), 'picture');
            $i->photo = $path;
        } elseif ($r->boolean('remove_photo')) {
            $i->photo = null;
        }
        $i->fill(['birthday' => $d['birthday'] ?? null, 'gender' => $d['gender'] ?? null]);
        if ($i->isDirty(['birthday', 'gender', 'photo'])) {
            $i->license = 'none';
        }
        try {
            DB::transaction(function () use ($i, $r, $d, $name) {
                if ($name !== null && $r->user()->name !== $name) {
                    $r->user()->update(['name' => $name]);
                    $i->license = 'none';
                }
                $i->saveOrFail();
                $r->attributes->get('raProfile')->update(['bio' => $d['bio'] ?? null]);
            });
        } catch (\Throwable $e) {
            if (isset($path)) {
                Storage::disk('local')->delete($path);
            }
            throw $e;
        }
        if ($old && $old !== $i->photo) {
            Storage::disk('local')->delete($old);
        }

        return to_route('ra.account')->with('ok', 'Профиль обновлён.');
    }

    public function updateAvatar(Request $r)
    {
        $r->validateWithBag('avatar', [
            'picture' => str_replace('nullable', $r->boolean('remove_photo') ? 'nullable' : 'required', Photo::RULE),
            'remove_photo' => 'sometimes|boolean',
        ], [
            'picture.required' => 'Выберите фотографию или нажмите «Удалить».',
            'picture.max' => 'Размер фотографии не должен превышать 3 МБ.',
            'picture.mimetypes' => 'Выберите фотографию JPG, PNG или WebP.',
            'picture.dimensions' => 'Размер изображения не должен превышать 4096 × 4096.',
            'picture.file' => 'Не удалось прочитать файл фотографии.',
        ]);

        try {
            $path = $r->hasFile('picture') ? Photo::store($r->file('picture'), 'picture') : null;
        } catch (ValidationException $e) {
            throw $e->errorBag('avatar');
        }

        try {
            $old = DB::transaction(function () use ($r, $path) {
                User::lockForUpdate()->findOrFail($r->user()->id);
                $identity = Identity::mine();
                $old = $identity->photo;
                $identity->photo = $path;
                if ($identity->isDirty('photo')) {
                    $identity->license = 'none';
                }
                $identity->saveOrFail();

                return $old;
            });
        } catch (\Throwable $e) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $e;
        }
        if ($old && $old !== $path) {
            Storage::disk('local')->delete($old);
        }

        return redirect(route('ra.account').'#profile')->with('ok', 'Фото профиля обновлено.');
    }

    public function avatar(User $person)
    {
        Gate::authorize('view', $person);
        $path = Identity::findOrFail($person->id)->photo;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, ['X-Content-Type-Options' => 'nosniff']);
    }

    public function settings(Request $r)
    {
        $d = $r->validate(['events' => 'sometimes|boolean', 'reviews' => 'sometimes|boolean', 'contact_name' => 'nullable|string|max:60|required_with:contact_number', 'contact_number' => 'nullable|string|max:24|required_with:contact_name'], [
            'contact_name.required_with' => 'Укажите имя доверенного контакта.',
            'contact_name.max' => 'Имя должно содержать не более 60 символов.',
            'contact_number.required_with' => 'Укажите телефон доверенного контакта.',
            'contact_number.max' => 'Введите корректный номер телефона.',
        ]);
        $phone = PhoneCode::normalize($d['contact_number'] ?? null);
        if (! empty($d['contact_number']) && ! $phone) {
            throw ValidationException::withMessages(['contact_number' => 'Укажите номер с кодом страны.']);
        }
        Identity::mine()->update(['contact' => $phone ? ['name' => $d['contact_name'], 'phone' => $phone] : null, 'events' => $r->boolean('events'), 'reviews' => $r->boolean('reviews')]);

        return redirect(route('ra.account').'#settings-panel')->with('ok', 'Настройки сохранены.');
    }

    public function person(User $person)
    {
        Gate::authorize('view', $person);

        $history = Trip::where('user_id',$person->id)->where('status','!=','private');
        $cancelled=(clone $history)->whereNotNull('cancelled_at')->count();
        $finished=(clone $history)->whereNotNull('completed_at')->whereNull('cancelled_at')->count();
        $scores=Review::where('target_id',$person->id)->join('ra_trips','ra_trips.id','=','ra_reviews.trip_id')
            ->selectRaw('ra_trips.user_id=ra_reviews.target_id as driving, avg(rating) as score, count(*) as votes')
            ->groupBy('driving')->get();
        $invitations=Trip::with(['points','members'])->where('user_id',auth()->id())->upcoming()->where('status','open')
            ->whereDoesntHave('members',fn ($q)=>$q->where('user_id',$person->id))
            ->whereNotIn('id',DB::table('ra_inbox')->where(['user_id'=>$person->id,'kind'=>'invitation'])->select('trip_id'))
            ->orderBy('departure')->limit(20)->get()->filter(fn ($t)=>$t->freeSeats()>0);
        return view('roadai.person', compact('invitations','cancelled','finished','scores') + ['person' => $person, 'reviews' => Review::where('target_id', $person->id)->latest()->paginate(15)]);
    }

    public function safety(Request $r, User $person)
    {
        Gate::authorize('safety', $person);
        $d = $r->validate(['action' => 'required|in:report,block,unblock', 'reason' => 'nullable|required_if:action,report|string|max:700']);
        $ids = ['user_id' => auth()->id(), 'target_id' => $person->id];
        if ($d['action'] === 'report') {
            DB::table('ra_reports')->insert($ids + ['reason' => $d['reason'], 'created_at' => now(), 'updated_at' => now()]);

            return to_route('ra.person', $person)->with('ok', 'Жалоба передана модератору.');
        }
        if ($d['action'] === 'block') {
            DB::table('ra_blocks')->insertOrIgnore($ids + ['created_at' => now(), 'updated_at' => now()]);
            DB::table('ra_inbox')->where('kind', 'message')->whereNull('read_at')->where(function ($q) use ($ids) {
                $q->where(['user_id' => $ids['user_id'], 'sender_id' => $ids['target_id']])->orWhere(['user_id' => $ids['target_id'], 'sender_id' => $ids['user_id']]);
            })->update(['read_at' => now()]);
        } else {
            DB::table('ra_blocks')->where($ids)->delete();
        }

        return redirect(route('ra.account').'#security')->with('ok', 'Список блокировок обновлён.');
    }

    public function document(Request $r)
    {
        Identity::requirePhone();
        $kind = $r->validate(['kind' => 'required|in:license'])['kind'];
        $i = Identity::mine();
        if (! $i->birthday || ! $i->photo) {
            return $this->account('Для проверки прав нужны дата рождения и фото.');
        }
        Identity::whereKey(auth()->id())->whereIn($kind, ['none', 'rejected'])->update([$kind => 'pending']);

        return $this->account('Заявка на очную проверку передана администратору.');
    }

    public function moderate(Request $r)
    {
        $d = $r->validate(['id' => 'required|integer', 'kind' => 'required|in:license,report', 'outcome'=>'nullable|in:confirmed,dismissed,duplicate,other','decision' => 'required|in:approved,rejected,resolved']);
        DB::transaction(function () use ($d) {
            if ($d['kind'] === 'report') {
                abort_unless($d['decision'] === 'resolved', 422);
                $report=DB::table('ra_reports')->where('id',$d['id'])->whereNull('resolved_at')->lockForUpdate()->first();
                abort_unless($report,409);
                abort_if(in_array(auth()->id(),[$report->target_id,$report->user_id]),403);
                abort_if($report->assigned_to && $report->assigned_to!=auth()->id(),409);
                DB::table('ra_reports')->where('id',$d['id'])->update(['resolved_at'=>now(),'assigned_to'=>auth()->id(),'outcome'=>$d['outcome']??'other']);
            } else {
                abort_if($d['id'] == auth()->id() || $d['decision'] === 'resolved', 403);
                abort_unless(Identity::whereKey($d['id'])->where($d['kind'], 'pending')->update([$d['kind'] => $d['decision']]), 409);
            }
            \App\RoadAI\Services\StaffAudit::record('moderation', $d['kind'], $d['id'], ['decision' => $d['decision'],'outcome'=>$d['outcome']??null]);
        });
        logger()->notice('VPut staff moderation', ['actor' => auth()->id(), 'kind' => $d['kind'], 'target' => $d['id'], 'decision' => $d['decision']]);

        return to_route('ra.admin')->with('ok', 'Решение сохранено.');
    }

    public function cancel(Trip $trip)
    {
        DB::transaction(function () use ($trip) {
            $t = Trip::lockForUpdate()->findOrFail($trip->id);
            Gate::authorize('manage', $t);
            abort_if($t->cancelled_at || $t->completed_at || $t->arrival_requested_at || $t->status === 'private', 409);
            $t->update(['status' => 'closed', 'cancelled_at' => now(), 'share' => null]);
            \App\RoadAI\Services\TripLifecycle::record($t, 'cancelled');
            foreach ($t->members()->whereIn('status', ['accepted', 'pending'])->get() as $m) {
                TripEvents::emit($t, 'cancelled', $m->user_id, $m);
                if ($m->status === 'pending') {
                    $m->update(['status' => 'declined']);
                }
            }
        });

        return to_route('ra.account')->with('ok', 'Поездка отменена.');
    }
}

