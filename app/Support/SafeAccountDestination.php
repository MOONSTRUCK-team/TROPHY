<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

class SafeAccountDestination
{
    public function capture(Request $request): void
    {
        $id = $request->input('mentor');
        if (is_scalar($id) && preg_match('/^[1-9][0-9]{0,8}$/', (string) $id)) {
            $request->session()->put('selected_mentor_id', (int) $id);
        }
    }

    public function afterProfile(Request $request): string
    {
        $id = $request->session()->get('selected_mentor_id');
        if (is_int($id) && Route::has('mentors.show')) {
            $request->session()->forget('selected_mentor_id');

            return route('mentors.show', ['mentor' => $id]);
        }

        return route('mentors.index');
    }
}
