import { useEffect, useState } from "react";
import { CrudDialog, FormActionDock, FormEditorFooter, FormEditorLayout } from "@/shared/components/crud";
import { InlineActiveSwitch } from "@/shared/components/form/InlineActiveSwitch";
import { FormField, inputClassName } from "@/shared/components/form/FormField";
import { FormattedNumberInput } from "@/shared/components/form/FormattedNumberInput";
import { SearchableSelect } from "@/shared/components/form/SearchableSelect";
import { ImageFilePicker } from "@/shared/components/form/ImageFilePicker";
import { required, validateFields, validAppUrl } from "@/core/utils/formValidation";
import { getCategories } from "@/features/catalog/category/services/categoryService";
import { useQuery } from "@tanstack/react-query";
import { getSellerProducts } from "@/features/seller/product/services/sellerProductService";
import { getPublicCatalogProducts } from "@/features/catalog/product/services/productService";
import {
  getAdminPromotions,
  getPromotionError,
  getSellerPromotions,
  useCreateAdminPromotion,
  useCreateSellerPromotion,
  useUpdateAdminPromotion,
  useUpdateSellerPromotion,
} from "@/features/catalog/promotion/services/promotionManagementService";
import { useActiveVouchers } from "@/features/order/voucher/services/voucherService";
import { toTitleCase } from "@/shared/utils/textFormatter";
import { useNotificationCenter } from "@/shared/notifications/NotificationCenterContext";
import { getRelationQuickCreateError, useQuickCreateCategory } from "@/shared/services/relationQuickCreateService";
import { useRelationCreateTab } from "@/shared/hooks/useRelationCreateTab";
import { useFormDirty } from "@/shared/hooks/useFormDirty";
import { toastError } from "@/shared/utils/userFeedback";

const MARKETPLACE_PAGES = [
  { value: "/", label: "Beranda marketplace" },
  { value: "/search", label: "Pencarian produk" },
  { value: "/category", label: "Semua kategori" },
  { value: "/promotions", label: "Daftar promosi" },
  { value: "/promotions?tab=voucher", label: "Daftar voucher" },
  { value: "/toko-kami", label: "Tentang toko" },
  { value: "/cart", label: "Keranjang" },
  { value: "/cart?tab=order", label: "Riwayat pesanan" },
  { value: "/cart?tab=wishlist", label: "Wishlist" },
  { value: "/cart?tab=review", label: "Ulasan pembeli" },
  { value: "/profile", label: "Profil pembeli" },
  { value: "/profile/vouchers", label: "Voucher saya" },
  { value: "/profile/addresses", label: "Alamat pembeli" },
  { value: "/profile/notifications", label: "Notifikasi pembeli" },
  { value: "/profile/payments", label: "Pembayaran pembeli" },
  { value: "/profile/game", label: "Game Match" },
  { value: "/profile/help", label: "Pusat bantuan" },
  { value: "/chat", label: "Chat pembeli" },
  { value: "/chat/groups", label: "Grup chat" },
];

const ADMIN_PATH_PATTERN = /^\/(admin|seller)(\/|$)/i;

// Banner promosi tampil untuk pembeli, jadi arahkan ke halaman marketplace —
// bukan halaman admin/seller yang membutuhkan akses operator.
const validBuyerTarget = (label) => (value) => {
  const message = validAppUrl(label)(value);
  if (message) return message;
  const raw = String(value || "").trim();
  if (raw.startsWith("/") && ADMIN_PATH_PATTERN.test(raw)) {
    return `${label} harus halaman marketplace pembeli, bukan halaman admin/seller.`;
  }
  return "";
};

const ACTION_OPTIONS = [
  { value: "none", label: "Tanpa aksi" },
  { value: "product", label: "Buka produk" },
  { value: "category", label: "Buka kategori" },
  { value: "voucher", label: "Buka voucher" },
  { value: "promotion", label: "Buka promosi lain" },
  { value: "page", label: "Buka halaman marketplace" },
  { value: "url", label: "Buka URL" },
];

function flattenCategories(rows = [], depth = 0, result = []) {
  rows.forEach((row) => {
    result.push({ id: Number(row.id), name: `${"— ".repeat(depth)}${row.name}` });
    flattenCategories(row.children || [], depth + 1, result);
  });
  return result;
}

async function getTargetCategories() {
  const result = await getCategories();
  return flattenCategories(result.data || []);
}

async function getPublicProducts(query = "") {
  const result = await getPublicCatalogProducts({
    per_page: 50,
    ...(query.trim() ? { q: query.trim() } : {}),
  });
  return result.data.map((row) => ({ id: Number(row.id), name: row.name || `Produk ${row.id}` }));
}

function initialValues(entity) {
  return {
    name: entity?.name || "",
    imageUrl: entity?.imageUrl || "",
    clickAction: entity?.clickAction || "none",
    targetId: entity?.targetId || "",
    targetUrl: entity?.targetUrl || "",
    sortOrder: entity?.sortOrder || 0,
    isActive: entity?.isActive ?? true,
  };
}

export function PromotionFormDialog({ open, entity, portal, onClose, onSaved, onDelete }) {
  const [values, setValues] = useState(() => initialValues(entity));
  const [errors, setErrors] = useState({});
  const pristine = initialValues(entity);
  const dirty = useFormDirty(pristine, values);
  const isSeller = portal === "seller";
  const notifications = useNotificationCenter();
  const quickCreateCategoryMutation = useQuickCreateCategory();
  const openRelationCreateTab = useRelationCreateTab();
  const categoriesQuery = useQuery({ queryKey: ["promotion", "target-categories"], queryFn: getTargetCategories, enabled: open, staleTime: 5 * 60 * 1000 });
  const productsQuery = useQuery({
    queryKey: ["promotion", portal, "target-products"],
    queryFn: async () => {
      if (isSeller) {
        const result = await getSellerProducts({ per_page: 100, is_active: true, status: "published" });
        return result.rows.map((row) => ({ id: row.id, name: row.name }));
      }
      return getPublicProducts();
    },
    enabled: open && values.clickAction === "product",
    staleTime: 2 * 60 * 1000,
  });
  const vouchersQuery = useActiveVouchers({ enabled: open && values.clickAction === "voucher" });
  const targetPromotionsQuery = useQuery({
    queryKey: ["promotion", portal, "target-promotions"],
    queryFn: () => (isSeller ? getSellerPromotions() : getAdminPromotions()),
    enabled: open && values.clickAction === "promotion",
    staleTime: 2 * 60 * 1000,
  });
  const createSellerMutation = useCreateSellerPromotion();
  const createAdminMutation = useCreateAdminPromotion();
  const updateSellerMutation = useUpdateSellerPromotion();
  const updateAdminMutation = useUpdateAdminPromotion();
  const createMutation = isSeller ? createSellerMutation : createAdminMutation;
  const updateMutation = isSeller ? updateSellerMutation : updateAdminMutation;
  const mutation = entity ? updateMutation : createMutation;

  useEffect(() => {
    if (open) {
      setValues(initialValues(entity));
      setErrors({});
    }
  }, [entity, open]);

  const setField = (field, value) => {
    setValues((current) => ({
      ...current,
      [field]: value,
      ...(field === "clickAction" ? { targetId: "", targetUrl: "" } : {}),
    }));
    setErrors((current) => ({ ...current, [field]: "" }));
  };

  const quickCreateCategory = async (name) => {
    try {
      const created = await quickCreateCategoryMutation.mutateAsync({ name });
      notifications.push({ type: "success", title: "Category siap digunakan", message: `${created.name} berhasil dibuat dan langsung dipilih sebagai target.` });
      return { value: created.id, label: toTitleCase(created.name) };
    } catch (error) {
      notifications.push({ type: "error", title: "Category gagal dibuat", message: getRelationQuickCreateError(error) });
      throw error;
    }
  };

  const openProductCreate = async (name) => {
    const normalizedName = name.trim().toLowerCase();
    const candidates = isSeller
      ? (await getSellerProducts({ q: name, per_page: 50 })).rows
      : await getPublicProducts(name);
    const exact = candidates.find((product) => String(product.name || "").trim().toLowerCase() === normalizedName);

    if (exact) {
      notifications.push({ type: "info", title: "Product sudah tersedia", message: `${exact.name} ditemukan dari pencarian backend dan langsung dipilih.` });
      return { value: exact.id, label: toTitleCase(exact.name) };
    }

    return openRelationCreateTab({
      href: isSeller ? "/seller/products" : "/admin/products",
      relationLabel: "Product",
      searchName: name,
    });
  };

  const submit = async (event) => {
    event.preventDefault();
    const rules = {
      name: required("Nama promosi"),
      imageUrl: required("Gambar promosi"),
      targetUrl: ["url", "page"].includes(values.clickAction) ? [required("URL target"), validBuyerTarget("URL target")] : () => "",
      targetId: ["product", "category", "voucher", "promotion"].includes(values.clickAction) ? required("Target") : () => "",
    };
    const nextErrors = validateFields(values, rules);
    if (Object.keys(nextErrors).length) return setErrors(nextErrors);

    try {
      const saved = entity
        ? await updateMutation.mutateAsync({ id: entity.id, values })
        : await createMutation.mutateAsync(values);
      onSaved?.(saved);
            window.setTimeout(() => onClose?.(), 350);
    } catch (error) {
      toastError("Gagal menyimpan promosi", getPromotionError(error));
    }
  };

  return (
    <CrudDialog presentation="page" open={open} onClose={onClose} size="max-w-3xl">
      <form onSubmit={submit}>
        <FormEditorLayout
          actions={
            <FormActionDock tone={isSeller ? "emerald" : "teal"} save={{ icon: isSeller ? "save" : "save", label: isSeller ? "Simpan Promosi" : "Simpan Promosi" }} disabled={mutation.isPending || !dirty} onDelete={entity && onDelete ? () => onDelete(entity) : undefined} />
          }
        >
        <div className="space-y-4">
          <div className="rounded-2xl border border-dashed border-slate-200 bg-slate-50/70 p-3">
            <FormField label="Gambar promosi" error={errors.imageUrl} required hint="Satu gambar dipakai untuk desktop maupun mobile (rasio 4:1).">
              <ImageFilePicker value={values.imageUrl} onChange={(imageUrl) => setField("imageUrl", imageUrl)} scope="promotions" label="Pilih gambar promosi" aspectClassName="aspect-[4/1]" />
            </FormField>
          </div>

          <div className="grid gap-4 sm:grid-cols-2">
            <FormField label="Nama promosi" error={errors.name} required>
              <input value={values.name} onChange={(event) => setField("name", event.target.value)} className={inputClassName} />
            </FormField>
            <FormField label="Urutan" hint="Angka kecil tampil lebih dulu.">
              <FormattedNumberInput min="0" value={values.sortOrder} onChange={(value) => setField("sortOrder", value)} className={inputClassName} />
            </FormField>
          </div>

          <div className="grid gap-4 sm:grid-cols-2">
            <FormField label="Aksi ketika diklik" hint="Tentukan ke mana pembeli diarahkan saat banner promosi diklik.">
              <SearchableSelect value={values.clickAction} onChange={(nextValue) => setField("clickAction", nextValue)} options={ACTION_OPTIONS} clearable={false} />
            </FormField>
            {values.clickAction === "product" ? <FormField label="Produk target" error={errors.targetId} required hint="URL produk dibuat otomatis oleh sistem dari produk yang dipilih."><SearchableSelect value={values.targetId} onChange={(nextValue) => setField("targetId", nextValue)} options={(productsQuery.data || []).map((product) => ({ value: product.id, label: product.name }))} placeholder="Pilih produk" searchPlaceholder="Cari produk" onCreate={openProductCreate} createLabel={(name) => `Data tidak ditemukan, buka Data Baru Product untuk “${name}”`} /></FormField> : null}
            {values.clickAction === "category" ? <FormField label="Kategori target" error={errors.targetId} required hint="URL kategori dibuat otomatis oleh sistem dari kategori yang dipilih."><SearchableSelect value={values.targetId} onChange={(nextValue) => setField("targetId", nextValue)} options={(categoriesQuery.data || []).map((category) => ({ value: category.id, label: toTitleCase(category.name) }))} placeholder="Pilih kategori" searchPlaceholder="Cari kategori" onCreate={quickCreateCategory} creating={quickCreateCategoryMutation.isPending} createLabel={(name) => `Data tidak ditemukan, tambahkan “${name}” sebagai Category baru`} /></FormField> : null}
            {values.clickAction === "voucher" ? <FormField label="Voucher target" error={errors.targetId} required hint="Pembeli diarahkan ke halaman daftar voucher marketplace."><SearchableSelect value={values.targetId} onChange={(nextValue) => setField("targetId", nextValue)} options={(vouchersQuery.data || []).map((voucher) => ({ value: voucher.id, label: `${voucher.name || voucher.code} (${voucher.code})` }))} placeholder={vouchersQuery.isLoading ? "Memuat voucher..." : "Pilih voucher"} searchPlaceholder="Cari voucher" clearable={false} /></FormField> : null}
            {values.clickAction === "promotion" ? <FormField label="Promosi target" error={errors.targetId} required hint="Pembeli diarahkan ke halaman promosi. Pastikan promosi target sedang aktif."><SearchableSelect value={values.targetId} onChange={(nextValue) => setField("targetId", nextValue)} options={(targetPromotionsQuery.data || []).filter((promotion) => promotion.id !== entity?.id).map((promotion) => ({ value: promotion.id, label: toTitleCase(promotion.name) }))} placeholder={targetPromotionsQuery.isLoading ? "Memuat promosi..." : "Pilih promosi"} searchPlaceholder="Cari promosi" clearable={false} /></FormField> : null}
            {values.clickAction === "page" ? <FormField label="Halaman marketplace" error={errors.targetUrl} required hint="Pilih halaman marketplace. URL terisi otomatis dan boleh ditambah query, mis. /search?q=diskon."><SearchableSelect value={values.targetUrl} onChange={(nextValue) => setField("targetUrl", nextValue)} options={MARKETPLACE_PAGES} placeholder="Pilih halaman" searchPlaceholder="Cari halaman" clearable={false} /></FormField> : null}
          </div>

          {values.clickAction === "url" ? (
            <FormField label="URL target" error={errors.targetUrl} required hint="Buka halaman tujuan di browser, lalu salin alamat lengkap dari address bar.">
              <input value={values.targetUrl} onChange={(event) => setField("targetUrl", event.target.value)} className={inputClassName} placeholder="https://contoh.com/promo atau /search?q=promo" />
              <p className="mt-1 text-[11px] leading-relaxed text-slate-500">
                Gunakan URL lengkap <span className="font-semibold">https://...</span> untuk halaman luar, atau path internal yang diawali <span className="font-semibold">/</span> (contoh: <span className="font-semibold">/search?q=diskon</span>, <span className="font-semibold">/category/pria</span>, <span className="font-semibold">/promotions?tab=voucher</span>).
              </p>
            </FormField>
          ) : null}

          {values.clickAction !== "none" && values.clickAction !== "url" ? (
            <div className="rounded-xl border border-emerald-100 bg-emerald-50/60 px-3 py-2 text-[11px] leading-relaxed text-emerald-800">
              URL tujuan: <span className="font-bold">{values.clickAction === "page" ? values.targetUrl || "-" : "dibuat otomatis oleh sistem"}</span>
            </div>
          ) : null}

          <div className="rounded-xl border border-slate-200 bg-slate-50/70 px-3 py-2.5 text-[11px] leading-relaxed text-slate-600">
            <p className="font-bold text-slate-700">Panduan URL target</p>
            <ul className="mt-1 list-disc space-y-0.5 pl-4">
              <li>Produk, kategori, voucher, dan promosi lain: URL dibuat otomatis dari data yang dipilih, tidak perlu diketik.</li>
              <li>Halaman marketplace: pilih dari daftar, lalu URL boleh disesuaikan dengan query, mis. <span className="font-semibold">/search?q=diskon</span> atau <span className="font-semibold">/category/pria</span>.</li>
              <li>URL bebas: buka halaman tujuan di browser, salin alamat lengkap dari address bar. Halaman luar memakai <span className="font-semibold">https://...</span>, halaman aplikasi diawali <span className="font-semibold">/</span>.</li>
              <li>Banner tampil untuk pembeli, jadi halaman admin/seller tidak bisa dipakai sebagai target.</li>
            </ul>
          </div>

          <div className="flex h-11 items-center justify-between rounded-xl border border-slate-200 bg-white px-3">
            <div>
              <span className="block text-sm font-bold text-slate-700">Status aktif</span>
              <span className="block text-[11px] text-slate-400">Promosi tampil ke buyer sesuai status aktif.</span>
            </div>
            <InlineActiveSwitch checked={values.isActive} onChange={(isActive) => setField("isActive", isActive)} showLabel={false} />
          </div>
        </div>
        </FormEditorLayout>
        <FormEditorFooter onCancel={onClose} submitLabel={isSeller ? "Simpan Promosi" : "Simpan Promosi"} submitIcon={isSeller ? "send" : "save"} disabled={mutation.isPending || !dirty} tone={isSeller ? "emerald" : "teal"} onDelete={entity && onDelete ? () => onDelete(entity) : undefined} />
      </form>
    </CrudDialog>
  );
}
