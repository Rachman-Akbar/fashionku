import { afterEach, describe, expect, it, vi } from "vitest";
import { cleanup, render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";

vi.mock("@/shared/utils/userFeedback", async (importOriginal) => {
  const actual = await importOriginal();
  return { ...actual, confirmDiscardChanges: vi.fn().mockResolvedValue(false) };
});

import { MemoryRouter } from "react-router-dom";
import { PanelTabsProvider, usePanelTabs } from "@/shared/layout/tabs";
import { NotificationCenterProvider, useNotificationCenter } from "@/shared/notifications/NotificationCenterContext";
import { useAdminActionTracker } from "./useAdminActionTracker";
import { confirmDiscardChanges } from "@/shared/utils/userFeedback";

afterEach(cleanup);

function ActionHarness() {
  const tabs = usePanelTabs();
  const center = useNotificationCenter();
  const actions = useAdminActionTracker();

  return (
    <div>
      <button type="button" onClick={() => tabs.openEditTab({ id: 12, name: "Produk" })}>buka detail</button>
      <button type="button" onClick={() => tabs.setTabDirty(tabs.activeTab?.id, true)}>ubah data</button>
      <button type="button" onClick={() => actions.startAction({ title: "Simpan Produk", showLoading: false })}>simpan</button>
      <p data-testid="active-tab">{tabs.activeTab?.id}</p>
      <p data-testid="closing-tabs">{Object.keys(tabs.closingTabIds).join(",")}</p>
      <p data-testid="queue-status">{center.items.map((item) => item.status).join(",")}</p>
      <p data-testid="notification-open">{String(center.open)}</p>
    </div>
  );
}

describe("useAdminActionTracker", () => {
  it("membuka antrean dan menutup tab aktif tanpa konfirmasi saat aksi dimulai", async () => {
    const user = userEvent.setup();
    render(
      <MemoryRouter initialEntries={["/admin/products"]}>
        <NotificationCenterProvider>
          <PanelTabsProvider items={[{ href: "/admin/products", label: "Produk" }]}>
            <ActionHarness />
          </PanelTabsProvider>
        </NotificationCenterProvider>
      </MemoryRouter>,
    );

    await user.click(screen.getByRole("button", { name: "buka detail" }));
    await user.click(screen.getByRole("button", { name: "ubah data" }));
    await user.click(screen.getByRole("button", { name: "simpan" }));

    expect(confirmDiscardChanges).not.toHaveBeenCalled();
    expect(screen.getByTestId("active-tab").textContent).toBe("/admin/products:list");
    expect(screen.getByTestId("closing-tabs").textContent).toContain("edit:12");
    expect(screen.getByTestId("queue-status").textContent).toBe("processing");
    expect(screen.getByTestId("notification-open").textContent).toBe("true");
  });
});
