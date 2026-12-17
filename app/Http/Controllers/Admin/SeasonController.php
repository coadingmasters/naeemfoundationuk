<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SiteSetting;
use App\Support\Seasons;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Admin: when Ramadan and Dhul Hijjah start (moon sighting moves them every year).
 * The Ramadan / Dhul Hajj giving pages, and the dates Direct Debit payments are
 * collected on, all follow what is saved here.
 */
class SeasonController extends Controller
{
    public function edit()
    {
        return view('admin.seasons.edit', [
            'ramadan' => Seasons::window('ramadan'),
            'dhulHajj' => Seasons::window('dhul-hajj'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ramadan_starts_at' => ['required', 'date'],
            'ramadan_nights' => ['required', 'integer', 'in:29,30'],
            'dhul_hajj_starts_at' => ['required', 'date'],
            'dhul_hajj_nights' => ['required', 'integer', 'min:1', 'max:13'],
        ]);

        foreach ($data as $key => $value) {
            SiteSetting::put($key, (string) $value);
        }

        return redirect()->route('admin.seasons.edit')->with('success', 'Season dates saved. The giving pages now use them.');
    }
}
