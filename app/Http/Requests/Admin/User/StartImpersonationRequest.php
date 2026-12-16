<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\User;

use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;

class StartImpersonationRequest extends FormRequest
{
    public function authorize(): Response
    {
        if ($this->route('user')->canAccessAdmin()) {
            return Response::deny('You cannot view the app as an admin.');
        }

        return Response::allow();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
