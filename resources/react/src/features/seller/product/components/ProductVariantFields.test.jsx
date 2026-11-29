import { useState } from "react";
import { describe, expect, it } from "vitest";
import { cleanup, render, screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { ProductVariantFields } from "@/features/seller/product/components/ProductVariantFields";

const variants = [
  { clientId: "variant-1", id: null, name: "Merah", sku: "", price: "", stock: 0, values: [] },
];

const attributes = [{ id: 1, name: "Warna", type: "text" }];

function StatefulVariantFields({ initialVariants }) {
  const [currentVariants, setCurrentVariants] = useState(initialVariants);

  return <ProductVariantFields variants={currentVariants} attributes={attributes} onChange={setCurrentVariants} />;
}

describe("ProductVariantFields", () => {
  it("tidak lagi menampilkan rumus SKU maupun tombol Buat SKU di samping SKU", () => {
    render(<ProductVariantFields variants={variants} attributes={attributes} onChange={() => {}} />);

    expect(screen.queryByText(/Rumus SKU/i)).toBeNull();
    expect(screen.queryByText(/Dipakai tombol/i)).toBeNull();
    expect(screen.queryByRole("button", { name: /Buat SKU/i })).toBeNull();
    // Input SKU tetap ada supaya SKU bisa diisi manual.
    expect(screen.getByPlaceholderText("Kosongkan untuk otomatis")).toBeTruthy();
    cleanup();
  });

  it("dropdown atribut bisa diketik dan menawarkan penambahan atribut baru", () => {
    render(<ProductVariantFields variants={[{ ...variants[0], values: [{ clientId: "v-1", attributeId: "", value: "" }] }]} attributes={attributes} onChange={() => {}} onCreateAttribute={async (name) => ({ value: "2", label: name })} />);

    expect(screen.getByText("Pilih / ketik atribut")).toBeTruthy();
    cleanup();
  });

  it("Enter menambah attribute dan memindahkan fokus ke selector berikutnya", async () => {
    const variantWithValue = {
      ...variants[0],
      values: [{ clientId: "value-1", attributeId: 1, value: "Merah" }],
    };
    const user = userEvent.setup();
    render(<StatefulVariantFields initialVariants={[variantWithValue]} />);

    await user.click(screen.getByLabelText("Nilai attribute"));
    await user.keyboard("{Enter}");

    await waitFor(() => {
      expect(screen.getAllByLabelText("Nilai attribute")).toHaveLength(2);
      expect(document.activeElement).toBe(screen.getByRole("button", { name: "Pilih / ketik atribut" }));
    });

    await user.keyboard("{Enter}");
    await screen.findByRole("combobox");
    await user.keyboard("{Enter}");
    await waitFor(() => {
      expect(document.activeElement).toBe(screen.getAllByLabelText("Nilai attribute")[1]);
    });
    cleanup();
  });

  it("Enter pada tombol silang menghapus attribute", async () => {
    const user = userEvent.setup();
    const variantWithValues = {
      ...variants[0],
      values: [
        { clientId: "value-1", attributeId: 1, value: "Merah" },
        { clientId: "value-2", attributeId: 1, value: "Biru" },
      ],
    };
    render(<StatefulVariantFields initialVariants={[variantWithValues]} />);

    screen.getAllByRole("button", { name: "Hapus attribute" })[0].focus();
    await user.keyboard("{Enter}");

    expect(screen.getAllByLabelText("Nilai attribute")).toHaveLength(1);
    cleanup();
  });

  it("Enter pada tanda silang selector menghapus pilihan atribut", async () => {
    const user = userEvent.setup();
    const variantWithValue = {
      ...variants[0],
      values: [{ clientId: "value-1", attributeId: 1, value: "Merah" }],
    };
    render(<StatefulVariantFields initialVariants={[variantWithValue]} />);

    screen.getByRole("button", { name: "Hapus pilihan" }).focus();
    await user.keyboard("{Enter}");

    expect(screen.getByRole("button", { name: "Pilih / ketik atribut" })).toBeTruthy();
    cleanup();
  });
});
