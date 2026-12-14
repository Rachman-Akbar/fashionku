import { useCallback, useEffect, useMemo, useState } from "react";
import { FormActionDock, FormEditorFooter, FormEditorLayout } from "@/shared/components/crud";
import { FormPageLayout } from "@/shared/components/crud/FormPageLayout";
import { InlineActiveSwitch } from "@/shared/components/form/InlineActiveSwitch";
import { ImageFilePicker } from "@/shared/components/form/ImageFilePicker";
import { SearchableSelect } from "@/shared/components/form/SearchableSelect";
import { FormField, compactInputClassName } from "@/shared/components/form/FormField";
import { FormSection } from "@/shared/components/form/FormSection";
import { ROLE_OPTIONS, formatUserDate, isBuyer } from "@/features/admin/users/userRoles";
import { useCustomerOptions } from "@/features/admin/users/services/usersService";
import { useTabDirtyGuard } from "@/shared/hooks/useTabDirtyGuard";

/**
 * Editor upsert pengguna (versi ringkas).
 *
 * - Padding/jarak dipadatkan (gap 2px) supaya tidak boros tempat.
 * - Foto profil memakai picker varian avatar (kecil).
 * - Blok "Data Pelanggan" hanya muncul untuk role buyer.
 * - Pelanggan dipilih lewat dropdown (bukan mengetik kode manual), sehingga
 *   admin bisa mem-plotting data pelanggan ke akun user.
 */
export function AdminUserEditor({ open = true, user, onClose, onSave, onDelete, saving }) {
  const initial = useMemo(() => ({
    name: user?.name || "",
    email: user?.email || "",
    role: user?.role || "buyer",
    kode_pelanggan: user?.kode_pelanggan || "",
    customer_id: user?.customer_id ?? null,
    catatan_pelanggan: user?.catatan_pelanggan || "",
    is_active: user?.status !== "Nonaktif",
    avatar: user?.avatar || "",
  }), [user]);
  const [form, setForm] = useState(initial);
  useEffect(() => { setForm(initial); }, [initial]);

  const dirty = JSON.stringify(form) !== JSON.stringify(initial);
  // Tutup tab create/edit hanya dikonfirmasi bila form sudah diubah.
  useTabDirtyGuard(dirty);
  const isEdit = Boolean(user);
  const isBuyerUser = isBuyer(form.role);
  const emailValid = /^\S+@\S+\.\S+$/.test(form.email.trim());
  const canSave = dirty && !saving && form.name.trim() !== "" && emailValid;

  // Pencarian pelanggan dijalankan di server (nama/kode/email) dengan debounce
  // singkat supaya dropdown tetap ringan walau data pelanggan banyak.
  const [customerSearch, setCustomerSearch] = useState("");
  const [debouncedCustomerSearch, setDebouncedCustomerSearch] = useState("");

  useEffect(() => {
    if (!open) {
      setCustomerSearch("");
      setDebouncedCustomerSearch("");
      return undefined;
    }

    const timer = setTimeout(() => setDebouncedCustomerSearch(customerSearch.trim()), 300);

    return () => clearTimeout(timer);
  }, [customerSearch, open]);

  // Setelah pelanggan dipilih, pencarian direset agar daftar berikutnya memuat
  // ulang seluruh pelanggan.
  useEffect(() => {
    if (!open) return;
    setCustomerSearch("");
  }, [form.kode_pelanggan, open]);

  // Opsi pelanggan hanya dimuat saat role buyer (blok pelanggan tampil).
  const customerQuery = useCustomerOptions(user?.id ?? null, {
    enabled: open && isBuyerUser,
    search: debouncedCustomerSearch,
  });

  const customerOptions = useMemo(() => {
    const options = isBuyerUser ? (customerQuery.data || []) : [];
    // Pelanggan terpilih tetap ditampilkan walau tidak ada di hasil pencarian,
    // supaya label dropdown tidak berubah menjadi placeholder.
    if (form.kode_pelanggan && !options.some((option) => option.value === form.kode_pelanggan)) {
      return [{
        value: form.kode_pelanggan,
        customerId: form.customer_id ?? undefined,
        label: `${form.kode_pelanggan} · ${form.name || user?.name || "Pelanggan"}`,
        keywords: form.email,
        email: form.email,
        name: form.name,
        note: form.catatan_pelanggan,
      }, ...options];
    }
    return options;
  }, [customerQuery.data, form.catatan_pelanggan, form.customer_id, form.email, form.kode_pelanggan, form.name, isBuyerUser, user?.name]);

  const handleRoleChange = useCallback((nextRole) => {
    setForm((current) => (isBuyer(nextRole)
      ? { ...current, role: nextRole }
      // Role non-buyer tidak boleh punya data pelanggan: bersihkan pilihan.
      : { ...current, role: nextRole, kode_pelanggan: "", customer_id: null, catatan_pelanggan: "" }));
  }, []);

  const handleCustomerChange = useCallback((code) => {
    const picked = customerOptions.find((option) => option.value === String(code ?? ""));
    setForm((current) => {
      if (!picked) return { ...current, kode_pelanggan: "", customer_id: null };
      return {
        ...current,
        kode_pelanggan: picked.value,
        // Simpan id baris pelanggan agar backend menautkannya langsung.
        customer_id: picked.customerId ?? current.customer_id ?? null,
        // Email adalah kunci relasi user ↔ pelanggan, jadi email akun
        // disamakan dengan pelanggan yang dipilih agar keduanya tertaut.
        email: picked.email || current.email,
        name: current.name.trim() ? current.name : (picked.name || current.name),
        catatan_pelanggan: picked.note ?? current.catatan_pelanggan,
      };
    });
  }, [customerOptions]);

  const handleSave = useCallback(() => {
    onSave(form);
  }, [form, onSave]);

  if (!open) return null;

  return (
    <form onSubmit={(event) => { event.preventDefault(); if (canSave) handleSave(); }}>
      <FormEditorLayout
        dense
        actions={(
          <FormActionDock
            tone="emerald"
            save={{ icon: isEdit ? "save" : "person_add", label: "Simpan" }}
            disabled={!canSave}
            onSave={handleSave}
            onDelete={onDelete}
            deleteLabel="Hapus"
          />
        )}
      >
        <FormPageLayout dense>
          <div className="space-y-[2px]">
            <FormSection dense icon="badge" title="Informasi Pengguna">
              <FormField dense label="Nama Lengkap" required className="md:col-span-2">
                <input value={form.name} onChange={(event) => setForm((current) => ({ ...current, name: event.target.value }))} className={compactInputClassName} required disabled={saving} />
              </FormField>
              <FormField dense label="Email" required>
                <input type="email" value={form.email} onChange={(event) => setForm((current) => ({ ...current, email: event.target.value }))} className={compactInputClassName} required disabled={saving} />
              </FormField>
              <FormField dense label="Role" required>
                <SearchableSelect
                  value={form.role}
                  onChange={handleRoleChange}
                  options={ROLE_OPTIONS}
                  placeholder="Pilih role"
                  searchPlaceholder="Cari role"
                  clearable={false}
                  buttonClassName="h-9 rounded-md text-[13px]"
                  disabled={saving}
                />
              </FormField>
              <FormField dense label="Status Akun">
                <span className="flex h-9 items-center justify-between gap-2 rounded-md border border-slate-200 bg-white px-2.5">
                  <span className="text-[13px] font-semibold text-slate-700">{form.is_active ? "Aktif" : "Nonaktif"}</span>
                  <InlineActiveSwitch checked={form.is_active} onChange={(checked) => setForm((current) => ({ ...current, is_active: checked }))} showLabel={false} disabled={saving} compact />
                </span>
              </FormField>
              <FormField dense label="Foto Profil">
                <ImageFilePicker
                  variant="avatar"
                  value={form.avatar}
                  onChange={(url) => setForm((current) => ({ ...current, avatar: url }))}
                  scope="profiles"
                  label="Unggah foto"
                  disabled={saving}
                />
              </FormField>
            </FormSection>

            {isBuyerUser ? (
              <FormSection
                dense
                icon="contacts"
                title="Data Pelanggan"
                description="Pilih pelanggan yang akan di-plotting ke akun ini. Email akun mengikuti email pelanggan agar keduanya tertaut."
              >
                <FormField dense label="Pelanggan" className="md:col-span-2">
                  <SearchableSelect
                    value={form.kode_pelanggan}
                    onChange={handleCustomerChange}
                    options={customerOptions}
                    placeholder={customerQuery.isLoading ? "Memuat pelanggan..." : "Pilih pelanggan (kode · nama)"}
                    searchPlaceholder="Cari kode, nama, atau email pelanggan"
                    emptyText={debouncedCustomerSearch ? "Pelanggan tidak ditemukan" : "Pelanggan tanpa akun tidak ditemukan"}
                    onSearch={setCustomerSearch}
                    buttonClassName="h-9 rounded-md text-[13px]"
                    disabled={saving || customerQuery.isLoading}
                  />
                </FormField>
                <FormField dense label="Catatan Pelanggan" className="md:col-span-2">
                  <input value={form.catatan_pelanggan} onChange={(event) => setForm((current) => ({ ...current, catatan_pelanggan: event.target.value }))} className={compactInputClassName} placeholder="Catatan tambahan pelanggan" disabled={saving} />
                </FormField>
              </FormSection>
            ) : (
              <p className="rounded-md bg-slate-50 px-2.5 py-1.5 text-[10px] font-semibold text-slate-500 ring-1 ring-slate-200">
                Role {form.role === "admin" ? "administrator" : "non-buyer"} tidak memiliki data pelanggan.
              </p>
            )}

            {isEdit ? (
              <p className="px-1 text-[10px] font-semibold text-slate-400">
                Terdaftar {formatUserDate(user?.createdAt)} · ID {user?.id || "-"}
              </p>
            ) : null}
            {!canSave && !saving ? (
              <p className="rounded-md bg-amber-50 px-2.5 py-1.5 text-[10px] font-semibold text-amber-700">
                {!form.name.trim() || !emailValid
                  ? "Isi Nama dan Email yang valid untuk mengaktifkan tombol Simpan."
                  : "Belum ada perubahan yang perlu disimpan."}
              </p>
            ) : null}
          </div>
        </FormPageLayout>
      </FormEditorLayout>
      <FormEditorFooter onCancel={onClose} onSave={handleSave} submitLabel="Simpan" submitIcon="save" disabled={!canSave} onDelete={onDelete} deleteLabel="Hapus" tone="emerald" />
    </form>
  );
}

export default AdminUserEditor;
