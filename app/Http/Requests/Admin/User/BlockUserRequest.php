<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\User;

use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class BlockUserRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('block', $this->route('user'));
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:500'],
        ];
    }

    public function reason(): string
    {
        return $this->string('reason')->toString();
    }
}
