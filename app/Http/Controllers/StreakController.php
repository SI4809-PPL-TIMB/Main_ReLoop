<?php

namespace App\Http\Controllers;

use App\Services\DailyStreak;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StreakController extends Controller
{
    public function show(Request $request, DailyStreak $streak)
    {
        abort_if($request->user()->role === 'admin', 403);
        $streak->sync($request->user());

        return view('streak', $streak->summary($request->user()));
    }

    public function edit(DailyStreak $streak)
    {
        return view('admin.streak-rules', ['rules' => $streak->rules()]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'order_completed' => ['required', 'boolean'],
            'listing_published' => ['required', 'boolean'],
            'deposit_completed' => ['required', 'boolean'],
        ]);
        DB::table('streak_rules')->where('id', 1)->update($data + [
            'updated_by' => $request->user()->id, 'updated_at' => now(),
        ]);

        return back()->with('sukses', 'Aturan streak disimpan. Perubahan aktivitas berlaku untuk aktivitas berikutnya.');
    }
}
