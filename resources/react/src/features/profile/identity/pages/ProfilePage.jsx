import { useEffect, useMemo, useRef, useState } from "react";
import { Link, useNavigate } from "react-router-dom";
import {
  CheckCircle2,
  ChevronRight,
  Fingerprint,
  Info,
  KeyRound,
  Lock,
  LogOut,
  MapPinCheck,
  Monitor,
  Plus,
  ShieldCheck,
  Trash2,
  X,
} from "lucide-react";
import { useMutation, useQueryClient } from "@tanstack/react-query";
import { PasswordRequirements } from "@/shared/components/ui/PasswordRequirements";
import { getPasswordError } from "@/shared/utils/passwordPolicy";
import { useAuth } from "@/features/auth/context/AuthContext";
import { profileLayout } from "@/features/profile/components/profileLayoutClasses";
import EmailVerifyDialog from "@/core/engine/EmailVerifyDialog";
import {
  getAddressError,
  useAddresses,
  useCreateAddress,
  useDeleteAddress,
  useUpdateAddress,
} from "@/features/profile/address/addressService";
import { apiClient, getApiMessage } from "@/core/utils/apiClient";
import { resolveMediaUrl } from "@/core/utils/mediaUrl";
import {
  getMediaUploadError,
  uploadMarketplaceImage,
} from "@/shared/services/mediaUploadService";
import AddressMapTracker from "@/features/profile/address/components/AddressMapTracker";
import { ConfirmDialog } from "@/shared/components/crud/ConfirmDialog";
import { cn } from "@/shared/utils/utils";
import { confirmLogout, toastError, toastSuccess } from "@/shared/utils/userFeedback";
import DevicesTab from "@/features/profile/devices/DevicesTab";
import AccountDeletionTab from "@/features/profile/devices/AccountDeletionTab";

const TABS = [
  { key: "biodata", label: "Biodata" },
  { key: "alamat", label: "Alamat" },
  { key: "keamanan", label: "Keamanan" },
  { key: "perangkat", label: "Perangkat" },
  { key: "hapus-akun", label: "Hapus Akun" },
];

const EMPTY_ADDRESS = {
  label: "Rumah",
  recipientName: "",
  phoneNumber: "",
  country: "Indonesia",
  province: "",
  cityOrRegency: "",
  district: "",
  subdistrict: "",
  postalCode: "",
  fullAddress: "",
  notes: "",
  latitude: "",
  longitude: "",
  isPrimary: false,
};

const ADDRESS_REQUIRED_FIELDS = [
  "label",
  "recipientName",
  "phoneNumber",
  "country",
  "province",
  "cityOrRegency",
  "district",
  "subdistrict",
  "postalCode",
  "fullAddress",
  "latitude",
];

const ADDRESS_FIELD_LABELS = {
  label: "Label Alamat",
  recipientName: "Nama Penerima",
  phoneNumber: "Nomor Telepon",
  country: "Negara",
  province: "Provinsi",
  cityOrRegency: "Kota / Kabupaten",
  district: "Kecamatan",
  subdistrict: "Kelurahan / Desa",
  postalCode: "Kode Pos",
  fullAddress: "Alamat Lengkap",
  latitude: "Pinpoint Lokasi",
  longitude: "Pinpoint Lokasi",
};

function Field({ label, hint, children }) {
  return (
    <label className="block">
      <span className="mb-1.5 block text-xs font-semibold text-slate-600">
        {label}
      </span>
      {children}
      {hint ? (
        <span className="mt-1 block text-[11px] leading-4 text-slate-400">
          {hint}
        </span>
      ) : null}
    </label>
  );
}

function BiodataTab({ user, refreshMe }) {
  const [form, setForm] = useState({
    name: user.name || "",
    email: user.email || "",
  });
  const [message, setMessage] = useState("");
  const [verifyOpen, setVerifyOpen] = useState(false);
  const mutation = useMutation({
    mutationFn: async ({ verification_code } = {}) => {
      const response = await apiClient.put(
        `/api/v1/identity/users/${user.id}`,
        {
          ...form,
          verification_code,
        },
      );
      return response.data;
    },
    onSuccess: async () => {
      await refreshMe?.();
      toastSuccess("Biodata", "Biodata berhasil diperbarui.");
    },
    onError: (error) =>
      toastError("Biodata", getApiMessage(error, "Biodata gagal diperbarui.")),
  });

  const handleSave = () => {
    setMessage("");

    if (!form.name.trim()) {
      setMessage("Nama lengkap wajib diisi.");
      return;
    }

    if (!form.email.trim()) {
      setMessage("Email wajib diisi.");
      return;
    }

    setVerifyOpen(true);
  };

  return (
    <div className="w-full">
      <div className="w-full rounded-xl border border-slate-200 bg-white p-4 sm:p-5">
        <div className="grid gap-4 sm:grid-cols-2">
          <Field
            label="Nama lengkap"
            hint="Nama ini tampil di akun marketplace kamu."
          >
            <input
              value={form.name}
              onChange={(event) =>
                setForm((current) => ({ ...current, name: event.target.value }))
              }
              className="h-11 w-full rounded-lg border border-slate-200 bg-white px-3 text-sm font-medium text-slate-900 outline-none transition focus:border-[var(--color-primary)] focus:ring-2 focus:ring-[var(--color-primary)]/10"
              autoComplete="name"
            />
          </Field>
          <Field
            label="Email"
            hint="Perubahan email diverifikasi lewat kode yang dikirim ke email baru."
          >
            <input
              type="email"
              value={form.email}
              onChange={(event) =>
                setForm((current) => ({ ...current, email: event.target.value }))
              }
              className="h-11 w-full rounded-lg border border-slate-200 bg-white px-3 text-sm font-medium text-slate-900 outline-none transition focus:border-[var(--color-primary)] focus:ring-2 focus:ring-[var(--color-primary)]/10"
              autoComplete="email"
            />
          </Field>
        </div>

        {message ? (
          <p className="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-sm font-medium text-amber-700">
            {message}
          </p>
        ) : null}

        <div className="mt-5 flex items-center justify-end border-t border-slate-100 pt-4">
          <button
            type="button"
            disabled={mutation.isPending}
            onClick={handleSave}
            className={profileLayout.primaryButton}
          >
            {mutation.isPending ? "Menyimpan..." : "Simpan Perubahan"}
          </button>
        </div>
      </div>

      <EmailVerifyDialog
        open={verifyOpen}
        onClose={() => setVerifyOpen(false)}
        title="Verifikasi perubahan biodata"
        description="Masukkan kode verifikasi yang dikirim ke email kamu untuk menyimpan perubahan biodata."
        onVerify={async (code) => {
          await mutation.mutateAsync({ verification_code: code });
        }}
        onVerified={() => setVerifyOpen(false)}
      />
    </div>
  );
}

function AddressForm({ initialValue, onClose }) {
  const [form, setForm] = useState(initialValue || EMPTY_ADDRESS);
  const [message, setMessage] = useState("");
  const [fieldErrors, setFieldErrors] = useState({});
  const fieldRefs = useRef({});
  const createMutation = useCreateAddress();
  const updateMutation = useUpdateAddress();
  const isEdit = Boolean(initialValue?.id);
  const pending = createMutation.isPending || updateMutation.isPending;

  const addressValues = useMemo(
    () => ({
      country: form.country,
      province: form.province,
      cityOrRegency: form.cityOrRegency,
      district: form.district,
      subdistrict: form.subdistrict,
      postalCode: form.postalCode,
      fullAddress: form.fullAddress,
    }),
    [
      form.cityOrRegency,
      form.country,
      form.district,
      form.fullAddress,
      form.postalCode,
      form.province,
      form.subdistrict,
    ],
  );

  const update = (key, value) => {
    setMessage("");
    setFieldErrors((current) => {
      if (!current[key]) {
        return current;
      }

      const next = { ...current };
      delete next[key];

      return next;
    });
    setForm((current) => ({ ...current, [key]: value }));
  };

  const registerField = (key) => (node) => {
    if (node) {
      fieldRefs.current[key] = node;
    } else {
      delete fieldRefs.current[key];
    }
  };

  const focusFirstInvalidField = (keys) => {
    const targetKey = keys[0];
    if (!targetKey) {
      return;
    }

    window.requestAnimationFrame(() => {
      const node = fieldRefs.current[targetKey];

      if (node && typeof node.scrollIntoView === "function") {
        node.scrollIntoView({ block: "center", behavior: "smooth" });
      }

      const focusable =
        node && typeof node.focus === "function"
          ? node
          : node?.querySelector?.("input, textarea, select, button, [tabindex]");

      if (focusable && typeof focusable.focus === "function") {
        window.setTimeout(() => focusable.focus({ preventScroll: true }), 260);
      }
    });
  };

  const resolveAddress = (address) => {
    setForm((current) => ({
      ...current,
      country: address.country || current.country,
      province: address.province || current.province,
      cityOrRegency: address.cityOrRegency || current.cityOrRegency,
      district: address.district || current.district,
      subdistrict: address.subdistrict || current.subdistrict,
      postalCode: address.postalCode || current.postalCode,
      fullAddress: address.fullAddress || current.fullAddress,
    }));
  };

  const setCoordinate = ({ latitude, longitude }) => {
    setForm((current) => ({
      ...current,
      latitude,
      longitude,
    }));
    setFieldErrors((current) => {
      if (!current.latitude && !current.longitude) {
        return current;
      }

      const next = { ...current };
      delete next.latitude;
      delete next.longitude;

      return next;
    });
  };

  const validate = () => {
    const errors = {};
    const invalidKeys = [];

    for (const key of ADDRESS_REQUIRED_FIELDS) {
      if (String(form[key] ?? "").trim() === "") {
        errors[key] = `${ADDRESS_FIELD_LABELS[key] ?? "Field ini"} wajib diisi.`;
        invalidKeys.push(key);
      }
    }

    if (
      errors.latitude &&
      String(form.longitude ?? "").trim() !== "" &&
      !errors.longitude
    ) {
      delete errors.latitude;
      invalidKeys.splice(invalidKeys.indexOf("latitude"), 1);
    }

    if (
      errors.longitude &&
      String(form.latitude ?? "").trim() !== "" &&
      !errors.latitude
    ) {
      delete errors.longitude;
      invalidKeys.splice(invalidKeys.indexOf("longitude"), 1);
    }

    setFieldErrors(errors);

    return invalidKeys;
  };

  const submit = async () => {
    const invalidKeys = validate();

    if (invalidKeys.length) {
      const firstLabel =
        ADDRESS_FIELD_LABELS[invalidKeys[0]] ?? "beberapa field wajib";

      setMessage(
        `Lengkapi field yang ditandai merah, mulai dari ${firstLabel}.`,
      );
      focusFirstInvalidField(invalidKeys);
      return;
    }

    try {
      setMessage("");
      const values = { ...form };

      if (isEdit) {
        await updateMutation.mutateAsync({
          id: initialValue.id,
          values,
        });
      } else {
        await createMutation.mutateAsync(values);
      }

      toastSuccess("Simpan Alamat", isEdit ? "Alamat berhasil diperbarui." : "Alamat berhasil ditambahkan.");
      onClose();
    } catch (error) {
      toastError("Simpan Alamat", getAddressError(error));
    }
  };

  return (
    <div className="max-w-[760px] space-y-5">
      <div className="grid gap-4 sm:grid-cols-2">
        {[
          { key: "label", label: "Label Alamat" },
          { key: "recipientName", label: "Nama Penerima" },
          { key: "phoneNumber", label: "Nomor Telepon" },
          { key: "country", label: "Negara" },
          { key: "province", label: "Provinsi" },
          { key: "cityOrRegency", label: "Kota / Kabupaten" },
          { key: "district", label: "Kecamatan" },
          { key: "subdistrict", label: "Kelurahan / Desa" },
          { key: "postalCode", label: "Kode Pos" },
        ].map((field) => (
          <label key={field.key} className="space-y-1.5">
            <span className="text-xs font-semibold text-slate-500">
              {field.label}
            </span>
            <input
              ref={registerField(field.key)}
              value={form[field.key]}
              onChange={(event) => update(field.key, event.target.value)}
              aria-invalid={Boolean(fieldErrors[field.key])}
              className={`h-11 w-full rounded-xl border px-3 text-sm outline-none ${
                fieldErrors[field.key]
                  ? "border-red-400 focus:border-red-500 focus:ring-2 focus:ring-red-500/10"
                  : "border-slate-200 focus:border-[var(--color-primary)]"
              }`}
            />
            {fieldErrors[field.key] ? (
              <span className="block text-xs font-semibold text-red-500">
                {fieldErrors[field.key]}
              </span>
            ) : null}
          </label>
        ))}
      </div>

      <label className="block space-y-1.5">
        <span className="text-xs font-semibold text-slate-500">
          Alamat Lengkap
        </span>
        <textarea
          ref={registerField("fullAddress")}
          value={form.fullAddress}
          onChange={(event) => update("fullAddress", event.target.value)}
          aria-invalid={Boolean(fieldErrors.fullAddress)}
          className={`min-h-24 w-full rounded-xl border px-3 py-3 text-sm outline-none ${
            fieldErrors.fullAddress
              ? "border-red-400 focus:border-red-500 focus:ring-2 focus:ring-red-500/10"
              : "border-slate-200 focus:border-[var(--color-primary)]"
          }`}
        />
        {fieldErrors.fullAddress ? (
          <span className="block text-xs font-semibold text-red-500">
            {fieldErrors.fullAddress}
          </span>
        ) : null}
      </label>

      <label className="block space-y-1.5">
        <span className="text-xs font-semibold text-slate-500">
          Catatan / Patokan
        </span>
        <input
          value={form.notes}
          onChange={(event) => update("notes", event.target.value)}
          className="h-11 w-full rounded-xl border border-slate-200 px-3 text-sm outline-none focus:border-[var(--color-primary)]"
        />
      </label>

      <div
        ref={registerField("latitude")}
        className={`rounded-2xl border p-1 ${
          fieldErrors.latitude || fieldErrors.longitude
            ? "border-red-400"
            : "border-transparent"
        }`}
      >
        <AddressMapTracker
          latitude={form.latitude}
          longitude={form.longitude}
          addressValues={addressValues}
          onCoordinateChange={setCoordinate}
          onAddressResolved={resolveAddress}
        />
        {fieldErrors.latitude || fieldErrors.longitude ? (
          <p className="mt-1 px-2 pb-1 text-xs font-semibold text-red-500">
            {fieldErrors.latitude || fieldErrors.longitude}
          </p>
        ) : null}
      </div>

      <div className="grid gap-4 sm:grid-cols-2">
        <label className="space-y-1.5">
          <span className="text-xs font-semibold text-slate-500">Latitude</span>
          <input
            readOnly
            value={form.latitude}
            className="h-11 w-full rounded-xl border border-slate-200 bg-slate-100 px-3 text-sm text-slate-500 outline-none"
          />
        </label>
        <label className="space-y-1.5">
          <span className="text-xs font-semibold text-slate-500">
            Longitude
          </span>
          <input
            readOnly
            value={form.longitude}
            className="h-11 w-full rounded-xl border border-slate-200 bg-slate-100 px-3 text-sm text-slate-500 outline-none"
          />
        </label>
      </div>

      <label className="flex items-center gap-2 text-sm text-slate-600">
        <input
          type="checkbox"
          checked={form.isPrimary}
          onChange={(event) => update("isPrimary", event.target.checked)}
          className="accent-[var(--color-primary)]"
        />
        Jadikan alamat utama
      </label>

      {message ? <p className="text-sm text-red-500">{message}</p> : null}

      <div className="flex justify-end gap-3">
        <button
          type="button"
          onClick={onClose}
          className={profileLayout.secondaryButton}
        >
          Batal
        </button>
        <button
          type="button"
          disabled={pending}
          onClick={submit}
          className={profileLayout.primaryButton}
        >
          Simpan Alamat
        </button>
      </div>
    </div>
  );
}

function AlamatTab() {
  const addressesQuery = useAddresses();
  const deleteMutation = useDeleteAddress();
  const [editing, setEditing] = useState(null);
  const [showForm, setShowForm] = useState(false);
  const [deleteTarget, setDeleteTarget] = useState(null);
  const addresses = addressesQuery.data || [];

  const confirmDelete = () => {
    if (!deleteTarget) return;
    deleteMutation.mutate(deleteTarget.id, {
      onSettled: () => setDeleteTarget(null),
    });
  };

  const closeForm = () => {
    setShowForm(false);
    setEditing(null);
  };

  return (
    <div className="w-full max-w-2xl">
      <div className="mb-3 flex h-8 justify-end">
        <button
          type="button"
          onClick={() => setShowForm(true)}
          className="inline-flex items-center gap-2 text-sm font-semibold text-[var(--color-primary)] hover:underline"
        >
          <Plus size={16} />
          Tambah Alamat
        </button>
      </div>
      
      {!addressesQuery.isLoading && !addresses.length ? (
        <p className="py-2 text-sm text-slate-500">
          Belum ada alamat tersimpan.
        </p>
      ) : null}
      <div>
        {addresses.map((address) => (
          <div key={address.id} className="group py-3">
            <div className="mb-2 flex items-start justify-between gap-2">
              <div className="flex items-center gap-3">
                <span className="text-sm font-semibold text-slate-950">
                  {address.label}
                </span>
                {address.isPrimary ? (
                  <span className="rounded-full border border-[var(--color-primary)]/25 bg-[var(--color-primary-soft-strong)] px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider text-[var(--color-primary)]">
                    Utama
                  </span>
                ) : null}
              </div>
              <div className="flex items-center gap-3 opacity-0 transition group-hover:opacity-100">
                <button
                  type="button"
                  onClick={() => {
                    setEditing(address);
                    setShowForm(true);
                  }}
                  className="text-sm font-semibold text-slate-400 hover:text-[var(--color-primary)]"
                >
                  Ubah
                </button>
                <button
                  type="button"
                  disabled={deleteMutation.isPending}
                  onClick={() => setDeleteTarget(address)}
                  className="text-slate-400 hover:text-red-500"
                >
                  <Trash2 size={16} />
                </button>
              </div>
            </div>
            <h4 className="text-[15px] font-semibold text-slate-950">
              {address.recipientName}
            </h4>
            <p className="mt-1 text-sm text-slate-500">{address.phoneNumber}</p>
            <p className="mt-1 text-sm leading-6 text-slate-500">
              {[
                address.fullAddress,
                address.subdistrict,
                address.district,
                address.cityOrRegency,
                address.province,
                address.postalCode,
              ]
                .filter(Boolean)
                .join(", ")}
            </p>
            {address.notes ? (
              <p className="mt-1 text-xs font-medium text-slate-400">
                {address.notes}
              </p>
            ) : null}
            {address.latitude && address.longitude ? (
              <p className="mt-3 flex items-center gap-1.5 text-[13px] font-semibold text-[var(--color-primary)]">
                <MapPinCheck size={15} />
                Pinpoint akurat
              </p>
            ) : null}
            <hr className="mt-3 border-[#e5e7eb]" />
          </div>
        ))}
      </div>

      {showForm ? (
        <div className="fixed inset-0 z-[130] flex items-start justify-center overflow-y-auto bg-slate-950/45 p-3 backdrop-blur-sm sm:items-center sm:p-6">
          <div className="w-full max-w-3xl overflow-hidden rounded-2xl bg-white shadow-2xl">
            <div className="flex items-start justify-between gap-3 border-b border-slate-100 px-4 py-3">
              <div>
                <h2 className="text-lg font-bold text-slate-950">
                  {editing ? "Ubah Alamat" : "Tambah Alamat"}
                </h2>
                <p className="mt-0.5 text-xs text-slate-500">
                  Lengkapi data penerima dan pinpoint lokasi pengiriman.
                </p>
              </div>
              <button
                type="button"
                onClick={closeForm}
                aria-label="Tutup"
                className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
              >
                <X size={18} />
              </button>
            </div>
            <div className="max-h-[75vh] overflow-y-auto p-4">
              <AddressForm initialValue={editing} onClose={closeForm} />
            </div>
          </div>
        </div>
      ) : null}

      <ConfirmDialog
        open={Boolean(deleteTarget)}
        title="Hapus Alamat"
        message={`Alamat ${deleteTarget?.label ? `“${deleteTarget.label}” ` : ""}akan dihapus dari daftar alamat kamu.`}
        confirmLabel="Hapus Alamat"
        pending={deleteMutation.isPending}
        onClose={() => setDeleteTarget(null)}
        onConfirm={confirmDelete}
      />
    </div>
  );
}

function PasswordModal({ open, userId, onClose, onSuccess }) {
  const [form, setForm] = useState({
    password: "",
    confirmation: "",
  });
  const [message, setMessage] = useState("");
  const [verifyOpen, setVerifyOpen] = useState(false);
  const [saving, setSaving] = useState(false);
  const [success, setSuccess] = useState(false);

  useEffect(() => {
    if (!open) {
      return;
    }

    setForm({
      password: "",
      confirmation: "",
    });
    setMessage("");
    setVerifyOpen(false);
    setSuccess(false);
  }, [open]);

  const handleSubmit = () => {
    setMessage("");

    const passwordIssue = getPasswordError(form.password, { label: "Kata sandi" });

    if (passwordIssue) {
      setMessage(passwordIssue);
      return;
    }

    if (form.password !== form.confirmation) {
      setMessage("Konfirmasi kata sandi tidak cocok.");
      return;
    }

    setVerifyOpen(true);
  };

  if (!open) {
    return null;
  }

  return (
    <>
      <div className="fixed inset-0 z-[130] flex items-center justify-center bg-slate-950/45 p-4 backdrop-blur-sm">
        <div className="w-full max-w-md overflow-hidden rounded-3xl bg-white shadow-2xl">
          <div className="flex items-center justify-between border-b border-slate-100 px-6 py-5">
            <div>
              <p className="text-xs font-black uppercase tracking-[0.18em] text-[var(--color-primary)]">
                Keamanan akun
              </p>
              <h2 className="mt-1 text-xl font-black text-slate-950">
                Tambahkan kata sandi
              </h2>
            </div>
            <button
              type="button"
              onClick={onClose}
              className="flex h-10 w-10 items-center justify-center rounded-full text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
              aria-label="Tutup"
            >
              <X size={20} />
            </button>
          </div>

          {success ? (
            <div className="flex flex-col items-center px-6 py-10 text-center">
              <span className="flex h-16 w-16 items-center justify-center rounded-full bg-[var(--color-primary-soft)]">
                <CheckCircle2 size={34} className="text-[var(--color-primary)]" />
              </span>
              <h3 className="mt-4 text-lg font-black text-slate-950">
                Kata Sandi Berhasil Ditambahkan
              </h3>
              <p className="mt-2 max-w-[320px] text-sm leading-6 text-slate-500">
                Sekarang akun kamu juga bisa masuk menggunakan email dan kata sandi
                tanpa menghapus koneksi Google.
              </p>
            </div>
          ) : (
          <div className="space-y-4 px-6 py-5">
            <p className="text-sm leading-6 text-slate-500">
              Kata sandi memungkinkan akun Google ini masuk menggunakan email dan
              kata sandi tanpa menghapus koneksi Google.
            </p>

            <label className="block space-y-2">
              <span className="text-xs font-bold text-slate-600">
                Kata sandi baru
              </span>
              <input
                type="password"
                value={form.password}
                onChange={(event) =>
                  setForm((current) => ({
                    ...current,
                    password: event.target.value,
                  }))
                }
                className="h-11 w-full rounded-xl border border-slate-200 px-3 text-sm outline-none transition focus:border-[var(--color-primary)] focus:ring-2 focus:ring-[var(--color-primary)]/10"
                autoComplete="new-password"
              />
            </label>

            <PasswordRequirements value={form.password} />

            <label className="block space-y-2">
              <span className="text-xs font-bold text-slate-600">
                Konfirmasi kata sandi
              </span>
              <input
                type="password"
                value={form.confirmation}
                onChange={(event) =>
                  setForm((current) => ({
                    ...current,
                    confirmation: event.target.value,
                  }))
                }
                className="h-11 w-full rounded-xl border border-slate-200 px-3 text-sm outline-none transition focus:border-[var(--color-primary)] focus:ring-2 focus:ring-[var(--color-primary)]/10"
                autoComplete="new-password"
              />
            </label>

            {message ? (
              <p className="rounded-xl bg-red-50 px-4 py-3 text-sm font-semibold text-red-600">
                {message}
              </p>
            ) : null}
          </div>
          )}

          {!success ? (
          <div className="flex justify-end gap-3 border-t border-slate-100 px-6 py-4">
            <button
              type="button"
              onClick={onClose}
              className={profileLayout.secondaryButton}
            >
              Batal
            </button>
            <button
              type="button"
              onClick={handleSubmit}
              disabled={saving}
              className={profileLayout.primaryButton}
            >
              Simpan Kata Sandi
            </button>
          </div>
          ) : null}
        </div>
      </div>

      <EmailVerifyDialog
        open={verifyOpen}
        onClose={() => setVerifyOpen(false)}
        title="Verifikasi tambah kata sandi"
        description="Masukkan kode verifikasi yang dikirim ke email kamu untuk menambahkan kata sandi akun."
        onVerify={async (code) => {
          setSaving(true);
          try {
            await apiClient.put(`/api/v1/identity/users/${userId}`, {
              password: form.password,
              verification_code: code,
            });
          } finally {
            setSaving(false);
          }
        }}
        onVerified={() => {
          setVerifyOpen(false);
          setSuccess(true);
          onSuccess?.();
          window.setTimeout(() => {
            setSuccess(false);
            onClose?.();
          }, 1800);
        }}
      />
    </>
  );
}

function KeamananTab({ onLogout, onAddPassword }) {
  const { changePassword } = useAuth();
  const authUser = useAuth()?.user;
  const hasPassword = Boolean(authUser?.has_password);
  const [form, setForm] = useState({
    current_password: "",
    new_password: "",
    new_password_confirmation: "",
  });
  const [message, setMessage] = useState("");
  const [verifyOpen, setVerifyOpen] = useState(false);

  const currentDevice = `${navigator.userAgent.includes("Windows") ? "Windows" : "Perangkat"} • ${navigator.language}`;

  const handleChangePassword = () => {
    setMessage("");

    if (!form.current_password) {
      setMessage("Password saat ini wajib diisi.");
      return;
    }
    const passwordIssue = getPasswordError(form.new_password, { label: "Password baru" });

    if (passwordIssue) {
      setMessage(passwordIssue);
      return;
    }

    if (form.new_password !== form.new_password_confirmation) {
      setMessage("Konfirmasi password tidak cocok.");
      return;
    }

    setVerifyOpen(true);
  };

  return (
    <div className="max-w-[760px] space-y-0.5">
      <div className="mb-4 flex gap-2 border-l-2 border-[var(--color-primary)] bg-[var(--color-primary-soft)] px-3 py-2.5 text-sm leading-6 text-slate-600">
        <Info className="mt-0.5 shrink-0 text-[var(--color-primary)]" size={18} />
        <p>
          Bila terdapat aktivitas tidak dikenal, segera keluar dari perangkat
          dan perbarui kata sandi melalui pengaturan keamanan.
        </p>
      </div>

      {!hasPassword && (
        <button
          type="button"
          onClick={onAddPassword}
          className="mb-4 inline-flex h-9 items-center gap-2 text-sm font-bold text-red-600 transition hover:text-red-700 hover:underline"
        >
          <KeyRound size={16} />
          Tambahkan kata sandi
        </button>
      )}

      {hasPassword && (
        <div className="mb-4">
          <h3 className="mb-2 text-xs font-bold uppercase tracking-[0.18em] text-slate-400">
            Ubah Kata Sandi
          </h3>
          <div className="space-y-2.5 rounded-xl border border-slate-100 bg-white p-3">
            <label className="block space-y-2">
              <span className="text-xs font-bold text-slate-600">Password saat ini</span>
              <input
                type="password"
                value={form.current_password}
                onChange={(e) => setForm((p) => ({ ...p, current_password: e.target.value }))}
                className="h-11 w-full rounded-xl border border-slate-200 px-3 text-sm outline-none transition focus:border-[var(--color-primary)] focus:ring-2 focus:ring-[var(--color-primary)]/10"
                autoComplete="current-password"
              />
            </label>
            <label className="block space-y-2">
              <span className="text-xs font-bold text-slate-600">Password baru</span>
              <input
                type="password"
                value={form.new_password}
                onChange={(e) => setForm((p) => ({ ...p, new_password: e.target.value }))}
                className="h-11 w-full rounded-xl border border-slate-200 px-3 text-sm outline-none transition focus:border-[var(--color-primary)] focus:ring-2 focus:ring-[var(--color-primary)]/10"
                autoComplete="new-password"
              />
            </label>

            <PasswordRequirements value={form.new_password} />
            <label className="block space-y-2">
              <span className="text-xs font-bold text-slate-600">Konfirmasi password baru</span>
              <input
                type="password"
                value={form.new_password_confirmation}
                onChange={(e) => setForm((p) => ({ ...p, new_password_confirmation: e.target.value }))}
                className="h-11 w-full rounded-xl border border-slate-200 px-3 text-sm outline-none transition focus:border-[var(--color-primary)] focus:ring-2 focus:ring-[var(--color-primary)]/10"
                autoComplete="new-password"
              />
            </label>

            {message && (
              <p className="rounded-xl bg-red-50 px-4 py-3 text-sm font-semibold text-red-600">{message}</p>
            )}

            <button
              type="button"
              onClick={handleChangePassword}
              className="h-11 rounded-xl bg-[var(--color-primary)] px-6 text-sm font-black text-white shadow-[0_14px_30px_rgba(3,172,14,0.24)] hover:bg-[var(--color-primary-hover)] disabled:cursor-not-allowed disabled:opacity-70"
            >
              Ubah Password
            </button>
          </div>
        </div>
      )}

      <h3 className="mb-2 text-xs font-bold uppercase tracking-[0.18em] text-slate-400">
        Perangkat Aktif
      </h3>
      <div className="group flex items-center gap-2 py-2">
        <Monitor className="text-[var(--color-primary)]" size={24} />
        <div>
          <b className="block text-[15px] font-medium text-slate-950">
            Browser saat ini
          </b>
          <span className="text-xs text-slate-400">
            {currentDevice} •{" "}
            <span className="text-[var(--color-primary)]">Sedang aktif</span>
          </span>
        </div>
      </div>
      <hr className="border-[#e5e7eb]" />
      <button
        type="button"
        onClick={onLogout}
        className="mt-3 inline-flex h-9 items-center gap-2 text-sm font-semibold text-red-500 hover:text-red-600"
      >
        <LogOut size={16} />
        Logout Device Ini
      </button>

      <EmailVerifyDialog
        open={verifyOpen}
        onClose={() => setVerifyOpen(false)}
        title="Verifikasi ubah password"
        description="Masukkan kode verifikasi yang dikirim ke email kamu untuk mengubah password."
        onVerify={async (code, captcha_token) => {
          await changePassword({
            current_password: form.current_password,
            new_password: form.new_password,
            new_password_confirmation: form.new_password_confirmation,
            verification_code: code,
            captcha_token,
          });
        }}
        onVerified={() => {
          setVerifyOpen(false);
          setForm({ current_password: "", new_password: "", new_password_confirmation: "" });
          toastSuccess("Ubah Password", "Password berhasil diubah! Semua sesi lain telah logout.");
        }}
      />
    </div>
  );
}

export default function ProfilePage({ defaultTab = "biodata" }) {
  const { user: authUser, logout, refreshMe } = useAuth();
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const [activeTab, setActiveTab] = useState(defaultTab);
  const [showPasswordModal, setShowPasswordModal] = useState(false);
  const [photoBusy, setPhotoBusy] = useState(false);
  const [photoError, setPhotoError] = useState("");
  const [pendingAvatarUrl, setPendingAvatarUrl] = useState("");
  const [avatarVerifyOpen, setAvatarVerifyOpen] = useState(false);

  useEffect(() => setActiveTab(defaultTab), [defaultTab]);

  const user = {
    id: authUser?.id || "",
    name: authUser?.name || "User",
    email: authUser?.email || "",
    username:
      authUser?.username || String(authUser?.email || "user").split("@")[0],
    avatar: authUser?.avatar || authUser?.photoURL || "",
  };
  const initial = user.name.slice(0, 1).toUpperCase();
  const avatarUrl = resolveMediaUrl(user.avatar);
  const hasPassword = Boolean(authUser?.has_password);

  const handlePhotoChange = async (event) => {
    const file = event.target.files?.[0];
    event.target.value = "";
    if (!file || photoBusy || !user.id) return;
    setPhotoBusy(true);
    setPhotoError("");
    try {
      const uploaded = await uploadMarketplaceImage(file, "profiles");
      setPendingAvatarUrl(uploaded?.url || "");
      setAvatarVerifyOpen(true);
    } catch (error) {
      setPhotoError(getMediaUploadError(error));
    } finally {
      setPhotoBusy(false);
    }
  };

  const handleLogout = async () => {
    if (!(await confirmLogout())) return;
    await logout?.();
    queryClient.clear();
    try {
      window.close();
    } catch {
      // Cross-Origin-Opener-Policy can block window.closed access
    }
    window.setTimeout(() => {
      try {
        if (window.closed) return;
      } catch {
        // COOP may block window.closed check
      }
      navigate("/", { replace: true });
    }, 120);
  };


  return (
    <section className={profileLayout.page}>
      <aside
        className="hidden h-full w-[360px] shrink-0 flex-col overflow-y-auto border-r border-[#e5e7eb] bg-white md:flex"
        aria-label="Profil pengguna"
      >
        <div className="flex flex-col items-center border-b border-[#e5e7eb] px-3 py-3 text-center">
          <div className="mb-2 flex h-24 w-24 items-center justify-center overflow-hidden rounded-full bg-[var(--color-primary)] text-4xl font-bold text-white shadow-inner">
            {avatarUrl ? (
              <img
                src={avatarUrl}
                alt={user.name}
                className="h-full w-full rounded-full object-cover"
              />
            ) : (
              initial
            )}
          </div>

          {photoError ? (
            <p className="mt-0.5 max-w-[260px] text-xs font-semibold text-red-600">
              {photoError}
            </p>
          ) : null}

        </div>
        <div className="py-2">
          {!hasPassword ? (
            <div>
              <button
                type="button"
                onClick={() => setShowPasswordModal(true)}
                className="flex h-11 w-full items-center justify-between px-3 text-left text-sm font-medium text-slate-800 transition hover:bg-[var(--color-primary-soft)] hover:text-[var(--color-primary)]"
              >
                <span className="flex items-center gap-3 font-semibold text-red-600">
                  <KeyRound size={16} className="text-red-500" />
                  Tambah Kata Sandi
                </span>
                <ChevronRight size={16} className="text-red-400" />
              </button>
              <hr className="border-[#e5e7eb]" />
            </div>
          ) : null}

          {[
            { label: "PIN Marketplace", icon: Lock },
            { label: "Verifikasi Instan", icon: Fingerprint },
          ].map(({ label, icon: Icon }) => (
            <div key={label}>
              <button
                type="button"
                className="flex h-11 w-full items-center justify-between px-3 text-left text-sm font-medium text-slate-800 transition hover:bg-[var(--color-primary-soft)] hover:text-[var(--color-primary)]"
              >
                <span className="flex items-center gap-3">
                  <Icon size={16} className="text-slate-400" />
                  {label}
                </span>
                <ChevronRight size={16} className="text-slate-400" />
              </button>
              <hr className="border-[#e5e7eb]" />
            </div>
          ))}

          <Link
            to="/profile/notifications"
            className="flex h-11 w-full items-center justify-between px-3 text-left text-sm font-medium text-slate-800 transition hover:bg-[var(--color-primary-soft)] hover:text-[var(--color-primary)]"
          >
            <span className="flex items-center gap-3">
              <ShieldCheck size={16} className="text-slate-400" />
              Pusat Keamanan
            </span>
            <ChevronRight size={16} className="text-slate-400" />
          </Link>

          <div className="mt-2 px-0.5 pb-1">
            <button
              type="button"
              onClick={handleLogout}
              className="flex h-9 w-full items-center justify-center gap-2 rounded-lg border border-red-100 bg-red-50 text-sm font-semibold text-red-600 transition hover:bg-red-100"
            >
              <LogOut size={16} />
              Logout Device Ini
            </button>
          </div>
        </div>
      </aside>

      <div className={profileLayout.contentShell}>
        <div className={profileLayout.contentInner}>
          <div
            className="mb-4 grid gap-0.5 border-b border-[#e5e7eb]"
            style={{ gridTemplateColumns: `repeat(${TABS.length}, minmax(0, 1fr))` }}
            role="tablist"
          >
            {TABS.map((tab) => (
              <button
                key={tab.key}
                type="button"
                onClick={() => setActiveTab(tab.key)}
                className={cn(
                  "flex h-9 items-center justify-center truncate border-b-2 px-1 text-[13px] font-semibold transition sm:text-sm",
                  activeTab === tab.key
                    ? "border-[var(--color-primary)] text-[var(--color-primary)]"
                    : "border-transparent text-slate-400 hover:text-slate-900",
                )}
              >
                {tab.label}
              </button>
            ))}
          </div>
          {activeTab === "biodata" ? (
            <BiodataTab user={user} refreshMe={refreshMe} />
          ) : null}
          {activeTab === "alamat" ? <AlamatTab /> : null}
          {activeTab === "keamanan" ? (
            <KeamananTab
              onLogout={handleLogout}
              onAddPassword={() => setShowPasswordModal(true)}
            />
          ) : null}
          {activeTab === "perangkat" ? <DevicesTab /> : null}
          {activeTab === "hapus-akun" ? <AccountDeletionTab onLogout={handleLogout} navigate={navigate} /> : null}
        </div>
      </div>

      <PasswordModal
        open={showPasswordModal}
        userId={user.id}
        onClose={() => setShowPasswordModal(false)}
        onSuccess={refreshMe}
      />

              <EmailVerifyDialog
        open={avatarVerifyOpen}
        onClose={() => {
          setAvatarVerifyOpen(false);
          setPendingAvatarUrl("");
        }}
        title="Verifikasi perubahan foto"
        description="Foto profil baru sudah sampai di server. Verifikasi perubahan akan disimpan."
        onVerify={async (code) => {
          if (!pendingAvatarUrl) {
            throw new Error("Foto baru tidak ditemukan. Silakan unggah ulang.");
          }

          await apiClient.put(`/api/v1/identity/users/${user.id}`, {
            avatar: pendingAvatarUrl,
            verification_code: code,
          });
        }}
        sendCode={false}
        onVerified={async () => {
          setPendingAvatarUrl("");
          await refreshMe?.();
          queryClient.invalidateQueries({ queryKey: ["auth"] });
        }}
      />
    </section>
  );
}
