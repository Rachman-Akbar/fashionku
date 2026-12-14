import { describe, expect, it } from "vitest";
import { ALL_FINANCE_TYPES, isDebtTransaction, typeLabel } from "@/features/advanced/pages/FinancePage";
import { canRecordPayment, outstandingOf, paidPercent } from "@/features/advanced/finance/financeShared";

describe("jenis transaksi keuangan", () => {
  it("halaman keuangan memuat pemasukan, pengeluaran, piutang, dan hutang", () => {
    expect(ALL_FINANCE_TYPES).toEqual(["income", "expense", "receivable", "payable"]);
  });

  it("mengenali jenis hutang-piutang", () => {
    expect(isDebtTransaction("receivable")).toBe(true);
    expect(isDebtTransaction("payable")).toBe(true);
    expect(isDebtTransaction("income")).toBe(false);
    expect(isDebtTransaction("expense")).toBe(false);
  });

  it("memberi label bahasa Indonesia untuk setiap jenis", () => {
    expect(typeLabel("income")).toBe("Pemasukan");
    expect(typeLabel("expense")).toBe("Pengeluaran");
    expect(typeLabel("receivable")).toBe("Piutang");
    expect(typeLabel("payable")).toBe("Hutang");
  });
});

describe("pembayaran hutang/piutang", () => {
  const payable = { type: "payable", amount: 1000000, paid_amount: 250000, outstanding_amount: 750000 };

  it("menghitung sisa tagihan dan persentase terbayar", () => {
    expect(outstandingOf(payable)).toBe(750000);
    expect(paidPercent(payable)).toBe(25);
  });

  it("hanya hutang/piutang bersisa yang bisa dibayar", () => {
    expect(canRecordPayment(payable)).toBe(true);
    expect(canRecordPayment({ ...payable, paid_amount: 1000000, outstanding_amount: 0 })).toBe(false);
    expect(canRecordPayment({ type: "income", amount: 500000, paid_amount: 0 })).toBe(false);
  });
});
