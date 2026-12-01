<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Post;

use App\Enums\SocialAccount\Platform;
use App\Exceptions\Social\ErrorCategory;
use App\Http\Requests\Admin\Concerns\PicksNetworks;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexFailedPostRequest extends FormRequest
{
    use PicksNetworks;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'networks' => ['nullable', 'array'],
            'networks.*' => ['string', Rule::in(Platform::enabledNetworks())],
            'category' => ['nullable', Rule::enum(ErrorCategory::class)],
        ];
    }

    public function category(): ?ErrorCategory
    {
        return $this->enum('category', ErrorCategory::class);
    }
}
