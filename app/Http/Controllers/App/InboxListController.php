<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Http\Controllers\App\Concerns\EnsuresChannelInCurrentWorkspace;
use App\Http\Controllers\App\Concerns\RendersInboxList;
use App\Http\Controllers\App\Concerns\ScopesInboxToChannel;
use App\Http\Requests\App\Inbox\IndexInboxRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Response;

class InboxListController extends Controller
{
    use EnsuresChannelInCurrentWorkspace, RendersInboxList, ScopesInboxToChannel;

    public function index(IndexInboxRequest $request): Response|RedirectResponse
    {
        return $this->renderInboxList($request, $request->filters());
    }
}
