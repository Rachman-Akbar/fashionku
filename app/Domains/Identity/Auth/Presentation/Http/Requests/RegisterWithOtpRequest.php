<?php

declare(strict_types=1);

namespace App\Domains\Identity\Auth\Presentation\Http\Requests;

use App\Domains\Identity\Auth\Presentation\Http\Requests\Concerns\ValidatesCaptcha;
use App\Domains\Identity\User\Domain\Rules\PasswordPolicy;
use Illuminate\Foundation\Http\FormRequest;

final class RegisterWithOtpRequest extends FormRequest
{
    use ValidatesCaptcha;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'confirmed', PasswordPolicy::rule()],
            'phone' => ['nullable', 'string', 'max:20'],
            'device_name' => ['nullable', 'string', 'max:100'],
            ...$this->captchaRules($this, 'otp_request'),
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Nama lengkap wajib diisi.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            ...PasswordPolicy::messages(),
            ...$this->captchaMessages(),
        ];
    }
}
