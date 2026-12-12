<?php

declare(strict_types=1);

namespace App\Http\Requests\App\Post;

use App\Actions\Post\PublishAgainAfterFunding;
use App\Models\Post;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class PublishPostAgainRequest extends FormRequest
{
    public function authorize(PublishAgainAfterFunding $publishAgain): Response
    {
        /** @var Post $post */
        $post = $this->route('post');
        $publishDirectly = Gate::inspect('publishDirectly', $post->workspace);

        if ($publishDirectly->denied()) {
            return $publishDirectly;
        }

        if ($publishAgain->isBlockedForBalance($post)) {
            return Response::allow();
        }

        return Response::deny();
    }

    /**
     * @return array<string, never>
     */
    public function rules(): array
    {
        return [];
    }
}
