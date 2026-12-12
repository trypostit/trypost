<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Post\PublishAgainAfterTopUp;
use App\Http\Requests\App\Post\PublishPostAgainRequest;
use App\Models\Post;
use Illuminate\Http\RedirectResponse;

class PostPublishAgainController extends Controller
{
    public function store(PublishPostAgainRequest $request, Post $post, PublishAgainAfterTopUp $publishAgain): RedirectResponse
    {
        $publishAgain->execute($post);

        return back();
    }
}
