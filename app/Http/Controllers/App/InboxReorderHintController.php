<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class InboxReorderHintController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (blank($user->inbox_reorder_hint_seen_at)) {
            $user->forceFill(['inbox_reorder_hint_seen_at' => now()])->save();
        }

        return back();
    }
}
