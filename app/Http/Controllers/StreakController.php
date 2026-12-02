<?php

namespace App\Http\Controllers;

use App\Services\StreakService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class StreakController extends Controller
{
    public function show(Request $request, StreakService $streak): View
    {
        abort_if($request->user()->isAdmin(), 403);
        $today = CarbonImmutable::now(StreakService::TIMEZONE)->startOfDay();
        $days = collect(range(0, 6))->map(fn ($i) => $today->startOfWeek()->addDays($i));
        $activeDates = DB::table('streak_activities')->where('user_id', $request->user()->id)
            ->whereBetween('activity_date', [$days->first()->toDateString(), $days->last()->toDateString()])
            ->pluck('activity_date')->all();
        $rules = DB::table('streak_rules')->where('id', 1)->first();

        return view('streak.show', $streak->summary($request->user()) + [
            'count' => $streak->current($request->user()->profile),
            'today' => $today, 'days' => $days, 'activeDates' => $activeDates, 'rules' => $rules,
        ]);
    }
}
