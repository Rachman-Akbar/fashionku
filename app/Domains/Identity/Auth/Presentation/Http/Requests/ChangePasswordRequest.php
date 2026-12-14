<?php

declare(strict_types=1);

namespace App\Domains\Identity\Auth\Presentation\Http\Requests;

use App\Domains\Identity\Auth\Presentation\Http\Requests\Concerns\ValidatesCaptcha;
use App\Domains\Identity\User\Domain\Rules\PasswordPolicy;
use Illuminate\Foundation\Http\FormRequest;

final class ChangePasswordRequest extends FormRequest
{
    use ValidatesCaptcha;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string'],
            'new_password' => ['required', 'string', 'confirmed', PasswordPolicy::rule()],
            'verification_code' => ['required', 'string', 'digits:6'],
            ...$this->captchaRules($this, 'password_change'),
        ];
    }

    public function messages(): array
    {
        return [
            'current_password.required' => 'Password saat ini wajib diisi.',
            'new_password.required' => 'Password baru wajib diisi.',
            'verification_code.required' => 'Kode verifikasi wajib diisi.',
            ...PasswordPolicy::messages('new_password'),
            ...$this->captchaMessages(),
        ];
    }
}
