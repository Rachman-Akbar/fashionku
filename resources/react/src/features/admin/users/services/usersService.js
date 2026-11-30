import { useQuery, useMutation, useQueryClient } from "@tanstack/react-query";
import { apiClient, unwrapCollection, unwrapApiData, getApiMessage } from "@/core/utils/apiClient";
import { toastSuccess, toastError } from "@/shared/utils/userFeedback";

const BASE_URL = "/api/v1/identity/users";

const keys = {
  list: ["admin", "users"],
};

function normalizeUser(row) {
  return {
    id: row.id ?? row.user_id,
    name: row.name || row.nama || "-",
    email: row.email || "",
    // Resource mengirim `roles` sebagai array objek ({id, name, is_active}).
    role: String(row.role ?? row.roles?.[0]?.name ?? row.roles?.[0] ?? "buyer"),
    status: row.is_active === false ? "Nonaktif" : "Aktif",
    createdAt: row.created_at || null,
    // Data pelanggan yang tertaut (dipakai form upsert pengguna).
    customer_id: row.customer_id ?? null,
    kode_pelanggan: row.kode_pelanggan ?? "",
    catatan_pelanggan: row.catatan_pelanggan ?? "",
    avatar: row.avatar || "",
    raw: row,
  };
}

export async function listUsers(params = {}) {
  const response = await apiClient.get(BASE_URL, { params });
  return unwrapCollection(response.data).map(normalizeUser);
}

/**
 * Varian list yang tetap membawa `meta` (total baris) supaya toolbar bisa
 * menampilkan jumlah data di samping switch tab tampilan.
 */
function extractMeta(payload, rowCount) {
  const meta = payload?.meta || payload?.data?.meta || {};
  const total = Number(meta.total ?? payload?.total ?? rowCount);
  return {
    total: Number.isFinite(total) ? total : rowCount,
    current_page: Number(meta.current_page ?? 1) || 1,
    last_page: Number(meta.last_page ?? 1) || 1,
    per_page: Number(meta.per_page ?? rowCount) || rowCount,
  };
}

export async function listUsersPage(params = {}) {
  const response = await apiClient.get(BASE_URL, { params });
  const rows = unwrapCollection(response.data).map(normalizeUser);
  return { rows, meta: extractMeta(response.data, rows.length) };
}

export async function createUser(values) {
  const response = await apiClient.post(BASE_URL, values);
  return normalizeUser(unwrapApiData(response.data));
}

export async function updateUser(id, values) {
  const response = await apiClient.put(`${BASE_URL}/${id}`, values);
  return normalizeUser(unwrapApiData(response.data));
}

export async function removeUser(id) {
  await apiClient.delete(`${BASE_URL}/${id}`);
  return id;
}

const CUSTOMERS_URL = "/api/v1/seller/customers";

/**
 * Opsi pelanggan untuk plotting user ↔ pelanggan.
 *
 * Relasi user buyer ↔ pelanggan memakai email sebagai kunci acuan, jadi
 * dropdown ini menampilkan pelanggan beserta kode & emailnya. Pelanggan yang
 * sudah tertaut ke akun lain tidak ditampilkan (tidak boleh dipakai dua kali).
 *
 * `params.search` diteruskan ke server supaya pencarian berlaku untuk seluruh
 * pelanggan, bukan hanya yang sudah termuat di halaman pertama.
 */
export async function listCustomerOptions(params = {}, currentUserId = null) {
  const response = await apiClient.get(CUSTOMERS_URL, { params: { per_page: 50, ...params } });
  return unwrapCollection(response.data)
    .filter((row) => !row.user_id || String(row.user_id) === String(currentUserId ?? ""))
    .map((row) => {
      const code = String(row.code ?? "");
      const name = row.name || "Pelanggan";
      const email = row.email || "";
      return {
        value: code || String(row.id),
        code,
        customerId: row.id,
        userId: row.user_id || null,
        hasAccount: Boolean(row.user_id),
        name,
        email,
        note: row.note || "",
        label: [code, name].filter(Boolean).join(" · "),
        // Kode & email ikut dicari oleh filter lokal dropdown.
        keywords: `${code} ${email}`,
      };
    });
}

export function useCustomerOptions(currentUserId = null, options = {}) {
  const search = String(options.search ?? "").trim();

  return useQuery({
    queryKey: ["admin", "users", "customer-options", currentUserId, search],
    queryFn: () => listCustomerOptions(search ? { search } : {}, currentUserId),
    staleTime: 60000,
    // Pertahankan hasil sebelumnya selama pencarian baru dimuat agar
    // dropdown tidak berkedip kosong saat admin mengetik.
    placeholderData: (previous) => previous,
    enabled: options.enabled !== false,
  });
}

export function useUsers(params = {}, options = {}) {
  return useQuery({
    queryKey: [...keys.list, params],
    queryFn: () => listUsers(params),
    staleTime: 60000,
    enabled: options.enabled !== false,
  });
}

export function useUsersPage(params = {}) {
  return useQuery({
    queryKey: [...keys.list, "page", params],
    queryFn: () => listUsersPage(params),
    staleTime: 60000,
  });
}

export function useCreateUser() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: createUser,
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: keys.list });
      toastSuccess("Pengguna", "Pengguna berhasil ditambahkan.");
    },
    onError: (error) => toastError("Pengguna", getApiMessage(error, "Gagal menambahkan pengguna.")),
  });
}

export function useUpdateUser() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, values }) => updateUser(id, values),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: keys.list });
      toastSuccess("Pengguna", "Pengguna berhasil diperbarui.");
    },
    onError: (error) => toastError("Pengguna", getApiMessage(error, "Gagal memperbarui pengguna.")),
  });
}

export function useDeleteUser() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: removeUser,
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: keys.list });
      toastSuccess("Pengguna", "Pengguna berhasil dihapus.");
    },
    onError: (error) => toastError("Pengguna", getApiMessage(error, "Gagal menghapus pengguna.")),
  });
}
