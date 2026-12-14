<?php

declare(strict_types=1);

namespace App\Domains\Identity\Auth\Presentation\Http\Requests;

use App\Domains\Identity\Auth\Presentation\Http\Requests\Concerns\ValidatesCaptcha;
use App\Domains\Identity\User\Domain\Rules\PasswordPolicy;
use Illuminate\Foundation\Http\FormRequest;

final class ResetPasswordWithCodeRequest extends FormRequest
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
            'code' => ['required', 'string', 'digits:6'],
            'password' => ['required', 'string', 'confirmed', PasswordPolicy::rule()],
            ...$this->captchaRules($this, null),
        ];
    }

    public function messages(): array
    {
        return [
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'code.required' => 'Kode verifikasi wajib diisi.',
            'code.digits' => 'Kode verifikasi harus 6 digit.',
            ...PasswordPolicy::messages(),
            ...$this->captchaMessages(),
        ];
    }
}
