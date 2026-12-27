<?php

declare(strict_types=1);

namespace App\Http\Controllers\App\Settings;

use App\Enums\SocialAccount\Platform;
use App\Features\Inbox;
use App\Http\Controllers\App\Controller;
use App\Http\Requests\App\Settings\UpdateNotificationPreferencesRequest;
use App\Models\NotificationPreference;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Pennant\Feature;

class NotificationPreferenceController extends Controller
{
    public function edit(Request $request): Response
    {
        $preferences = NotificationPreference::firstOrCreate(
            ['user_id' => $request->user()->id],
            [
                'post_published' => true,
                'post_failed' => true,
                'account_disconnected' => true,
                'post_note_added' => true,
                'collaboration' => true,
                'inbox_activity' => true,
            ],
        );

        return Inertia::render('app/settings/profile/Notifications', [
            'preferences' => $preferences,
            'showsInboxActivity' => $this->showsInboxActivity(),
        ]);
    }

    public function update(UpdateNotificationPreferencesRequest $request): HttpResponse
    {
        NotificationPreference::updateOrCreate(
            ['user_id' => $request->user()->id],
            $request->validated(),
        );

        return response()->noContent();
    }

    private function showsInboxActivity(): bool
    {
        if (! Platform::inboxModuleEnabled()) {
            return false;
        }

        return Feature::active(Inbox::class);
    }
}
