<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\Post\ListFailedPosts;
use App\Enums\SocialAccount\Platform;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Post\IndexFailedPostRequest;
use App\Http\Resources\Admin\FailedPostDetailResource;
use Inertia\Inertia;
use Inertia\Response;

class FailedPostController extends Controller
{
    public function index(IndexFailedPostRequest $request): Response
    {
        return Inertia::render('admin/posts/Failed', [
            'posts' => Inertia::scroll(fn () => FailedPostDetailResource::collection(
                ListFailedPosts::execute($request->platforms(), $request->category())->paginate((int) config('app.pagination.default')),
            )),
            'networks' => Platform::enabledNetworks(),
            'categories' => fn (): array => ListFailedPosts::categoryCounts($request->platforms()),
            'filters' => [
                'networks' => $request->networks(),
                'category' => $request->category()?->value,
            ],
        ]);
    }
}
