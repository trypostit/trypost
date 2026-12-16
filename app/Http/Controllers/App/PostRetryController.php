<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Post\RetryPostForUser;
use App\Http\Requests\App\Post\RetryPostRequest;
use App\Models\Post;
use Illuminate\Http\RedirectResponse;

class PostRetryController extends Controller
{
    public function store(RetryPostRequest $request, Post $post, RetryPostForUser $retryPostForUser): RedirectResponse
    {
        $retryPostForUser->execute($post);

        return back();
    }
}
