import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { useNavigate } from "react-router-dom";
import { FormPageLayout } from "@/shared/components/crud/FormPageLayout";
import { FormActionDock, FormEditorFooter, FormEditorLayout } from "@/shared/components/crud";
import { InlineActiveSwitch } from "@/shared/components/form/InlineActiveSwitch";
import { FormField, inputClassName, textAreaClassName } from "@/shared/components/form/FormField";
import { FormattedNumberInput } from "@/shared/components/form/FormattedNumberInput";
import { SearchableSelect } from "@/shared/components/form/SearchableSelect";
import { validateFields, minimumNumber, required } from "@/core/utils/formValidation";
import { ProductEditorTabs } from "@/features/seller/product/components/ProductEditorTabs";
import { ProductImageFields } from "@/features/seller/product/components/ProductImageFields";
import { ProductStockFields } from "@/features/seller/product/components/ProductStockFields";
import { ProductCostingFields } from "@/features/seller/product/components/ProductCostingFields";
import { ProductVariantFields } from "@/features/seller/product/components/ProductVariantFields";
import { ProductReviewTab } from "@/features/seller/product/components/ProductReviewTab";
import { createClientId } from "@/core/utils/clientId";
import { toTitleCase } from "@/shared/utils/textFormatter";
import { useNotificationCenter } from "@/shared/notifications/NotificationCenterContext";
import { useTabDirtyGuard } from "@/shared/hooks/useTabDirtyGuard";
import { usePanelTabs } from "@/shared/layout/tabs/PanelTabsContext";
import { getRelationQuickCreateError, useQuickCreateProductAttribute } from "@/shared/services/relationQuickCreateService";
import {
  getSellerProductError,
  useCreateSellerProduct,
  useSellerProductAttributes,
  useSellerProductCategories,
  useSellerProductStockMovements,
  useSellerProductUnits,
  useUpdateSellerProduct,
} from "@/features/seller/product/services/sellerProductService";
import { advancedError, useSaveProductCosting } from "@/features/advanced/services/advancedMarketplaceService";
import { useFormDirty } from "@/shared/hooks/useFormDirty";
import { toastError } from "@/shared/utils/userFeedback";

function createInitialValues(product) {
  if (!product) {
    return {
      name: "",
      brand: "",
      unit: "",
      description: "",
      categoryId: "",
      isActive: true,
      mode: "simple",
      sku: "",
      price: "",
      stock: 0,
      poStock: 0,
      preorderLimit: 0,
      maxOrderQty: 999999,
      minStock: 0,
      thumbnail: "",
      images: [],
      variants: [{ clientId: createClientId("variant"), id: null, name: "", sku: "", price: "", stock: 0, poStock: 0, preorderLimit: 0, maxOrderQty: 999999, minStock: 0, values: [] }],
      costing: { materials: [], labor_cost: 0, overhead_cost: 0, other_cost: 0, margin_percent: 30, apply_to_variants: false },
    };
  }

  return {
    name: product.name,
    brand: product.brand,
    unit: product.unit || "",
    description: product.description,
    categoryId: product.categoryId || "",
    isActive: product.isActive,
    mode: product.mode,
    sku: product.sku,
    price: product.price,
    stock: product.stock,
    poStock: product.poStock ?? 0,
    preorderLimit: product.preorderLimit ?? 0,
    maxOrderQty: product.maxOrderQty ?? 999999,
    minStock: product.minStock ?? 0,
    thumbnail: product.thumbnail,
    images: product.images.length
      ? product.images.map((image) => ({ ...image, clientId: image.clientId || createClientId("image") }))
      : product.thumbnail ? [{ clientId: createClientId("image"), url: product.thumbnail, altText: "" }] : [],
    variants: product.variants.length
      ? product.variants.map((variant) => ({
          ...variant,
          clientId: variant.clientId || createClientId("variant"),
          values: (variant.values || []).map((value) => ({
            ...value,
            clientId: value.clientId || createClientId("attribute-value"),
          })),
        }))
      : [{ clientId: createClientId("variant"), id: null, name: product.name, sku: product.sku, price: product.price, stock: product.stock, poStock: product.poStock ?? 0, preorderLimit: product.preorderLimit ?? 0, maxOrderQty: product.maxOrderQty ?? 999999, minStock: product.minStock ?? 0, values: [] }],
  };
}

// Satuan yang umum dipakai; admin tetap bisa mengetik satuan lain dan satuan
// itu ikut tersimpan sebagai saran untuk produk berikutnya.
const DEFAULT_PRODUCT_UNITS = ["pcs", "unit", "buah", "set", "lusin", "pack", "box", "dus", "kg", "gram", "liter", "ml", "meter", "cm"];

const NUMERIC_FIELD_KEYS = ["price", "stock", "poStock", "preorderLimit", "maxOrderQty", "minStock", "quantity", "labor_cost", "overhead_cost", "other_cost", "margin_percent"];

function getCategoryDepth(category) {
  if (Number.isFinite(Number(category?.depth))) return Number(category.depth);
  if (Number.isFinite(Number(category?.level))) return Math.max(0, Number(category.level) - 1);
  const prefix = String(category?.name || "").match(/^(?:—\s*)+/)?.[0] || "";
  return (prefix.match(/—/g) || []).length;
}

function getCategoryName(category) {
  return category?.rawName || String(category?.name || "").replace(/^(?:—\s*)+/, "") || "Kategori";
}

function getCategoryPath(category) {
  if (Array.isArray(category?.pathNames) && category.pathNames.length) {
    return category.pathNames.map(toTitleCase).join(" / ");
  }
  if (category?.path) {
    return String(category.path).split("/").map((item) => toTitleCase(item)).join(" / ");
  }
  return toTitleCase(getCategoryName(category));
}

// Produk hanya boleh memakai kategori level 3 (level terdalam).
const PRODUCT_CATEGORY_LEVEL = 3;

function isProductCategoryLevel(category) {
  return getCategoryDepth(category) + 1 === PRODUCT_CATEGORY_LEVEL;
}

function getErrorTabs(errors) {
  const tabs = [];
  if (errors.name || errors.categoryId || errors.price) tabs.push("general");
  if (errors.variants) tabs.push("variant");
  if (errors.images || errors.thumbnail) tabs.push("images");
  if (errors.stock || errors.poStock || errors.preorderLimit || errors.maxOrderQty || errors.minStock || errors.variantStock) tabs.push("stock");
  return tabs;
}

export function SellerProductEditor({
  open,
  product,
  portal = "seller",
  categories = null,
  attributes = null,
  useCreateMutation = useCreateSellerProduct,
  useUpdateMutation = useUpdateSellerProduct,
  getError = getSellerProductError,
  initialSection = "general",
  onClose,
  onSaved,
  onDelete,
  suppressEscape = false,
}) {
  const [values, setValues] = useState(() => createInitialValues(product));
  const [errors, setErrors] = useState({});
  const [pristine, setPristine] = useState(() => createInitialValues(product));
  const [costingDirty, setCostingDirty] = useState(false);
  const [extraUnits, setExtraUnits] = useState([]);
  const dirty = useFormDirty(pristine, values, { volatileKeys: ["clientId"], numericKeys: NUMERIC_FIELD_KEYS });
  const formDirty = dirty || costingDirty;
  useTabDirtyGuard(formDirty);
  const panelTabs = usePanelTabs();
  const activeTabId = panelTabs?.activeTab?.id || "";
  const activeTabDraft = panelTabs?.activeTab?.draft || null;
  const setTabDraft = panelTabs?.setTabDraft;
  const sessionRef = useRef("");
  const wasOpenRef = useRef(false);
  const savedRef = useRef(false);
  const leaveStateRef = useRef({ dirty: false, values: null, section: "general", costing: null });
  const costingStateRef = useRef(null);
  const [activeSection, setActiveSection] = useState("general");
  leaveStateRef.current = { dirty: formDirty, values, section: activeSection, costing: costingStateRef.current };
  const notifications = useNotificationCenter();
  const quickCreateAttributeMutation = useQuickCreateProductAttribute();
  const categoriesQuery = useSellerProductCategories({ enabled: categories === null });
  const attributesQuery = useSellerProductAttributes({ enabled: attributes === null });
  const unitsQuery = useSellerProductUnits();
  const stockMovementsQuery = useSellerProductStockMovements(product?.id, { enabled: Boolean(open && product?.id) });
  const categoryOptions = categories || categoriesQuery.data || [];
  const attributeOptions = attributes || attributesQuery.data || [];
  const createMutation = useCreateMutation();
  const updateMutation = useUpdateMutation();
  const saveProductCosting = useSaveProductCosting();
  const costingRef = useRef(null);
  const navigate = useNavigate();
  const isAdmin = portal === "admin";
  const initialSectionRef = useRef(initialSection);
  initialSectionRef.current = initialSection;

  // "Bahan Baru" membuka halaman form bahan baku yang sebenarnya (bukan form
  // mini di dalam resep), sekaligus memindahkan tab panel ke halaman itu.
  const openRawMaterials = () => {
    const href = isAdmin ? "/admin/bahan-baku" : "/seller/stock";
    const item = panelTabs?.items?.find((entry) => entry.href === href);

    if (item && panelTabs?.openParent) panelTabs.openParent(item);

    navigate(`${href}${isAdmin ? "?new=1" : "?new=material"}`);
  };

  // Dipakai tab HPP: begitu harga saran dicentang untuk diterapkan, harga di
  // tab Umum (tanpa variant) atau harga setiap variant ikut diperbarui supaya
  // kedua tab selalu sinkron.
  const applyCostingPrice = useCallback((price) => {
    const nextPrice = Math.max(0, Number(price || 0));

    setValues((current) => (current.mode === "variant"
      ? {
          ...current,
          variants: (current.variants || []).map((variant) => ({ ...variant, price: nextPrice })),
        }
      : { ...current, price: nextPrice }));
  }, []);

  const openStock = (row) => {
    const href = isAdmin ? "/admin/stock" : "/seller/stock";
    const needle = row?.sku || row?.name || "";
    navigate(href + (needle ? `?q=${encodeURIComponent(needle)}` : ""));
  };

  useEffect(() => {
    if (!open || suppressEscape) return undefined;
    const handler = (event) => {
      if (event.key === "Escape") onClose?.();
    };
    window.addEventListener("keydown", handler);
    return () => window.removeEventListener("keydown", handler);
  }, [onClose, open, suppressEscape]);

  useEffect(() => {
    if (!open) {
      wasOpenRef.current = false;
      return;
    }

    const sessionKey = activeTabId || `local-${product?.id ?? "new"}`;
    const isNewSession = !wasOpenRef.current || sessionRef.current !== sessionKey;
    wasOpenRef.current = true;

    if (!isNewSession) return;

    sessionRef.current = sessionKey;
    savedRef.current = false;
    const initial = createInitialValues(product);
    // Draft tab (kalau ada) dipulihkan supaya pekerjaan tidak hilang saat
    // pengguna pindah tab lalu kembali.
    const restored = activeTabDraft?.values ? { ...initial, ...activeTabDraft.values } : initial;
    setPristine(initial);
    setValues(restored);
    setErrors({});
    setCostingDirty(false);
    setActiveSection(activeTabDraft?.section || initialSectionRef.current);
    costingStateRef.current = activeTabDraft?.costing || null;
  }, [activeTabDraft, activeTabId, open, product]);

  // Pindah tab / halaman tidak menutup form: isi terbaru disimpan sebagai draft
  // milik tab agar bisa dilanjutkan tanpa dialog konfirmasi. Draft hanya hilang
  // saat produk disimpan atau tab ditutup dengan sengaja.
  useEffect(() => {
    if (!open) return undefined;

    return () => {
      if (!setTabDraft || !activeTabId) return;
      if (savedRef.current) return;

      const snapshot = leaveStateRef.current;

      if (!snapshot.dirty) {
        setTabDraft(activeTabId, null);
        return;
      }

      setTabDraft(activeTabId, { values: snapshot.values, section: snapshot.section, costing: snapshot.costing, savedAt: Date.now() });
    };
  }, [activeTabId, open, setTabDraft]);

  const selectedCategory = useMemo(
    () => categoryOptions.find((category) => category.id === Number(values.categoryId)) || null,
    [categoryOptions, values.categoryId],
  );

  const unitOptions = useMemo(() => {
    const seen = new Set();
    const options = [];
    const feed = (value) => {
      const unit = String(value || "").trim();
      const key = unit.toLowerCase();
      if (unit && !seen.has(key)) {
        seen.add(key);
        options.push({ value: unit, label: unit });
      }
    };

    DEFAULT_PRODUCT_UNITS.forEach(feed);
    (unitsQuery.data || []).forEach(feed);
    extraUnits.forEach(feed);
    feed(values.unit);

    return options;
  }, [extraUnits, unitsQuery.data, values.unit]);

  const createUnit = (name) => {
    const unit = String(name || "").trim();
    if (!unit) return null;

    setExtraUnits((current) => (current.some((item) => item.toLowerCase() === unit.toLowerCase()) ? current : [...current, unit]));
    setField("unit", unit);

    return { value: unit, label: unit };
  };

  const quickCreateAttribute = async (name) => {
    try {
      const created = await quickCreateAttributeMutation.mutateAsync({ name, type: "text" });
      notifications.push({ type: "success", title: "Atribut siap digunakan", message: `${created.name} berhasil dibuat dan langsung dipilih.` });
      return { value: created.id, label: toTitleCase(created.name) };
    } catch (error) {
      notifications.push({ type: "error", title: "Atribut gagal dibuat", message: getRelationQuickCreateError(error) });
      throw error;
    }
  };

  // Dropdown hanya berisi kategori level 3; kategori produk lama (level 1/2) tetap
  // disertakan agar nilai kategori yang sudah tersimpan tidak hilang saat edit.
  const sortedCategoryOptions = useMemo(() => {
    const levelThreeOptions = categoryOptions.filter(isProductCategoryLevel);
    const currentOption = categoryOptions.find((category) => category.id === Number(values.categoryId || 0));

    if (currentOption && !isProductCategoryLevel(currentOption)) {
      return [currentOption, ...levelThreeOptions];
    }

    return levelThreeOptions;
  }, [categoryOptions, values.categoryId]);

  const rules = useMemo(() => ({
    name: required("Nama produk"),
    categoryId: required("Kategori"),
    price: values.mode === "simple" ? [required("Harga"), minimumNumber("Harga", 1)] : () => "",
    stock: values.mode === "simple" ? [required("Stok"), minimumNumber("Stok", 0)] : () => "",
    poStock: values.mode === "simple" ? minimumNumber("Stok PO", 0) : () => "",
    preorderLimit: values.mode === "simple" ? minimumNumber("Batas preorder", 0) : () => "",
    maxOrderQty: values.mode === "simple" ? minimumNumber("Batas item per pesanan", 1) : () => "",
    minStock: values.mode === "simple" ? minimumNumber("Minimal stok", 0) : () => "",
  }), [isAdmin, values.mode]);

  const setField = (field, value) => {
    setValues((current) => ({ ...current, [field]: value }));
    setErrors((current) => ({ ...current, [field]: "" }));
  };

  const changeMode = (mode) => {
    setValues((current) => {
      const firstVariant = current.variants[0];

      if (mode === "simple" && firstVariant) {
        return {
          ...current,
          mode,
          sku: firstVariant.sku || current.sku,
          price: firstVariant.price ?? current.price,
          stock: firstVariant.stock ?? current.stock,
          poStock: firstVariant.poStock ?? current.poStock,
          preorderLimit: firstVariant.preorderLimit ?? current.preorderLimit ?? 0,
          maxOrderQty: firstVariant.maxOrderQty ?? current.maxOrderQty ?? 999999,
          minStock: firstVariant.minStock ?? current.minStock ?? 0,
        };
      }

      if (mode === "variant") {
        const variants = current.variants.length
          ? current.variants.map((variant, index) => index === 0 && !variant.name
            ? {
                ...variant,
                name: current.name,
                sku: variant.sku || current.sku,
                price: variant.price || current.price,
                stock: variant.stock || current.stock,
                poStock: variant.poStock ?? current.poStock,
                preorderLimit: variant.preorderLimit ?? current.preorderLimit ?? 0,
                maxOrderQty: variant.maxOrderQty ?? current.maxOrderQty ?? 999999,
                minStock: variant.minStock ?? current.minStock ?? 0,
              }
            : variant)
          : [{
              clientId: createClientId("variant"),
              id: null,
              name: current.name,
              sku: current.sku,
              price: current.price,
              stock: current.stock,
              poStock: current.poStock,
              preorderLimit: current.preorderLimit ?? 0,
              maxOrderQty: current.maxOrderQty ?? 999999,
              minStock: current.minStock ?? 0,
              values: [],
            }];

        return { ...current, mode, variants };
      }

      return { ...current, mode };
    });
    setErrors((current) => ({ ...current, variants: "", variantStock: "" }));
  };

  const submit = async (event) => {
    event.preventDefault();
    const nextErrors = validateFields(values, rules);

    if (values.mode === "variant") {
      if (!values.variants.length) nextErrors.variants = "Minimal satu variant wajib dibuat.";

      if (values.variants.some((variant) => !variant.name.trim())) {
        nextErrors.variants = "Nama setiap variant wajib diisi.";
      }

      const normalizedSkus = values.variants.map((variant) => variant.sku.trim().toLowerCase()).filter(Boolean);
      if (new Set(normalizedSkus).size !== normalizedSkus.length) {
        nextErrors.variants = "SKU variant tidak boleh duplikat.";
      }

      const hasDuplicateAttribute = values.variants.some((variant) => {
        const attributeIds = variant.values.map((item) => Number(item.attributeId)).filter(Boolean);
        return new Set(attributeIds).size !== attributeIds.length;
      });

      if (hasDuplicateAttribute) {
        nextErrors.variants = "Satu atribut hanya boleh dipakai sekali pada setiap variant.";
      }

      if (!nextErrors.variants && values.variants.some((variant) => String(variant.price ?? "").trim() === "")) {
        nextErrors.variants = "Harga setiap variant wajib diisi.";
      }

      if (values.variants.some((variant) => String(variant.price ?? "").trim() !== "" && Number(variant.price) <= 0) && !nextErrors.variants) {
        nextErrors.variants = "Harga setiap variant harus lebih dari 0.";
      }

      if (values.variants.some((variant) => String(variant.stock ?? "").trim() === "")) {
        nextErrors.variantStock = "Stok awal setiap variant wajib diisi.";
      } else if (values.variants.some((variant) => Number(variant.stock) < 0 || Number(variant.poStock) < 0 || Number(variant.preorderLimit || 0) < 0 || Number(variant.maxOrderQty ? variant.maxOrderQty : 999999) < 1 || Number(variant.minStock || 0) < 0)) {
        nextErrors.variantStock = "Stok dan batas preorder tidak boleh negatif; batas item per pesanan minimal 1.";
      }
    }

    if (Object.keys(nextErrors).length) {
      setErrors(nextErrors);
      const [firstTab] = getErrorTabs(nextErrors);
      if (firstTab) setActiveSection(firstTab);
      return;
    }

    try {
      const saved = product
        ? await updateMutation.mutateAsync({ id: product.id, values, options: { includeAdminFields: isAdmin } })
        : await createMutation.mutateAsync({ values, options: { includeAdminFields: isAdmin } });

      if (!product && hasCosting(values.costing)) {
        try {
          const costingRows = values.costing.materials.filter((row) => String(row.raw_material_id || "").trim() !== "");
          await saveProductCosting.mutateAsync({
            productId: saved.id,
            values: {
              materials: costingRows.map((row) => ({ raw_material_id: Number(row.raw_material_id), quantity: Number(row.quantity || 0) })),
              labor_cost: Number(values.costing.labor_cost || 0),
              overhead_cost: Number(values.costing.overhead_cost || 0),
              other_cost: Number(values.costing.other_cost || 0),
              yield_quantity: Number(values.costing.yield_quantity || 1),
              margin_percent: Number(values.costing.margin_percent || 0),
              // Harga jual saran tidak dikirim: server selalu menghitung
              // HPP x (1 + margin) agar tidak ada harga basi yang tersimpan.
              selling_price: null,
              apply_to_variants: Boolean(values.costing.apply_to_variants),
            },
          });
          notifications.push({ type: "success", title: "HPP tersimpan", message: "Resep, HPP, dan harga jual produk berhasil disimpan." });
        } catch (costingError) {
          toastError("HPP gagal disimpan", advancedError(costingError, "Produk berhasil dibuat, tetapi HPP gagal disimpan."));
          return;
        }
      }

      if (product && costingRef.current) {
        const costingSaved = await costingRef.current.save();
        if (costingSaved === false) return;
      }

      // Simpan berhasil: draft tab dibuang karena data sudah masuk database.
      savedRef.current = true;
      setTabDraft?.(activeTabId, null);
      onSaved?.(saved);
      window.setTimeout(() => onClose?.(), 350);
    } catch (error) {
      toastError("Gagal menyimpan produk", getError(error));
    }
  };

  function hasCosting(costing) {
    const hasMaterials = (costing.materials || []).some((row) => String(row.raw_material_id || "").trim() !== "");
    const hasVariableCost = [costing.labor_cost, costing.overhead_cost, costing.other_cost].some((value) => Number(value || 0) > 0);
    return hasMaterials || hasVariableCost || Boolean(costing.apply_to_variants);
  }

  if (!open) return null;

  return (
    <>
      <form onSubmit={submit}>
        <FormEditorLayout
          actions={
            <FormActionDock
              tone={isAdmin ? "teal" : "emerald"}
              save={{ icon: product ? "save" : "add", label: product ? "Simpan" : "Tambah" }}
              disabled={createMutation.isPending || updateMutation.isPending || saveProductCosting.isPending || !formDirty}
              onDelete={product && onDelete ? () => onDelete(product) : undefined}
            />
          }
        >
          <FormPageLayout
            header={
              <div className="sticky top-0 z-30 -mx-3 -mt-px bg-slate-50 sm:-mx-4">
                <div className="px-3 pt-2 sm:px-4">
                  <ProductEditorTabs activeTab={activeSection} onChange={setActiveSection} errorTabs={getErrorTabs(errors)} />
                </div>
              </div>
            }
          >
            <div className="space-y-6">
              {activeSection === "general" ? (
                <div className="space-y-5">
                  <section className="rounded-[10px] bg-white p-5 ring-1 ring-slate-200">
                    <div className="flex items-center gap-[5px]">
                      <span className="material-symbols-outlined text-slate-400">description</span>
                      <h2 className="text-sm font-extrabold uppercase tracking-wide text-slate-500">Informasi Umum</h2>
                    </div>
                    <p className="mt-0.5 text-xs text-slate-500">Data utama yang digunakan pada katalog dan halaman toko.</p>

                    <div className="mt-3 grid gap-4 md:grid-cols-2">
                  <FormField label="Nama produk" error={errors.name} required>
                    <input value={values.name} onChange={(event) => setField("name", event.target.value)} className={inputClassName} />
                  </FormField>

                  <FormField label="Brand">
                    <input value={values.brand} onChange={(event) => setField("brand", event.target.value)} className={inputClassName} />
                  </FormField>

                  <FormField label="Satuan" hint="Pilih satuan yang sudah ada, atau ketik satuan baru untuk menambah langsung ke daftar.">
                    <SearchableSelect
                      value={values.unit}
                      onChange={(nextValue) => setField("unit", nextValue)}
                      options={unitOptions}
                      clearable
                      onCreate={createUnit}
                      createLabel={(name) => `Satuan “${name}” belum ada, tambahkan sekarang`}
                      placeholder="Pilih / ketik satuan"
                      searchPlaceholder="Cari atau ketik satuan baru"
                      emptyText="Satuan belum ada, ketik untuk menambah"
                    />
                  </FormField>

                  <FormField label="Kategori" error={errors.categoryId} hint="Hanya kategori level 3 yang bisa dipilih untuk produk." required>
                    <SearchableSelect
                      value={values.categoryId}
                      onChange={(nextValue) => setField("categoryId", nextValue)}
                      options={sortedCategoryOptions.map((category) => {
                        const depth = getCategoryDepth(category);
                        const isLevelThree = depth + 1 === PRODUCT_CATEGORY_LEVEL;
                        return {
                          value: category.id,
                          label: isLevelThree
                            ? toTitleCase(getCategoryName(category))
                            : `L${depth + 1} · ${toTitleCase(getCategoryName(category))}`,
                          keywords: getCategoryPath(category),
                        };
                      })}
                      placeholder="Pilih kategori level 3"
                      searchPlaceholder="Cari kategori level 3"
                      emptyText="Kategori level 3 tidak ditemukan"
                    />
                  </FormField>

                  <FormField label="Status Aktif" hint="Produk aktif langsung tayang di marketplace; nonaktif disembunyikan dari pembeli.">
                    <InlineActiveSwitch checked={values.isActive} onChange={(checked) => setField("isActive", checked)} />
                  </FormField>

                  {selectedCategory ? (
                    <div className="md:col-span-2 rounded-lg bg-slate-50 px-3 py-2.5">
                      <div className="flex flex-wrap items-center gap-[5px]">
                        <span className="rounded-md bg-white px-2 py-1 text-[11px] font-extrabold text-teal-700 ring-1 ring-inset ring-slate-200">Level {getCategoryDepth(selectedCategory) + 1}</span>
                        <p className="text-xs font-bold text-slate-600">{getCategoryPath(selectedCategory)}</p>
                      </div>
                    </div>
                  ) : null}

                  <FormField label="Deskripsi" className="md:col-span-2">
                    <textarea value={values.description} onChange={(event) => setField("description", event.target.value)} className={textAreaClassName} />
                  </FormField>

                  {values.mode === "simple" ? (
                    <div className="md:col-span-2 grid gap-4 bg-slate-50 p-4 sm:grid-cols-2 lg:grid-cols-4">
                      <FormField label="SKU" hint="Kosongkan untuk otomatis.">
                        <input value={values.sku} onChange={(event) => setField("sku", event.target.value)} className={inputClassName} placeholder="Kosongkan untuk otomatis" />
                      </FormField>
                      <FormField label="Harga" error={errors.price} required>
                        <FormattedNumberInput min="0" value={values.price} onChange={(value) => setField("price", value)} className={inputClassName} placeholder="0" />
                      </FormField>
                      <FormField label="Stok Saat Ini" hint="Kelola stok di menu Stok (Persediaan).">
                        <FormattedNumberInput min="0" value={values.stock} disabled className="cursor-not-allowed bg-slate-100 text-slate-500" placeholder="0" />
                      </FormField>
                      <FormField label="Stok Minimum" error={errors.minStock} hint="Pengingat restock.">
                        <FormattedNumberInput min="0" value={values.minStock} onChange={(value) => setField("minStock", value)} className={inputClassName} placeholder="0" />
                      </FormField>
                    </div>
                  ) : (
                    <div className="md:col-span-2 bg-slate-50 px-4 py-3 text-xs font-semibold text-slate-600">
                      Harga variant diatur pada tab Variant. Saldo stok hanya dapat dilihat dan dikelola melalui menu Stok (Persediaan).
                    </div>
                  )}
                </div>
              </section>
            </div>
          ) : null}

          {activeSection === "variant" ? (
            <div className="space-y-3">
              <section className="rounded-[10px] bg-white p-4 ring-1 ring-slate-200">
                <div className="flex flex-wrap items-center gap-x-3 gap-y-2">
                  <div className="flex items-center gap-[5px]">
                    <span className="material-symbols-outlined text-slate-400">tune</span>
                    <h2 className="text-sm font-extrabold uppercase tracking-wide text-slate-500">Mode Produk</h2>
                  </div>

                  <div className="flex rounded-[10px] border border-slate-200 p-0.5">
                    {[
                      ["simple", "Tanpa Variant"],
                      ["variant", "Dengan Variant"],
                    ].map(([mode, label]) => (
                      <label
                        key={mode}
                        className={`cursor-pointer rounded-[8px] px-3 py-1.5 text-xs font-extrabold transition-colors ${values.mode === mode ? "bg-emerald-600 text-white" : "text-slate-600 hover:bg-slate-100"}`}
                      >
                        <input type="radio" className="sr-only" name="product-mode" checked={values.mode === mode} onChange={() => changeMode(mode)} />
                        {label}
                      </label>
                    ))}
                  </div>

                  <p className="text-xs text-slate-500">
                    {values.mode === "simple" ? "Satu SKU dengan satu harga dan stok." : "Mendukung ukuran, warna, SKU, dan harga berbeda per variant."}
                  </p>
                </div>
              </section>

              {values.mode === "variant" ? (
                <div>
                  <ProductVariantFields variants={values.variants} attributes={attributeOptions} onChange={(variants) => setField("variants", variants)} onCreateAttribute={quickCreateAttribute} creatingAttribute={quickCreateAttributeMutation.isPending} />
                  {errors.variants ? <p className="mt-2 rounded-lg bg-red-50 px-3 py-2 text-xs font-semibold text-red-600">{errors.variants}</p> : null}
                </div>
              ) : (
                <div className="flex min-h-24 items-center justify-center rounded-[10px] border border-dashed border-slate-200 bg-slate-50 px-6 py-5 text-center">
                  <div>
                    <span className="material-symbols-outlined text-2xl text-slate-400">inventory_2</span>
                    <p className="mt-1 text-sm font-extrabold text-slate-700">Produk tanpa variant</p>
                    <p className="mt-0.5 text-xs text-slate-500">SKU, harga, dan attribute diisi pada tab Umum. Batas stok diisi pada tab Stok; saldo stok dikelola melalui menu Persediaan.</p>
                  </div>
                </div>
              )}
            </div>
          ) : null}

          {activeSection === "images" ? (
            <div className="space-y-5">
              <ProductImageFields
                images={values.images}
                error={errors.images}
                onChange={(images) => {
                  setValues((current) => ({
                    ...current,
                    images,
                    thumbnail: images[0]?.url || "",
                  }));
                  setErrors((current) => ({ ...current, images: "", thumbnail: "" }));
                }}
              />
            </div>
          ) : null}

          {activeSection === "stock" ? (
            <ProductStockFields
              mode={values.mode}
              stock={values.stock}
              minStock={values.minStock}
              preorderLimit={values.preorderLimit}
              maxOrderQty={values.maxOrderQty}
              variants={values.variants}
              errors={errors}
              onSimpleChange={setField}
              onVariantsChange={(variants) => setField("variants", variants)}
              onOpenStock={openStock}
              isNew={!product?.id}
              productId={product?.id || null}
              movements={Array.isArray(stockMovementsQuery.data) ? stockMovementsQuery.data : (stockMovementsQuery.data?.rows || [])}
              movementsLoading={stockMovementsQuery.isLoading}
            />
          ) : null}

          {activeSection === "costing" || product ? (
            <div className={activeSection === "costing" ? "" : "hidden"}>
              {product ? (
                <ProductCostingFields
                  ref={costingRef}
                  productId={product.id}
                  onDirtyChange={setCostingDirty}
                  onCreateRawMaterial={openRawMaterials}
                  draftCosting={activeTabDraft?.costing || null}
                  onStateChange={(costing) => { costingStateRef.current = costing; }}
                  variants={values.variants}
                  mode={values.mode}
                  simplePrice={values.price}
                  simpleSku={values.sku}
                  unitLabel={values.unit || ""}
                  onApplyPrice={applyCostingPrice}
                />
              ) : (
                <ProductCostingFields
                  productId={null}
                  value={values.costing}
                  onChange={(costing) => setField("costing", costing)}
                  onCreateRawMaterial={openRawMaterials}
                  variants={values.variants}
                  mode={values.mode}
                  simplePrice={values.price}
                  simpleSku={values.sku}
                  unitLabel={values.unit || ""}
                  onApplyPrice={applyCostingPrice}
                />
              )}
            </div>
          ) : null}

          {activeSection === "review" ? (
            <ProductReviewTab productId={product?.id} />
          ) : null}

        </div>
        </FormPageLayout>
      </FormEditorLayout>

        <FormEditorFooter
          submitLabel={product ? "Simpan Perubahan" : "Tambah Produk"}
          submitIcon={product ? "save" : "add"}
          disabled={createMutation.isPending || updateMutation.isPending || saveProductCosting.isPending || !formDirty}
          tone={isAdmin ? "teal" : "emerald"}
          onDelete={product && onDelete ? () => onDelete(product) : undefined}
        />
      </form>
    </>
  );
}
