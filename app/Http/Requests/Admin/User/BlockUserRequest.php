<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\User;

use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;

class BlockUserRequest extends FormRequest
{
    public function authorize(): Response
    {
        if ($this->route('user')->canAccessAdmin()) {
            return Response::deny('An admin cannot be blocked.');
        }

        return Response::allow();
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
