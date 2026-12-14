// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from "vitest";
import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import { MemoryRouter, useLocation } from "react-router-dom";
import CustomersPage from "@/features/advanced/pages/CustomersPage";
import { PanelTabsProvider } from "@/shared/layout/tabs";

const CUSTOMER_ROW = {
  id: 7,
  user_id: "u-9",
  code: "PLG-007",
  name: "Pelanggan Uji",
  email: "pelanggan.uji@test.local",
  avatar: null,
  is_active: true,
  is_email_verified: true,
  note: null,
  is_manual: true,
  orders_count: 0,
  total_spent: 0,
  last_order_at: null,
  registered_at: null,
};

vi.mock("@/features/advanced/services/advancedMarketplaceService", () => ({
  useCustomers: () => ({
    data: { rows: [CUSTOMER_ROW], meta: {} },
    isLoading: false,
    isPlaceholderData: false,
    hasNextPage: false,
    isFetchingNextPage: false,
    fetchNextPage: vi.fn(),
    refetch: vi.fn(),
  }),
  useCreateCustomer: () => ({ mutate: vi.fn(), mutateAsync: vi.fn(), isPending: false }),
  useUpdateCustomer: () => ({ mutate: vi.fn(), mutateAsync: vi.fn(), isPending: false }),
  useDeleteCustomer: () => ({ mutate: vi.fn(), mutateAsync: vi.fn(), isPending: false }),
  advancedError: (error) => String(error?.message || "error"),
}));

vi.mock("@/shared/excel", () => ({
  ExcelActionButtons: () => null,
}));

function LocationProbe() {
  const location = useLocation();
  return <p data-testid="location">{location.pathname}</p>;
}

function renderPage() {
  return render(
    <MemoryRouter initialEntries={["/admin/customers"]}>
      <PanelTabsProvider items={[{ label: "Pelanggan", href: "/admin/customers", icon: "groups" }]}>
        <CustomersPage />
        <LocationProbe />
      </PanelTabsProvider>
    </MemoryRouter>,
  );
}

afterEach(cleanup);

describe("CustomersPage upsert pelanggan", () => {
  it("membuka form pelanggan di tab pelanggan, bukan pindah ke halaman pengguna", () => {
    renderPage();

    fireEvent.click(screen.getByTitle("Tambah Pelanggan"));

    expect(screen.getByText("Informasi Pelanggan")).toBeTruthy();
    expect(screen.getByLabelText(/Nama/)).toBeTruthy();
    expect(screen.getByLabelText(/Email/)).toBeTruthy();
    // Tidak boleh ada redirect ke modul pengguna.
    expect(screen.getByTestId("location").textContent).toBe("/admin/customers");
  });

  it("menampilkan form detail pelanggan saat baris diklik", () => {
    renderPage();

    fireEvent.click(screen.getByText("Pelanggan Uji").closest("tr"));

    expect(screen.getByText("Informasi Pelanggan")).toBeTruthy();
    expect(screen.getByDisplayValue("Pelanggan Uji")).toBeTruthy();
    expect(screen.getByTestId("location").textContent).toBe("/admin/customers");
  });
});
