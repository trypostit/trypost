<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Post\PublishAgainAfterFunding;
use App\Http\Requests\App\Post\PublishAgainRequest;
use App\Models\Post;
use Illuminate\Http\RedirectResponse;

class PostPublishAgainController extends Controller
{
    public function store(PublishAgainRequest $request, Post $post, PublishAgainAfterFunding $publishAgain): RedirectResponse
    {
        $publishAgain->execute($post);

        return back();
    }
}
