import { useDeferredValue, useEffect, useMemo, useState } from "react";
import { useAuth } from "@/features/auth/context/AuthContext";
import { useAdminOrders, useSellerOrders } from "@/features/admin/order/services/orderManagementService";
import {
  advancedError,
  useCreateCustomer,
  useCustomers,
  useFinancePaymentHistory,
  useRecordFinancePayment,
  useSaveFinance,
} from "@/features/advanced/services/advancedMarketplaceService";
import { FormActionDock, FormEditorFooter, FormEditorLayout } from "@/shared/components/crud";
import { FormEditorSection, FormEditorTabs } from "@/shared/components/crud/FormEditorTabs";
import { FormPageLayout } from "@/shared/components/crud/FormPageLayout";
import { FormField, inputClassName, textAreaClassName } from "@/shared/components/form/FormField";
import { FormattedNumberInput } from "@/shared/components/form/FormattedNumberInput";
import { MultiImagePicker } from "@/shared/components/form";
import { SearchableSelect } from "@/shared/components/form/SearchableSelect";
import { useFormDirty } from "@/shared/hooks/useUnsavedChanges";
import { useTabDirtyGuard } from "@/shared/hooks/useTabDirtyGuard";
import { closeLoading, showError, showLoading, showSuccess } from "@/shared/utils/sweetAlert";
import {
  autoReference,
  initialForm,
  isDebtTransaction,
  money,
  nowInput,
  outstandingOf,
  paidPercent,
  ProofImageThumbs,
  typeLabel,
} from "./financeShared";

const PAYMENT_METHODS = [
  { value: "transfer", label: "Transfer" },
  { value: "cash", label: "Tunai" },
  { value: "ewallet", label: "E-Wallet" },
  { value: "manual", label: "Lainnya" },
];

const EMPTY_PAYMENT = { amount: "", method: "transfer", reference: "", notes: "" };

const WATCHED_FIELDS = ["type", "title", "description", "amount", "due_date", "occurred_at", "is_active", "order_id", "reference_number", "customer_id", "counterparty_name"];

function toForm(row, fallbackType) {
  if (!row) return initialForm(fallbackType);

  const metadata = row.metadata && typeof row.metadata === "object" ? row.metadata : {};

  return {
    type: row.type,
    title: row.title || "",
    description: row.description || "",
    amount: String(row.amount || ""),
    paid_amount: String(row.paid_amount || 0),
    due_date: row.due_date || "",
    occurred_at: row.occurred_at ? new Date(row.occurred_at).toISOString().slice(0, 16) : nowInput(),
    is_active: row.is_active !== false,
    order_id: row.order_id ? String(row.order_id) : "",
    reference_number: row.reference_number || autoReference(row.type),
    customer_id: String(row.user_id ?? metadata.counterparty_customer_id ?? (metadata.counterparty_name ? `legacy-${row.id}` : "")),
    user_id: row.user_id || "",
    counterparty_name: row.counterparty_name || metadata.counterparty_name || "",
    counterparty_email: row.counterparty_email || metadata.counterparty_email || "",
  };
}

function SummaryTile({ label, value, tone = "slate" }) {
  const tones = {
    slate: "text-slate-900",
    emerald: "text-emerald-700",
    rose: "text-rose-700",
  };

  return (
    <div className="rounded-[10px] bg-slate-50 px-3 py-2 ring-1 ring-slate-200">
      <p className="text-[10px] font-black uppercase tracking-wide text-slate-400">{label}</p>
      <p className={`text-sm font-extrabold ${tones[tone] || tones.slate}`}>{value}</p>
    </div>
  );
}

function PaymentHistoryList({ query, money: formatMoney }) {
  const payments = Array.isArray(query.data) ? query.data : query.data?.data || [];

  if (query.isLoading) {
    return <p className="text-sm text-slate-500">Memuat riwayat pembayaran...</p>;
  }

  if (!payments.length) {
    return (
      <div className="rounded-[10px] border border-dashed border-slate-300 bg-slate-50 px-4 py-8 text-center">
        <span className="material-symbols-outlined text-3xl text-slate-300">receipt_long</span>
        <p className="mt-1 text-sm font-semibold text-slate-500">Belum ada pembayaran tercatat.</p>
        <p className="text-xs text-slate-400">Catat pembayaran pada subtab Pembayaran agar riwayatnya tampil di sini.</p>
      </div>
    );
  }

  const total = payments.reduce((sum, row) => sum + Number(row.amount || 0), 0);

  return (
    <div className="overflow-x-auto rounded-[10px] ring-1 ring-slate-200">
      <table className="w-full text-left text-sm">
        <thead className="bg-slate-100 text-[11px] font-extrabold uppercase tracking-wide text-slate-600">
          <tr>
            <th className="whitespace-nowrap px-3 py-2">Tanggal</th>
            <th className="whitespace-nowrap px-3 py-2 text-right">Nominal</th>
            <th className="whitespace-nowrap px-3 py-2">Metode</th>
            <th className="whitespace-nowrap px-3 py-2">Referensi</th>
            <th className="px-3 py-2">Catatan</th>
            <th className="whitespace-nowrap px-3 py-2">Bukti</th>
            <th className="whitespace-nowrap px-3 py-2 text-right">Sisa Setelah Bayar</th>
          </tr>
        </thead>
        <tbody className="divide-y divide-slate-100 bg-white">
          {payments.map((row) => (
            <tr key={row.id} className="hover:bg-slate-50/60">
              <td className="whitespace-nowrap px-3 py-2 text-xs text-slate-600">
                {row.paid_at ? new Date(row.paid_at).toLocaleString("id-ID") : "-"}
              </td>
              <td className="whitespace-nowrap px-3 py-2 text-right text-sm font-extrabold text-emerald-700">{formatMoney(row.amount)}</td>
              <td className="whitespace-nowrap px-3 py-2 text-xs font-semibold uppercase text-slate-600">{row.payment_method || "manual"}</td>
              <td className="whitespace-nowrap px-3 py-2 font-mono text-[11px] text-slate-500">{row.reference_number || "-"}</td>
              <td className="max-w-[220px] truncate px-3 py-2 text-xs text-slate-500" title={row.notes || ""}>{row.notes || "-"}</td>
              <td className="px-3 py-2"><ProofImageThumbs row={row} size={28} emptyText="-" /></td>
              <td className="whitespace-nowrap px-3 py-2 text-right text-xs font-bold text-slate-700">{formatMoney(row.balance_after)}</td>
            </tr>
          ))}
        </tbody>
        <tfoot className="bg-slate-50 text-xs font-extrabold text-slate-700">
          <tr>
            <td className="px-3 py-2" colSpan={1}>Total</td>
            <td className="px-3 py-2 text-right">{formatMoney(total)}</td>
            <td className="px-3 py-2" colSpan={5}>{`${payments.length} pembayaran`}</td>
          </tr>
        </tfoot>
      </table>
    </div>
  );
}

/**
 * Editor keuangan sebagai halaman penuh (tanpa header dialog), mengikuti
 * layout editor Product: bar subtab lengket di atas, kartu bagian per grup
 * isian, dock aksi di kanan, dan footer aksi di layar kecil.
 */
export function FinanceEditor({
  open,
  entity,
  presetType,
  initialSection = "detail",
  allowedTypes,
  onClose,
  onDelete,
  onSaved,
  onPaymentRecorded,
}) {
  const [form, setForm] = useState(() => toForm(null, allowedTypes[0]));
  const [initialFormData, setInitialFormData] = useState(null);
  const [proofImages, setProofImages] = useState([]);
  const [initialProofImages, setInitialProofImages] = useState([]);
  const [activeSection, setActiveSection] = useState(initialSection);
  const [orderSearch, setOrderSearch] = useState("");
  const [customerSearch, setCustomerSearch] = useState("");
  const [newPartyOpen, setNewPartyOpen] = useState(false);
  const [newPartyForm, setNewPartyForm] = useState({ name: "", email: "", phone_number: "" });
  const [createdParty, setCreatedParty] = useState(null);
  const [paymentForm, setPaymentForm] = useState(EMPTY_PAYMENT);
  const [paymentImages, setPaymentImages] = useState([]);
  // Data transaksi setelah pembayaran disimpan, supaya sisa tagihan langsung
  // diperbarui tanpa harus menutup tab.
  const [liveRow, setLiveRow] = useState(null);

  const { activeRole } = useAuth();
  const saveMutation = useSaveFinance();
  const createCustomerMutation = useCreateCustomer();
  const paymentMutation = useRecordFinancePayment();
  const entityId = entity?.id ?? null;
  const current = liveRow && liveRow.id === entityId ? liveRow : entity;
  const isDebt = isDebtTransaction(current?.type);
  const outstanding = outstandingOf(current);
  const percent = paidPercent(current);
  const saved = Boolean(entityId);

  const paymentHistoryQuery = useFinancePaymentHistory(entityId, open && saved && isDebt);

  const deferredOrderSearch = useDeferredValue(orderSearch.trim());
  const deferredCustomerSearch = useDeferredValue(customerSearch.trim());
  const sellerOrderQuery = useSellerOrders({ per_page: 20, enabled: open && activeRole !== "admin", ...(deferredOrderSearch ? { order_number: deferredOrderSearch } : {}) });
  const adminOrderQuery = useAdminOrders({ per_page: 20, enabled: open && activeRole === "admin", ...(deferredOrderSearch ? { order_number: deferredOrderSearch } : {}) });
  const customerQuery = useCustomers({
    per_page: 100,
    ...(deferredCustomerSearch ? { search: deferredCustomerSearch } : {}),
  }, { enabled: open && activeRole === "admin" && isDebtTransaction(form.type) });
  const orderRows = activeRole === "admin" ? adminOrderQuery.rows : sellerOrderQuery.rows;
  const orderOptions = useMemo(() => {
    const options = orderRows.map((order) => ({
      value: String(order.orderId || order.id),
      label: order.orderNumber || `Order #${order.id}`,
      keywords: `${order.subOrderNumber || ""} ${order.storeName || ""} ${order.customerName || ""}`,
    }));
    const currentId = String(form.order_id || "");
    if (currentId && !options.some((option) => option.value === currentId)) {
      options.unshift({ value: currentId, label: current?.order_number || `Order #${currentId}`, keywords: current?.order_number || "" });
    }
    return options;
  }, [current?.order_number, form.order_id, orderRows]);
  const selectedOrder = useMemo(() => orderRows.find((order) => String(order.orderId || order.id) === String(form.order_id || "")) || null, [form.order_id, orderRows]);
  const customerOptions = useMemo(() => {
    const options = (customerQuery.data?.rows || []).map((customer) => ({
      value: String(customer.user_id || customer.id),
      label: `${customer.name || "Pelanggan"}${customer.email ? ` · ${customer.email}` : ""} (${customer.has_account ? "Akun" : "Tanpa akun"})`,
      keywords: `${customer.code || ""} ${customer.email || ""} ${customer.phone_number || ""}`,
      customer_id: customer.id,
      user_id: customer.user_id || "",
      name: customer.name || "",
      email: customer.email || "",
    }));
    if (createdParty && !options.some((option) => option.value === createdParty.value)) {
      options.unshift(createdParty);
    }
    const selectedId = String(form.customer_id || "");
    if (selectedId && !options.some((option) => option.value === selectedId)) {
      options.unshift({
        value: selectedId,
        label: form.counterparty_name || form.counterparty_email || "Yang bersangkutan tersimpan",
        customer_id: current?.metadata?.counterparty_customer_id ?? (!form.user_id && /^\d+$/.test(selectedId) ? Number(selectedId) : null),
        user_id: form.user_id || "",
        name: form.counterparty_name || "",
        email: form.counterparty_email || "",
      });
    }
    return options;
  }, [createdParty, customerQuery.data?.rows, current, form.counterparty_email, form.counterparty_name, form.customer_id, form.user_id]);

  const formDirty = useFormDirty(form, initialFormData, WATCHED_FIELDS);
  const imagesDirty = useMemo(() => JSON.stringify(proofImages) !== JSON.stringify(initialProofImages), [proofImages, initialProofImages]);
  const dirty = Boolean(initialFormData) && (formDirty || imagesDirty);
  useTabDirtyGuard(dirty);

  // Reset isian setiap kali tab data berganti / dibuka dengan subtab tertentu.
  useEffect(() => {
    if (!open) return;

    const nextForm = toForm(entity, presetType || allowedTypes[0]);
    setForm(nextForm);
    setInitialFormData(nextForm);
    setProofImages(entity?.proof_images || []);
    setInitialProofImages(entity?.proof_images || []);
    setLiveRow(null);
    setPaymentForm(EMPTY_PAYMENT);
    setPaymentImages([]);
    setOrderSearch("");
    setCustomerSearch("");
    setNewPartyOpen(false);
    setNewPartyForm({ name: "", email: "", phone_number: "" });
    setCreatedParty(null);
    // Subtab Pembayaran/Riwayat hanya berlaku untuk hutang & piutang; tombol
    // Bayar pada daftar mengirim initialSection="payment" agar subtab itu
    // langsung terbuka saat tab data dibuka.
    setActiveSection(entity && isDebtTransaction(entity.type) ? initialSection : "detail");
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [open, entityId, presetType, initialSection]);

  const tabs = useMemo(() => {
    const items = [{ id: "detail", label: "Detail", icon: "description" }];
    if (saved && isDebt) {
      items.push({ id: "payment", label: "Pembayaran", icon: "payments" });
      items.push({ id: "history", label: "Riwayat Bayar", icon: "receipt_long" });
    }
    return items;
  }, [isDebt, saved]);
  const section = tabs.some((tab) => tab.id === activeSection) ? activeSection : "detail";

  if (!open) return null;

  function setField(field, value) {
    setForm((currentForm) => ({ ...currentForm, [field]: value }));
  }

  function applyOrder(orderId) {
    const nextId = String(orderId || "");
    const order = orderRows.find((item) => String(item.orderId || item.id) === nextId) || null;
    setForm((currentForm) => ({
      ...currentForm,
      order_id: order ? nextId : "",
      title: order && !currentForm.title.trim() ? `Pesanan ${order.orderNumber}` : currentForm.title,
      amount: order && !String(currentForm.amount).trim() ? String(order.total || "") : currentForm.amount,
      reference_number: order && !String(currentForm.reference_number).trim() ? `INV/${order.orderNumber}` : currentForm.reference_number,
    }));
  }

  function applyCustomer(customerId) {
    const id = String(customerId || "");
    const customer = customerOptions.find((option) => option.value === id);
    setForm((currentForm) => ({
      ...currentForm,
      customer_id: id,
      user_id: customer?.user_id || "",
      counterparty_name: customer?.name || "",
      counterparty_email: customer?.email || "",
    }));
  }

  async function createParty() {
    if (createCustomerMutation.isPending) return;
    const name = newPartyForm.name.trim();
    if (!name) {
      showError("Nama belum diisi", "Masukkan nama pihak yang bersangkutan.");
      return;
    }

    try {
      const customer = await createCustomerMutation.mutateAsync({
        name,
        email: newPartyForm.email.trim() || null,
        phone_number: newPartyForm.phone_number.trim() || null,
        account: "none",
      });
      const party = {
        value: String(customer.user_id || customer.id),
        label: `${customer.name || name}${customer.email ? ` · ${customer.email}` : ""} (Tanpa akun)`,
        keywords: `${customer.code || ""} ${customer.email || ""} ${customer.phone_number || ""}`,
        customer_id: customer.id,
        user_id: customer.user_id || "",
        name: customer.name || name,
        email: customer.email || "",
      };
      setCreatedParty(party);
      setForm((currentForm) => ({
        ...currentForm,
        customer_id: party.value,
        user_id: party.user_id,
        counterparty_name: party.name,
        counterparty_email: party.email,
      }));
      setNewPartyForm({ name: "", email: "", phone_number: "" });
      setNewPartyOpen(false);
      showSuccess("Berhasil", "Yang bersangkutan berhasil ditambahkan dan dipilih.");
    } catch (error) {
      showError("Gagal menambahkan", advancedError(error));
    }
  }

  function applyType(nextType) {
    setForm((currentForm) => ({
      ...currentForm,
      type: nextType,
      reference_number: !String(currentForm.reference_number).trim() || currentForm.reference_number === autoReference(currentForm.type)
        ? autoReference(nextType)
        : currentForm.reference_number,
    }));
  }

  async function submit(event) {
    event.preventDefault();
    const loading = showLoading("Menyimpan...", "Data keuangan sedang disimpan");
    try {
      const {
        paid_amount: _paidAmount,
        customer_id: _customerId,
        counterparty_name: _counterpartyName,
        counterparty_email: _counterpartyEmail,
        user_id: selectedUserId,
        ...editableForm
      } = form;
      const isAdminDebt = activeRole === "admin" && isDebtTransaction(form.type);
      const selectedCustomer = customerOptions.find((option) => option.value === String(form.customer_id || ""));
      const result = await saveMutation.mutateAsync({
        id: entityId,
        values: {
          ...editableForm,
          amount: Number(form.amount),
          order_id: form.order_id ? Number(form.order_id) : null,
          reference_number: String(form.reference_number || "").trim() || null,
          due_date: form.due_date || null,
          occurred_at: new Date(form.occurred_at).toISOString(),
          proof_images: proofImages,
          ...(isAdminDebt ? {
            user_id: selectedUserId || null,
            metadata: {
              ...(current?.metadata || {}),
              counterparty_customer_id: selectedCustomer?.customer_id ?? null,
              counterparty_name: form.counterparty_name || null,
              counterparty_email: form.counterparty_email || null,
            },
          } : {}),
        },
      });
      closeLoading();
      showSuccess("Berhasil", `${typeLabel(form.type)} berhasil disimpan.`);
      onSaved?.(result);
    } catch (error) {
      closeLoading();
      showError("Gagal", advancedError(error));
    }
  }

  async function submitPayment(event) {
    event?.preventDefault?.();
    if (paymentMutation.isPending) return;
    if (!entityId) {
      showError("Gagal", "Simpan transaksi terlebih dahulu sebelum mencatat pembayaran.");
      return;
    }

    const amount = Number(paymentForm.amount);
    if (!Number.isFinite(amount) || amount <= 0) {
      showError("Nominal belum diisi", "Masukkan nominal pembayaran lebih besar dari 0.");
      return;
    }

    const loading = showLoading("Mencatat Pembayaran...", "Pembayaran sedang diproses");
    try {
      const updated = await paymentMutation.mutateAsync({
        id: entityId,
        amount,
        payment_method: paymentForm.method,
        reference_number: paymentForm.reference || null,
        notes: paymentForm.notes || null,
        proof_images: paymentImages,
      });
      closeLoading();
      setLiveRow(updated);
      setPaymentForm(EMPTY_PAYMENT);
      setPaymentImages([]);
      showSuccess("Berhasil", "Pembayaran berhasil dicatat dan masuk ke riwayat pembayaran.");
      await paymentHistoryQuery.refetch();
      onPaymentRecorded?.(updated);
      setActiveSection("history");
    } catch (error) {
      closeLoading();
      showError("Gagal", advancedError(error));
    }
  }

  const typeOptions = allowedTypes.map((item) => ({ value: item, label: typeLabel(item) }));

  // Enter pada isian pembayaran mencatat pembayaran, bukan menyimpan transaksi:
  // di subtab Pembayaran aksi utama pengguna adalah mencatat cicilan.
  function handlePaymentKeyDown(event) {
    if (event.key !== "Enter") return;
    const tag = event.target?.tagName;
    if (tag === "TEXTAREA" || tag === "BUTTON") return;
    event.preventDefault();
    void submitPayment();
  }

  return (
    <form onSubmit={submit}>
      <FormEditorLayout
        actions={(
          <FormActionDock
            tone="emerald"
            save={{ icon: saved ? "save" : "add", label: saved ? "Simpan" : "Tambah" }}
            disabled={saveMutation.isPending || !dirty}
            onDelete={saved && onDelete ? () => onDelete(current) : undefined}
            extraActions={saved && isDebt && outstanding > 0
              ? [{ icon: "payments", label: "Bayar", tone: "teal", onClick: () => setActiveSection("payment") }]
              : []}
          />
        )}
      >
        <FormPageLayout
          header={(
            <div className="sticky top-0 z-30 -mx-3 -mt-px bg-slate-50 sm:-mx-4">
              <div className="px-3 pt-2 sm:px-4">
                <FormEditorTabs tabs={tabs} activeTab={section} onChange={setActiveSection} />
              </div>
            </div>
          )}
        >
          {section === "detail" ? (
            <div className="space-y-5">
              <FormEditorSection icon="receipt_long" title="Informasi Transaksi" description="Data utama transaksi keuangan yang tampil pada daftar dan laporan.">
                <div className="grid gap-4 md:grid-cols-2">
                  <FormField label="Jenis" required>
                    <SearchableSelect
                      value={form.type}
                      onChange={applyType}
                      options={typeOptions}
                      placeholder="Pilih jenis transaksi"
                      searchPlaceholder="Cari jenis transaksi"
                      clearable={false}
                    />
                  </FormField>

                  <FormField label="Judul" required hint={selectedOrder ? "Terisi otomatis dari pesanan, bisa diubah." : undefined}>
                    <input value={form.title} onChange={(event) => setField("title", event.target.value)} className={inputClassName} required />
                  </FormField>

                  <FormField label="Nominal" required>
                    <FormattedNumberInput decimal scale={2} min="1" step="0.01" value={form.amount} onChange={(value) => setField("amount", value)} required />
                  </FormField>

                  <FormField label="Tanggal Transaksi" required>
                    <input type="datetime-local" value={form.occurred_at} onChange={(event) => setField("occurred_at", event.target.value)} className={inputClassName} required />
                  </FormField>

                  {isDebtTransaction(form.type) ? (
                    <FormField label="Jatuh Tempo" hint="Dipakai untuk perhitungan umur hutang/piutang.">
                      <input type="date" value={form.due_date} onChange={(event) => setField("due_date", event.target.value)} className={inputClassName} />
                    </FormField>
                  ) : null}

                  {activeRole === "admin" && isDebtTransaction(form.type) ? (
                    <div className="space-y-2 md:col-span-2">
                      <FormField label="Yang Bersangkutan" hint="Pilih atau tambahkan pihak terkait, baik pelanggan maupun toko.">
                        <SearchableSelect
                          value={form.customer_id || ""}
                          onChange={applyCustomer}
                          options={customerOptions}
                          onSearch={setCustomerSearch}
                          placeholder="Pilih yang bersangkutan"
                          searchPlaceholder="Cari nama, email, atau kode"
                          emptyText={customerQuery.isError ? "Gagal memuat data pihak" : "Yang bersangkutan tidak ditemukan"}
                        />
                      </FormField>
                      <button
                        type="button"
                        onClick={() => setNewPartyOpen((isOpen) => !isOpen)}
                        className="inline-flex h-8 items-center gap-1.5 rounded-md px-2.5 text-xs font-bold text-emerald-700 transition hover:bg-emerald-50"
                      >
                        <span className="material-symbols-outlined text-base">{newPartyOpen ? "close" : "person_add"}</span>
                        {newPartyOpen ? "Batal tambah" : "Tambah yang bersangkutan"}
                      </button>
                      {newPartyOpen ? (
                        <div className="grid gap-3 rounded-lg border border-emerald-200 bg-emerald-50/50 p-3 sm:grid-cols-2">
                          <FormField label="Nama" required>
                            <input
                              value={newPartyForm.name}
                              onChange={(event) => setNewPartyForm((value) => ({ ...value, name: event.target.value }))}
                              className={inputClassName}
                              placeholder="Nama orang atau toko"
                              maxLength={255}
                              disabled={createCustomerMutation.isPending}
                            />
                          </FormField>
                          <FormField label="Email" hint="Opsional">
                            <input
                              type="email"
                              value={newPartyForm.email}
                              onChange={(event) => setNewPartyForm((value) => ({ ...value, email: event.target.value }))}
                              className={inputClassName}
                              placeholder="Email (opsional)"
                              maxLength={255}
                              disabled={createCustomerMutation.isPending}
                            />
                          </FormField>
                          <FormField label="Telepon" hint="Opsional">
                            <input
                              type="tel"
                              value={newPartyForm.phone_number}
                              onChange={(event) => setNewPartyForm((value) => ({ ...value, phone_number: event.target.value }))}
                              className={inputClassName}
                              placeholder="Nomor telepon"
                              maxLength={20}
                              disabled={createCustomerMutation.isPending}
                            />
                          </FormField>
                          <div className="flex items-end">
                            <button
                              type="button"
                              onClick={() => { void createParty(); }}
                              disabled={createCustomerMutation.isPending || !newPartyForm.name.trim()}
                              className="inline-flex h-10 items-center justify-center gap-1.5 rounded-md bg-emerald-600 px-4 text-sm font-bold text-white transition hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-50"
                            >
                              <span className="material-symbols-outlined text-base">person_add</span>
                              {createCustomerMutation.isPending ? "Menyimpan..." : "Simpan & pilih"}
                            </button>
                          </div>
                        </div>
                      ) : null}
                    </div>
                  ) : null}

                  {saved && isDebt ? (
                    <FormField label="Sudah Dibayar" hint="Hanya berubah lewat subtab Pembayaran agar seluruh cicilan tercatat.">
                      <FormattedNumberInput decimal scale={2} min="0" step="0.01" value={form.paid_amount} disabled />
                    </FormField>
                  ) : null}

                  <FormField
                    label="No. Pesanan"
                    hint={selectedOrder ? `Toko ${selectedOrder.storeName || "-"} · Total ${money(selectedOrder.total)}` : "Opsional. Pilih pesanan untuk mengisi nominal dan nomor invoice otomatis."}
                  >
                    <SearchableSelect
                      value={form.order_id || ""}
                      onChange={applyOrder}
                      options={orderOptions}
                      onSearch={setOrderSearch}
                      placeholder="Pilih / cari pesanan"
                      searchPlaceholder="Cari nomor pesanan"
                      emptyText="Pesanan tidak ditemukan"
                    />
                  </FormField>

                  <FormField label="No. Invoice / Referensi" hint="Boleh dikosongkan, sistem membuat nomor otomatis.">
                    <input value={form.reference_number} placeholder={autoReference(form.type)} onChange={(event) => setField("reference_number", event.target.value)} className={inputClassName} />
                  </FormField>

                  <FormField label="Deskripsi" className="md:col-span-2">
                    <textarea value={form.description} onChange={(event) => setField("description", event.target.value)} className={textAreaClassName} />
                  </FormField>
                </div>
              </FormEditorSection>

              <FormEditorSection icon="photo_library" title="Bukti Transparansi" description="Nota, bukti transfer, atau surat sebagai bukti transaksi. Maksimal 5 gambar.">
                <MultiImagePicker value={proofImages} onChange={setProofImages} scope={isDebtTransaction(form.type) ? "finance/payments" : "finance/cashflow"} maxFiles={5} />
              </FormEditorSection>
            </div>
          ) : null}

          {section === "payment" ? (
            <div className="space-y-5" onKeyDown={handlePaymentKeyDown}>
              <FormEditorSection icon="account_balance_wallet" title="Ringkasan Tagihan" description={current?.reference_number || ""}>
                <div className="grid gap-2 sm:grid-cols-3">
                  <SummaryTile label="Total" value={money(current?.amount)} />
                  <SummaryTile label="Terbayar" value={money(current?.paid_amount)} tone="emerald" />
                  <SummaryTile label="Sisa Tagihan" value={money(outstanding)} tone={outstanding > 0 ? "rose" : "emerald"} />
                </div>
                <div className="mt-3 flex items-center gap-3">
                  <div className="h-2 flex-1 overflow-hidden rounded-full bg-slate-200">
                    <div className={`h-full transition-all duration-300 ${percent >= 100 ? "bg-emerald-500" : percent >= 50 ? "bg-amber-500" : "bg-rose-500"}`} style={{ width: `${percent}%` }} />
                  </div>
                  <span className="text-xs font-extrabold text-slate-600">{percent}%</span>
                </div>
              </FormEditorSection>

              <FormEditorSection icon="payments" title="Catat Pembayaran" description="Setiap pembayaran langsung masuk ke riwayat pembayaran transaksi ini.">
                {outstanding <= 0 ? (
                  <p className="rounded-[10px] bg-emerald-50 px-3 py-2 text-sm font-semibold text-emerald-700">
                    Transaksi ini sudah lunas. Tidak ada sisa tagihan yang perlu dibayar.
                  </p>
                ) : (
                  <>
                    <div className="grid gap-4 md:grid-cols-2">
                      <FormField label="Nominal Pembayaran" required hint={`Maksimal ${money(outstanding)}`}>
                        <div className="flex items-center gap-2">
                          <FormattedNumberInput
                            decimal
                            scale={2}
                            min="0.01"
                            step="0.01"
                            max={outstanding}
                            value={paymentForm.amount}
                            onChange={(value) => setPaymentForm((currentForm) => ({ ...currentForm, amount: value }))}
                            className="min-w-0 flex-1"
                          />
                          <button
                            type="button"
                            onClick={() => setPaymentForm((currentForm) => ({ ...currentForm, amount: String(outstanding) }))}
                            className="h-11 shrink-0 rounded-[10px] border border-emerald-200 bg-emerald-50 px-3 text-xs font-extrabold text-emerald-700 hover:bg-emerald-100"
                            title="Isi nominal dengan sisa tagihan"
                          >
                            Lunasi
                          </button>
                        </div>
                      </FormField>

                      <FormField label="Metode Pembayaran">
                        <SearchableSelect
                          value={paymentForm.method}
                          onChange={(value) => setPaymentForm((currentForm) => ({ ...currentForm, method: value }))}
                          options={PAYMENT_METHODS}
                          placeholder="Pilih metode pembayaran"
                          searchPlaceholder="Cari metode pembayaran"
                          clearable={false}
                        />
                      </FormField>

                      <FormField label="Nomor Referensi">
                        <input value={paymentForm.reference} onChange={(event) => setPaymentForm((currentForm) => ({ ...currentForm, reference: event.target.value }))} className={inputClassName} />
                      </FormField>

                      <FormField label="Catatan">
                        <input value={paymentForm.notes} onChange={(event) => setPaymentForm((currentForm) => ({ ...currentForm, notes: event.target.value }))} className={inputClassName} />
                      </FormField>

                      <div className="md:col-span-2">
                        <FormField label="Bukti Pembayaran" hint="Unggah bukti transfer/pembayaran. Maksimal 5 gambar.">
                          <MultiImagePicker value={paymentImages} onChange={setPaymentImages} scope="finance/payments" maxFiles={5} />
                        </FormField>
                      </div>
                    </div>

                    <div className="mt-4 flex flex-wrap items-center justify-end gap-2 border-t border-slate-100 pt-4">
                      <button
                        type="button"
                        onClick={() => { setPaymentForm(EMPTY_PAYMENT); setPaymentImages([]); }}
                        className="h-10 rounded-[10px] border border-slate-200 bg-white px-4 text-sm font-extrabold text-slate-600 hover:bg-slate-50"
                      >
                        Reset
                      </button>
                      <button
                        type="button"
                        onClick={submitPayment}
                        disabled={paymentMutation.isPending}
                        className="inline-flex h-10 items-center gap-[5px] rounded-[10px] bg-emerald-600 px-4 text-sm font-extrabold text-white hover:bg-emerald-700 disabled:opacity-60"
                      >
                        <span className="material-symbols-outlined text-[18px]">payments</span>
                        Catat Pembayaran
                      </button>
                    </div>
                  </>
                )}
              </FormEditorSection>
            </div>
          ) : null}

          {section === "history" ? (
            <FormEditorSection icon="receipt_long" title="Riwayat Pembayaran" description="Seluruh pembayaran/cicilan yang tercatat untuk transaksi ini.">
              <PaymentHistoryList query={paymentHistoryQuery} money={money} />
            </FormEditorSection>
          ) : null}
        </FormPageLayout>
      </FormEditorLayout>

      <FormEditorFooter
        onCancel={onClose}
        submitLabel={saved ? "Simpan Perubahan" : `Tambah ${typeLabel(form.type)}`}
        submitIcon={saved ? "save" : "add"}
        disabled={saveMutation.isPending || !dirty}
        tone="emerald"
        onDelete={saved && onDelete ? () => onDelete(current) : undefined}
      />
    </form>
  );
}

export default FinanceEditor;
