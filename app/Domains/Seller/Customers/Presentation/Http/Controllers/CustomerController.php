<?php

declare(strict_types=1);

namespace App\Domains\Seller\Customers\Presentation\Http\Controllers;

use App\Domains\Seller\Customers\Application\Services\CustomerService;
use App\Domains\Seller\Customers\Presentation\Http\Resources\CustomerResource;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Endpoint upsert pelanggan admin panel.
 *
 * Endpoint ini terisolasi dari modul pengguna: identitas pelanggan adalah
 * id baris pelanggan (bukan id user), sehingga pelanggan tanpa akun pun dapat
 * dibuat, diubah, dan dihapus tanpa menyentuh halaman/form pengguna.
 */
final class CustomerController extends Controller
{
    public function __construct(private CustomerService $service) {}

    public function index(Request $request): JsonResponse
    {
        $rows = $this->service->paginate(
            $request->only(['search', 'min_orders']),
            min(100, max(1, (int) $request->query('per_page', 20)))
        );

        return CustomerResource::collection($rows)->additional(['success' => true])->response();
    }

    public function show(string $customer): JsonResponse
    {
        $row = $this->service->find($customer);

        if ($row === null) {
            throw ValidationException::withMessages(['customer' => 'Pelanggan tidak ditemukan.']);
        }

        return (new CustomerResource($row))
            ->additional(['success' => true])
            ->response();
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['nullable', 'string', 'max:100', Rule::unique('seller_customers', 'code')],
            'name' => ['required', 'string', 'max:255'],
            // Email adalah kunci relasi user buyer ↔ pelanggan. Keunikan
            // terhadap akun user diperiksa service agar pelanggan dapat
            // ditautkan ke akun buyer yang sudah ada.
            'email' => ['required', 'email', 'max:255'],
            'avatar' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:1000'],
            'phone_number' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
            'account' => ['nullable', 'string', Rule::in(['auto', 'create', 'link', 'none'])],
        ]);

        $customer = $this->service->create($validated);

        return (new CustomerResource($customer))
            ->additional(['success' => true, 'message' => 'Pelanggan berhasil ditambahkan.'])
            ->response()
            ->setStatusCode(201);
    }

    public function update(Request $request, string $customer): JsonResponse
    {
        $row = $this->service->find($customer);

        if ($row === null) {
            throw ValidationException::withMessages(['customer' => 'Pelanggan tidak ditemukan.']);
        }

        $validated = $request->validate([
            'code' => [
                'sometimes', 'nullable', 'string', 'max:100',
                Rule::unique('seller_customers', 'code')->ignore($row->id),
            ],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'email', 'max:255'],
            'avatar' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:1000'],
            'phone_number' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $updated = $this->service->update($customer, $validated);

        if ($updated === null) {
            throw ValidationException::withMessages(['customer' => 'Pelanggan tidak ditemukan.']);
        }

        return (new CustomerResource($updated))
            ->additional(['success' => true, 'message' => 'Pelanggan berhasil diperbarui.'])
            ->response();
    }

    public function destroy(Request $request, string $customer): JsonResponse
    {
        if (! $this->service->delete($customer)) {
            throw ValidationException::withMessages(['customer' => 'Pelanggan tidak ditemukan.']);
        }

        return response()->json(['success' => true, 'message' => 'Pelanggan berhasil dihapus.']);
    }
}
