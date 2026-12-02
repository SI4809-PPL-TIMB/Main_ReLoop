<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class StreakRuleController extends Controller
{
    public function edit(): View
    {
        return view('admin.streak-rules', ['rules' => DB::table('streak_rules')->where('id', 1)->first()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->validate([
            'listing_enabled' => ['nullable', 'boolean'],
            'order_enabled' => ['nullable', 'boolean'],
            'deposit_enabled' => ['nullable', 'boolean'],
        ]);
        DB::table('streak_rules')->where('id', 1)->update([
            'listing_enabled' => $request->boolean('listing_enabled'),
            'order_enabled' => $request->boolean('order_enabled'),
            'deposit_enabled' => $request->boolean('deposit_enabled'),
            'updated_at' => now(),
        ]);

        return redirect()->route('admin.streak.edit')->with('sukses', 'Aturan streak berhasil disimpan.');
    }
}
