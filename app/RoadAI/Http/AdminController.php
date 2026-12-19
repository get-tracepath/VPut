<?php

namespace App\RoadAI\Http;

use App\Models\Profile;
use App\Models\Review;
use App\Models\Trip;
use Illuminate\Http\Request;

class AdminController
{
    public function index()
    {
        return view('roadai.admin', [
            'users' => Profile::join('users', 'users.id', '=', 'ra_profiles.user_id')
                ->select('ra_profiles.*', 'users.email', 'users.name')->orderBy('user_id')->paginate(25),
            'reviews' => Review::latest('id')->paginate(15, ['*'], 'reviews'),
            'count' => Trip::count(),
        ]);
    }

    public function role(Request $r, Profile $profile)
    {
        abort_if($profile->user_id == auth()->id(), 403);
        $r->validate(['current_password' => 'required|string|current_password:web'], ['current_password.current_password' => 'Пароль администратора не подошёл.']);
        $profile->update($r->validate(['role' => 'required|in:user,admin']));

        return back();
    }

    public function delete(Review $review)
    {
        $review->delete();

        return back();
    }
}
