<?php

declare(strict_types=1);

namespace App\Domains\Identity\Auth\Presentation\Http\Requests;

use App\Domains\Identity\Auth\Presentation\Http\Requests\Concerns\ValidatesCaptcha;
use Illuminate\Foundation\Http\FormRequest;

final class SendPasswordResetCodeRequest extends FormRequest
{
    use ValidatesCaptcha;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'email' => ['required', 'email', 'max:255'],
            ...$this->captchaRules($this, 'otp_request'),
        ];
    }

    public function messages(): array
    {
        return [
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            ...$this->captchaMessages(),
        ];
    }
}
