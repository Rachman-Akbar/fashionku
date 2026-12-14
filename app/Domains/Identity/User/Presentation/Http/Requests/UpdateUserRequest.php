<?php

declare(strict_types=1);

namespace App\Domains\Identity\User\Presentation\Http\Requests;

use App\Domains\Identity\User\Presentation\Http\Requests\Concerns\ResolvesRoleInput;
use App\Domains\Identity\User\Domain\Rules\PasswordPolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class UpdateUserRequest extends FormRequest
{
    use ResolvesRoleInput;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $data = [];

        if ($this->has('email')) {
            $data['email'] = Str::lower(trim((string) $this->input('email')));
        }

        if ($this->has('name')) {
            $data['name'] = trim((string) $this->input('name'));
        }

        foreach (['is_email_verified', 'is_active'] as $field) {
            if ($this->has($field)) {
                $data[$field] = $this->boolean($field);
            }
        }

        // Ubah role lewat nama (`role: "buyer"`) harus ikut tersimpan; tanpa ini
        // perubahan role dari admin tidak pernah sampai ke database.
        $data = [...$data, ...$this->resolveRoleInput(false)];

        $this->merge($data);
    }

    public function rules(): array
    {
        $userId = (string) $this->route('id');

        return [
            'email' => ['sometimes', 'required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($userId)],
            'password' => ['nullable', 'string', PasswordPolicy::rule()],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'firebase_uid' => ['nullable', 'string', 'max:255', Rule::unique('users', 'firebase_uid')->ignore($userId)],
            'avatar' => ['nullable', 'string', 'max:255'],
            'is_email_verified' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'message' => ['nullable', 'string', 'max:1000'],
            'verification_code' => ['sometimes', 'string', 'digits:6'],
            'role' => ['sometimes', 'string', Rule::in(self::ROLE_NAMES)],
            'kode_pelanggan' => ['sometimes', 'nullable', 'string', 'max:100'],
            // Plotting data pelanggan: pilih baris pelanggan (dropdown) untuk
            // ditautkan ke akun user ini.
            'customer_id' => ['sometimes', 'nullable', 'integer', Rule::exists('seller_customers', 'id')],
            'catatan_pelanggan' => ['sometimes', 'nullable', 'string'],
            'role_ids' => ['nullable', 'array'],
            'role_ids.*' => [
                'integer',
                Rule::exists('roles', 'id')->where(fn ($query) => $query
                    ->whereIn('name', self::ROLE_NAMES)
                    ->where('is_active', true)
                    ->whereNull('deleted_at')),
            ],
        ];
    }
}
