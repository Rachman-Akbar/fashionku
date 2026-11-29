import { afterEach, describe, expect, it } from "vitest";
import { cleanup, render, screen } from "@testing-library/react";
import { normalizeSellerProduct } from "@/features/seller/product/services/sellerProductService";
import { PRODUCT_TABLE_COLUMNS, SellerProductTable } from "@/features/seller/product/components/SellerProductTable";

const rows = [{
  id: 1,
  code: "PRD-1",
  name: "Kaos Basic",
  category: "Pakaian / Kaos",
  sku: "KAOS-BASIC-001",
  isActive: true,
  mode: "simple",
  price: 1000,
  stock: 5,
  poStock: 0,
  minStock: 0,
  totalStock: 5,
  variants: [],
  raw: { id: 1, code: "PRD-1", name: "Kaos Basic", is_active: true, store_name: "Fashionku", max_order_qty: 999999 },
}];

afterEach(cleanup);

function renderTable({ admin = false } = {}) {
  const columns = PRODUCT_TABLE_COLUMNS;
  return render(
    <SellerProductTable
      rows={rows}
      columns={columns}
      visibleSet={new Set(columns.map((column) => column.key))}
      columnOrder={columns.map((column) => column.key)}
      portal={admin ? "admin" : "seller"}
    />,
  );
}

function headers() {
  return screen.getAllByRole("columnheader").map((header) => header.textContent.trim());
}

describe("SellerProductTable headers", () => {
  it("keeps the imported product code distinct from its default SKU", () => {
    const product = normalizeSellerProduct({
      code: "PRD-1",
      variants: [{ sku: "KAOS-BASIC-001", is_default: true }],
    });

    expect(product.code).toBe("PRD-1");
    expect(product.sku).toBe("KAOS-BASIC-001");
  });

  it("shows product code separately from the variant SKU", () => {
    renderTable();

    expect(screen.getByText("Kode produk: PRD-1")).toBeTruthy();
    expect(screen.getByText("SKU: KAOS-BASIC-001")).toBeTruthy();
  });

  it("only shows the curated single-store columns", () => {
    renderTable();
    const labels = headers();
    expect(labels).toEqual(expect.arrayContaining(["Produk", "Kategori", "Mode", "Harga", "Stok", "Status"]));
    expect(screen.getByText("Pakaian / Kaos")).toBeTruthy();
    // Kolom teknis / multi-store tidak lagi dirender.
    expect(labels).not.toContain("Toko");
    expect(labels).not.toContain("Kode");
    expect(labels).not.toContain("Kota Toko");
    expect(labels).not.toContain("Maks. Order");
    expect(labels).not.toContain("Merek");
    expect(labels).not.toContain("Dibuat");
    expect(labels.filter((label) => label === "Status")).toHaveLength(1);
  });

  it("does not render a separate publication status column on any portal", () => {
    renderTable({ admin: true });
    expect(headers()).not.toContain("Status Admin");

    cleanup();
    renderTable();
    expect(headers()).not.toContain("Status Admin");
  });
});
