<?php

declare(strict_types=1);

namespace App\Http\Requests\App\Post;

use App\Actions\Post\PublishAgainAfterTopUp;
use App\Models\Post;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class PublishPostAgainRequest extends FormRequest
{
    public function authorize(PublishAgainAfterTopUp $publishAgain): Response
    {
        /** @var Post $post */
        $post = $this->route('post');
        $publishDirectly = Gate::inspect('publishDirectly', $post->workspace);

        if ($publishDirectly->denied()) {
            return $publishDirectly;
        }

        if ($publishAgain->canPublishAgain($post)) {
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
