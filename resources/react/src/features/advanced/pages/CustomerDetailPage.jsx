import { useEffect, useState } from "react";
import { formatPrice } from "@/shared/utils/utils";
import { advancedError, useCreateCustomer, useDeleteCustomer, useUpdateCustomer } from "@/features/advanced/services/advancedMarketplaceService";
import { FormPageLayout } from "@/shared/components/crud/FormPageLayout";
import { ConfirmDialog } from "@/shared/components/crud";
import { InlineActiveSwitch } from "@/shared/components/form/InlineActiveSwitch";
import { FormActionDock, FormEditorFooter, FormEditorLayout } from "@/shared/components/crud";
import { ImageFilePicker } from "@/shared/components/form/ImageFilePicker";
import { FormField, compactInputClassName, compactTextAreaClassName } from "@/shared/components/form/FormField";
import { FormSection } from "@/shared/components/form/FormSection";
import { useFormDirty } from "@/shared/hooks/useFormDirty";
import { useTabDirtyGuard } from "@/shared/hooks/useTabDirtyGuard";
import { toastErrorLocal } from "@/shared/utils/userFeedback";

function formatDate(value) {
  if (!value) return "-";
  const date = new Date(value);
  return Number.isNaN(date.getTime()) ? String(value) : date.toLocaleString("id-ID");
}

// Mode akun saat membuat pelanggan:
//  auto   → tautkan ke akun buyer bila email sudah terdaftar, jika belum buat akun buyer,
//  link   → wajib tautkan ke akun buyer yang sudah ada (berdasarkan email),
//  none   → pelanggan berdiri sendiri tanpa akun user.
const ACCOUNT_MODES = [
  { value: "auto", label: "Otomatis (tautkan / buat akun buyer)" },
  { value: "link", label: "Tautkan ke akun buyer yang sudah ada" },
  { value: "none", label: "Tanpa akun user" },
];

const INITIAL_FORM = {
  name: "",
  email: "",
  code: "",
  phone_number: "",
  address: "",
  note: "",
  is_active: true,
  avatar: "",
  account: "auto",
};

/**
 * Editor upsert pelanggan (versi ringkas).
 *
 * - Padding/jarak dipadatkan (gap 2px) dan input lebih pendek supaya form tidak
 *   boros tempat.
 * - Foto memakai picker varian avatar (kecil), bukan blok gambar besar.
 * - Status memakai istilah "Status Akun": aktif berarti pelanggan memiliki
 *   akun user aktif.
 */
function CustomerDetailForm({ open = true, customer, onClose, onSaved, onDeleted }) {
  const [form, setForm] = useState(INITIAL_FORM);
  const [pristine, setPristine] = useState(INITIAL_FORM);
  const [deleteOpen, setDeleteOpen] = useState(false);
  const dirty = useFormDirty(pristine, form);
  // Tab create/edit hanya meminta konfirmasi saat ditutup bila data di form
  // sudah berubah; tanpa ini tab tertutup dan isian hilang tanpa peringatan.
  useTabDirtyGuard(dirty);
  const createMutation = useCreateCustomer();
  const updateMutation = useUpdateCustomer();
  const deleteMutation = useDeleteCustomer();

  const editing = Boolean(customer);
  const saving = createMutation.isPending || updateMutation.isPending;
  const busy = saving || deleteMutation.isPending;
  const hasAccount = Boolean(customer?.has_account);
  const isStandalone = !editing || !hasAccount;
  const emailOptional = editing && !hasAccount;

  useEffect(() => {
    const initial = customer
      ? {
          name: customer.name || "",
          email: customer.email || "",
          code: customer.code || "",
          phone_number: customer.phone_number || customer.phone || "",
          address: customer.address || "",
          note: customer.note || "",
          is_active: customer.is_active !== false,
          avatar: customer.avatar || "",
          account: "auto",
        }
      : INITIAL_FORM;
    setPristine(initial);
    setForm(initial);
  }, [customer]);

  const emailValid = (!form.email.trim() && emailOptional) || /^\S+@\S+\.\S+$/.test(form.email.trim());
  const canSave = !busy && form.name.trim() !== "" && emailValid && (!editing || dirty);

  const statsLine = editing
    ? `${Number(customer?.orders_count || 0).toLocaleString("id-ID")} pesanan · ${formatPrice(customer?.total_spent)} · terakhir ${formatDate(customer?.last_order_at)}`
    : "";

  const handleSave = async () => {
    if (!form.name.trim()) {
      toastErrorLocal("Simpan Pelanggan", "Nama pelanggan wajib diisi.");
      return;
    }

    if (!emailValid) {
      toastErrorLocal("Simpan Pelanggan", "Email pelanggan belum valid (contoh: nama@email.com).");
      return;
    }

    const payload = {
      name: form.name.trim(),
      email: form.email.trim() ? form.email.trim().toLowerCase() : null,
      code: form.code.trim() || null,
      phone_number: form.phone_number.trim() || null,
      address: form.address.trim() || null,
      note: form.note.trim() || null,
      is_active: form.is_active,
      avatar: form.avatar || null,
    };

    try {
      if (editing) {
        await updateMutation.mutateAsync({ id: customer.id, values: payload });
      } else {
        await createMutation.mutateAsync({ ...payload, account: form.account });
      }
      onSaved?.();
    } catch (error) {
      toastErrorLocal("Simpan Pelanggan", advancedError(error));
    }
  };

  const handleDelete = async () => {
    try {
      await deleteMutation.mutateAsync(customer.id);
      setDeleteOpen(false);
      onDeleted?.();
    } catch (error) {
      toastErrorLocal("Hapus Pelanggan", advancedError(error));
    }
  };

  if (!open) return null;

  return (
    <>
      <form onSubmit={(event) => { event.preventDefault(); if (canSave) void handleSave(); }}>
        <FormEditorLayout
          dense
          actions={(
            <FormActionDock
              tone="emerald"
              save={{ icon: editing ? "save" : "person_add", label: "Simpan" }}
              onSave={() => { void handleSave(); }}
              disabled={!canSave}
              onDelete={editing ? () => setDeleteOpen(true) : undefined}
            />
          )}
        >
          <FormPageLayout dense>
            <div className="space-y-[2px]">
              <FormSection dense icon="contact_page" title="Informasi Pelanggan">
                <FormField dense label="Nama" required className="md:col-span-2">
                  <input value={form.name} onChange={(event) => setForm((current) => ({ ...current, name: event.target.value }))} className={compactInputClassName} placeholder="Nama pelanggan" maxLength={255} disabled={busy} />
                </FormField>
                <FormField dense label="Email" required={!emailOptional} hint={emailOptional ? "Opsional untuk pihak tanpa akun." : "Kunci relasi dengan akun user buyer."}>
                  <input type="email" value={form.email} onChange={(event) => setForm((current) => ({ ...current, email: event.target.value }))} className={compactInputClassName} placeholder="email@contoh.com" maxLength={255} disabled={busy} required={!emailOptional} />
                </FormField>
                <FormField dense label="Kode Pelanggan" hint="Kosongkan untuk dibuat otomatis.">
                  <input value={form.code} onChange={(event) => setForm((current) => ({ ...current, code: event.target.value }))} className={compactInputClassName} placeholder="PLG-001" maxLength={100} disabled={busy} />
                </FormField>
                <FormField dense label="Telepon" className="md:col-span-2">
                  <input value={form.phone_number} onChange={(event) => setForm((current) => ({ ...current, phone_number: event.target.value }))} className={compactInputClassName} placeholder="0812xxxxxxx" maxLength={20} disabled={busy} />
                </FormField>
                <FormField dense label="Alamat" className="md:col-span-2">
                  <textarea value={form.address} onChange={(event) => setForm((current) => ({ ...current, address: event.target.value }))} className={compactTextAreaClassName} placeholder="Alamat pelanggan" maxLength={1000} disabled={busy} />
                </FormField>
                <FormField dense label="Catatan" className="md:col-span-2">
                  <textarea value={form.note} onChange={(event) => setForm((current) => ({ ...current, note: event.target.value }))} className={compactTextAreaClassName} placeholder="Catatan tambahan" maxLength={1000} disabled={busy} />
                </FormField>
              </FormSection>

              <FormSection dense icon="link" title="Akun & Status">
                <FormField dense label="Status Akun" hint={hasAccount ? "Pelanggan ini punya akun user." : "Aktif berarti pelanggan memiliki akun user aktif."}>
                  <span className="flex h-9 items-center justify-between gap-2 rounded-md border border-slate-200 bg-white px-2.5">
                    <span className="text-[13px] font-semibold text-slate-700">{form.is_active ? "Aktif" : "Nonaktif"}</span>
                    <InlineActiveSwitch checked={form.is_active} onChange={(checked) => setForm((current) => ({ ...current, is_active: checked }))} showLabel={false} compact disabled={busy} />
                  </span>
                </FormField>
                <FormField dense label="Foto Pelanggan">
                  <ImageFilePicker
                    variant="avatar"
                    value={form.avatar}
                    onChange={(url) => setForm((current) => ({ ...current, avatar: url }))}
                    scope="profiles"
                    label="Unggah foto"
                    disabled={busy}
                  />
                </FormField>
                {!editing ? (
                  <FormField dense label="Akun User" className="md:col-span-2" hint="Pelanggan tanpa akun dapat di-plotting ke user lewat halaman Manajemen User.">
                    <select
                      value={form.account}
                      onChange={(event) => setForm((current) => ({ ...current, account: event.target.value }))}
                      disabled={busy}
                      className={compactInputClassName}
                    >
                      {ACCOUNT_MODES.map((mode) => (
                        <option key={mode.value} value={mode.value}>{mode.label}</option>
                      ))}
                    </select>
                  </FormField>
                ) : (
                  <FormField dense label="Akun Tertaut" className="md:col-span-2">
                    <span className={`inline-flex h-9 items-center gap-1.5 rounded-md px-2.5 text-[11px] font-bold ${hasAccount ? "bg-emerald-50 text-emerald-700" : "bg-slate-100 text-slate-600"}`}>
                      <span className="material-symbols-outlined text-[14px]">{hasAccount ? "verified_user" : "person_off"}</span>
                      {hasAccount ? "Punya akun user (tertaut lewat email)" : "Belum punya akun user"}
                    </span>
                  </FormField>
                )}
                {isStandalone && editing ? (
                  <p className="md:col-span-2 rounded-md bg-amber-50 px-2.5 py-1.5 text-[10px] font-semibold text-amber-700">
                    Mengisi email akun buyer yang sudah ada akan menautkan pelanggan ini ke akun tersebut.
                  </p>
                ) : null}
              </FormSection>

              {editing ? (
                <p className="px-1 text-[10px] font-semibold text-slate-400">{statsLine}</p>
              ) : null}
              {!canSave && !busy ? (
                <p className="rounded-md bg-amber-50 px-2.5 py-1.5 text-[10px] font-semibold text-amber-700 md:col-span-2">
                  {!form.name.trim()
                    ? "Nama wajib diisi untuk mengaktifkan tombol Simpan."
                    : !emailValid && emailOptional
                      ? "Email harus valid bila diisi."
                      : !emailValid
                        ? "Isi Nama dan Email yang valid untuk mengaktifkan tombol Simpan."
                    : "Belum ada perubahan yang perlu disimpan."}
                </p>
              ) : null}
            </div>
          </FormPageLayout>
        </FormEditorLayout>
        <FormEditorFooter
          onCancel={onClose}
          onSave={() => { void handleSave(); }}
          submitLabel="Simpan"
          submitIcon="save"
          disabled={!canSave}
          onDelete={editing ? () => setDeleteOpen(true) : undefined}
          deleteLabel="Hapus"
          tone="emerald"
        />
      </form>

      <ConfirmDialog
        open={deleteOpen}
        title="Hapus Pelanggan"
        message={`Pelanggan “${customer?.name || ""}” akan dihapus dari daftar. Transaksi lama tetap tersimpan.`}
        confirmLabel="Hapus Pelanggan"
        pending={deleteMutation.isPending}
        onConfirm={handleDelete}
        onClose={() => setDeleteOpen(false)}
      />
    </>
  );
}

export default CustomerDetailForm;
export { CustomerDetailForm };
