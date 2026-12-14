import { useDeferredValue, useEffect, useMemo, useState, useCallback } from "react";
import { EntityToolbar } from "@/shared/components/crud/EntityToolbar";
import { ListPageFrame } from "@/shared/components/crud/ListPageFrame";
import { FormActionDock, FormEditorFooter, FormEditorLayout } from "@/shared/components/crud";
import { FormPageLayout } from "@/shared/components/crud/FormPageLayout";
import { AsyncState } from "@/shared/components/feedback/AsyncState";
import { useDatabaseTableColumns, useTableSelection, useViewMode } from "@/shared/hooks";
import { useColumnFilterState } from "@/shared/hooks";
import { buildColumnFilterConfig } from "@/shared/utils/columnFilters";
import { ColumnFilterHeader } from "@/shared/components/crud/ColumnFilterHeader";
import { formatTableValue, resolveTableValue } from "@/shared/utils/tableData";
import { useEntityEditor, useRefreshOnListActivation } from "@/shared/hooks";
import { InlineActiveSwitch } from "@/shared/components/form/InlineActiveSwitch";
import { useActiveToggle } from "@/shared/hooks/useActiveToggle";
import { cn } from "@/shared/utils/utils";
import { InteractiveColGroup } from "@/shared/components/table/InteractiveTableHeader";
import { TableSelectionCell, TableSelectionHeader } from "@/shared/components/crud/TableSelectionCell";
import { useTableColumnLayout } from "@/shared/hooks/useTableColumnLayout";
import { useHorizontalScroll } from "@/shared/hooks/useHorizontalScroll";
import { TopScrollbar } from "@/shared/components/table/TopScrollbar";
import { RecordCardGrid } from "@/shared/components/ui/RecordCardGrid";
import { ImageFilePicker } from "@/shared/components/form/ImageFilePicker";
import { useUsersPage, useCreateUser, useUpdateUser, useDeleteUser } from "@/features/admin/users/services/usersService";
import { AdminUserEditor } from "@/features/admin/users/components/AdminUserEditor";
import { ROLE_NAMES, formatUserDate, roleBadgeClass, roleLabel } from "@/features/admin/users/userRoles";
import { useListTotalCount } from "@/shared/hooks/useListTotalCount";
import { toastError, toastErrorLocal, toastSuccessLocal } from "@/shared/utils/userFeedback";
import { confirmDelete } from "@/shared/utils/sweetAlert";
import { resolveMediaUrl } from "@/core/utils/mediaUrl";
import { SearchableSelect } from "@/shared/components/form/SearchableSelect";
import { ExcelActionButtons } from "@/shared/excel";
import { useAdminActionTrackerContext } from "@/features/admin/notification/AdminActionTrackerContext";

/**
 * Unified upsert editor for creating and editing users.
 * Mirrors the page-based editor pattern used by product pages (presentation="page")
 * so create and edit share identical layout, field styling, and action dock.
 */
export default function AdminUsersPage() {
  const [viewMode, setViewMode] = useViewMode("admin-users");
  const [query, setQuery] = useState("");
  const activeToggle = useActiveToggle({
    mutate: (user, nextActive) => updateMutation.mutateAsync({
      id: user.id,
      values: {
        ...user.raw,
        is_active: nextActive,
      },
    }),
    errorMessage: () => "Status pengguna gagal diubah. Periksa kembali data lalu coba lagi.",
    activeOf: (user) => user?.status === "Aktif",
    labelOf: (user) => user?.name || user?.email || `#${user?.id}`,
    onSettled: () => usersQuery.refetch(),
  });
  const editor = useEntityEditor({ getEditLabel: (row) => row.name || row.email || "Pengguna" });
  const editUser = editor.entity;
  const deferredQuery = useDeferredValue(query.trim());
  const usersQuery = useUsersPage({ ...(deferredQuery ? { search: deferredQuery } : {}), per_page: 100 });
  const createMutation = useCreateUser();
  const updateMutation = useUpdateUser();
  const deleteMutation = useDeleteUser();
  const actionTracker = useAdminActionTrackerContext();
  useRefreshOnListActivation({ isListActive: editor.isListActive, listRevision: editor.listRevision, refetch: usersQuery.refetch });
  const rows = usersQuery.data?.rows || [];
  const total = useListTotalCount(usersQuery.data?.meta || {}, { label: "Pengguna", fallbackTotal: rows.length });
  const curatedColumns = useMemo(
    () => [
      { key: "name", label: "Nama", filterable: true },
      { key: "email", label: "Email", filterable: true },
      { key: "role", label: "Role", filterable: true },
      { key: "status", label: "Status", filterable: true },
      { key: "createdAt", label: "Daftar", filterable: true },
      { key: "avatar", label: "Avatar", filterable: true },
    ],
    [],
  );
  const { columnVisibility, visibleColumns } = useDatabaseTableColumns(curatedColumns, rows, {
    storageKey: "admin-users",
    omit: ["status"],
    labels: {
      is_active: "Aktif",
      firebase_uid: "Firebase UID",
      has_set_password: "Sudah Atur Password",
      deleted_at: "Dihapus",
      created_by_user: "Dibuat Oleh",
      updated_by_user: "Diubah Oleh",
      created_at: "Dibuat",
      updated_at: "Diubah",
    },
  });

  const userFilterValue = useCallback((row, key) => {
    const columnKey = String(key);
    if (columnKey.startsWith("raw:")) return row?.raw?.[columnKey.slice(4)];
    if (columnKey === "name") return row.name;
    if (columnKey === "email") return row.email;
    if (columnKey === "role") return roleLabel(row.role);
    if (columnKey === "status") return row.isActive ? "Aktif" : "Nonaktif";
    if (columnKey === "createdAt") return formatUserDate(row.createdAt);
    if (columnKey === "avatar") return row.avatar || row.raw?.avatar || "";
    return resolveTableValue(row, columnKey);
  }, []);
  const filterConfig = useMemo(
    () => buildColumnFilterConfig(columnVisibility.allColumns, rows, userFilterValue),
    [columnVisibility.allColumns, rows, userFilterValue],
  );
  const filterTypes = useMemo(() => ({
    ...filterConfig.types,
    name: "text",
    email: "text",
    role: "select",
    status: "select",
    createdAt: "text",
    avatar: "text",
  }), [filterConfig.types]);
  const filterOptions = useMemo(() => ({
    ...filterConfig.options,
    role: ROLE_NAMES.map((role) => ({ value: roleLabel(role), label: roleLabel(role) })),
    status: [{ value: "Aktif", label: "Aktif" }, { value: "Nonaktif", label: "Nonaktif" }],
  }), [filterConfig.options]);
  const filterState = useColumnFilterState({ rows, getValue: userFilterValue, filterTypes });
  const filteredRows = filterState.rows;
  const { onFilterStateChange: reportFilterState } = total;
  useEffect(() => {
    reportFilterState({
      activeCount: Object.keys(filterState.columnFilters).length,
      filteredCount: filteredRows.length,
      loadedCount: rows.length,
    });
  }, [filterState.columnFilters, filteredRows.length, reportFilterState, rows.length]);
  const selection = useTableSelection(filteredRows);

  const tableLayout = useTableColumnLayout({
    storageKey: "admin-users-table",
    columns: visibleColumns.map((column) => ({ ...column, width: column.key === "name" ? 260 : 170 })),
    preferredOrder: columnVisibility.visibleKeys,
    onOrderChange: columnVisibility.syncVisibleOrder,
  });
  const hScroll = useHorizontalScroll();

  const handleSave = (form) => {
    if (!form.name.trim() || !form.email.trim()) {
      toastError("Pengguna", "Nama dan email wajib diisi.");
      return;
    }
    const isBuyerUser = form.role === "buyer";
    const payload = {
      name: form.name,
      email: form.email,
      role: form.role,
      is_active: form.is_active,
      avatar: form.avatar || null,
      ...(isBuyerUser && {
        // Plotting pelanggan: kirim id baris pelanggan yang dipilih lewat
        // dropdown. Bila pelanggan dipilih, kode tidak dikirim karena kode
        // milik pelanggan pilihan yang dipakai (hindari bentrok unique code).
        customer_id: form.customer_id || null,
        kode_pelanggan: form.customer_id ? null : (form.kode_pelanggan || null),
        catatan_pelanggan: form.catatan_pelanggan || null,
      }),
    };
    const actionId = actionTracker.startAction({
      title: editUser ? "Perbarui Pengguna" : "Tambah Pengguna",
      message: "Sedang menyimpan data pengguna...",
      module: "users",
      loadingTitle: "Menyimpan...",
      loadingMessage: editUser ? "Perbarui pengguna..." : "Tambah pengguna...",
      url: "/admin/users",
      onStart: () => editor.completeSave(),
    });

    if (editUser) {
      updateMutation.mutate({ id: editUser.id, values: payload }, {
        onSuccess: () => {
          toastSuccessLocal("Sukses", "Pengguna berhasil diperbarui.");
          actionTracker.completeAction(actionId, { success: true, message: "Pengguna berhasil diperbarui.", toastTitle: "Sukses", toastMessage: "Pengguna berhasil diperbarui.", autoClosePanel: false });
          editor.completeSave();
        },
        onError: (error) => {
          const msg = error?.response?.data?.message || "Gagal memperbarui pengguna.";
          toastErrorLocal("Gagal", msg);
          actionTracker.failAction(actionId, msg, { retryLabel: "Coba Lagi", onRetry: () => handleSave(form), detailLabel: "Lihat Data", onDetail: () => editor.edit(editor.entity) });
        },
      });
    } else {
      createMutation.mutate(payload, {
        onSuccess: () => {
          toastSuccessLocal("Sukses", "Pengguna berhasil ditambahkan.");
          actionTracker.completeAction(actionId, { success: true, message: "Pengguna berhasil ditambahkan.", toastTitle: "Sukses", toastMessage: "Pengguna berhasil ditambahkan.", autoClosePanel: false });
          editor.completeSave();
        },
        onError: (error) => {
          const msg = error?.response?.data?.message || "Gagal menambahkan pengguna.";
          toastErrorLocal("Gagal", msg);
          actionTracker.failAction(actionId, msg, { retryLabel: "Coba Lagi", onRetry: () => handleSave(form), detailLabel: "Lihat Data", onDetail: () => editor.create() });
        },
      });
    }
  };

  const handleActivate = async (user, nextActive) => {
    const actionId = actionTracker.startAction({
      title: "Ubah Status Pengguna",
      message: `Sedang mengubah status ${user.name}...`,
      module: "users",
      loadingTitle: "Mengubah status...",
      loadingMessage: `Mengubah status ${user.name}...`,
      url: "/admin/users",
    });

    try {
      await updateMutation.mutateAsync({
        id: user.id,
        values: { ...user.raw, is_active: nextActive },
      });
      toastSuccessLocal("Sukses", "Status berhasil diubah.");
      actionTracker.completeAction(actionId, { success: true, message: "Status pengguna berhasil diubah.", toastTitle: "Sukses", toastMessage: "Status berhasil diubah.", autoClosePanel: false });
      usersQuery.refetch();
    } catch (error) {
      const msg = error?.response?.data?.message || "Gagal mengubah status pengguna.";
      toastErrorLocal("Gagal", msg);
      actionTracker.failAction(actionId, msg, { retryLabel: "Coba Lagi", onRetry: () => handleActivate(user, nextActive), detailLabel: "Lihat Data", onDetail: () => editor.edit(user) });
    }
  };

  const userCard = {
    title: (user) => user.name,
    subtitle: (user) => user.email,
    badges: [
      (user) => (
        <span className={`inline-flex items-center rounded-full px-2 py-0.5 text-[10px] font-bold ${roleBadgeClass(user.role)}`}>
          {roleLabel(user.role)}
        </span>
      ),
      (user) => (
        <span className={`inline-flex items-center rounded-full px-2 py-0.5 text-[10px] font-bold ${user.status === "Aktif" ? "bg-emerald-50 text-emerald-700" : "bg-slate-50 text-slate-600"}`}>
          {user.status}
        </span>
      ),
    ],
    fields: [
      { label: "Avatar", render: (user) => user.avatar ? <img src={resolveMediaUrl(user.avatar)} alt="" className="h-12 w-12 rounded-full object-cover ring-1 ring-slate-200" /> : <span className="text-slate-400 text-xs">—</span> },
      { label: "Terdaftar", render: (user) => formatUserDate(user.createdAt) },
    ],
    footer: () => <span className="text-[11px] font-bold text-emerald-700">Klik untuk buka detail</span>,
  };

  const remove = async (target) => {
    if (!target) return;
    const confirmed = await confirmDelete({
      title: "Hapus Pengguna",
      text: `Pengguna "${target.name}" akan dihapus dari platform.`,
    });
    if (!confirmed.isConfirmed) return;

    const actionId = actionTracker.startAction({
      title: "Hapus Pengguna",
      message: `Sedang menghapus ${target.name}...`,
      module: "users",
      loadingTitle: "Menghapus...",
      loadingMessage: `Menghapus ${target.name}...`,
      url: "/admin/users",
      onStart: () => {
        if (editor.entity && String(editor.entity.id) === String(target.id)) editor.close({ force: true });
      },
    });

    try {
      await deleteMutation.mutateAsync(target.id);
      toastSuccessLocal("Sukses", "Pengguna berhasil dihapus.");
      actionTracker.completeAction(actionId, { success: true, message: "Pengguna berhasil dihapus.", toastTitle: "Sukses", toastMessage: "Pengguna berhasil dihapus.", autoClosePanel: false });
      if (editor.entity && String(editor.entity.id) === String(target.id)) editor.close({ force: true });
      usersQuery.refetch();
    } catch (error) {
      const msg = error?.response?.data?.message || "Gagal menghapus pengguna.";
      toastErrorLocal("Gagal", msg);
      actionTracker.failAction(actionId, msg, { retryLabel: "Coba Lagi", onRetry: () => remove(target), detailLabel: "Lihat Data", onDetail: () => editor.edit(editor.entity) });
    }
  };

  return (
    <>
      {editor.isListActive ? (
        <ListPageFrame
          toolbar={(
            <EntityToolbar
              query={query}
              onQueryChange={setQuery}
              onCreate={() => editor.create()}
              onRefresh={() => usersQuery.refetch()}
              refreshing={usersQuery.isFetching}
              createLabel="Pengguna"
              placeholder="Cari nama atau email pengguna"
              totalCount={total.totalCount}
              totalLabel={total.totalLabel}
              totalTitle={total.totalTitle}
              selectionEnabled={selection.enabled}
              selectedCount={selection.selectedCount}
              onToggleSelection={selection.toggleEnabled}
              bulkActions={[]}
              columns={columnVisibility.allColumns}
              visibleColumns={columnVisibility.visibleKeys}
              onToggleColumn={columnVisibility.toggleColumn}
              onMoveColumn={columnVisibility.moveColumn}
              onShowAllColumns={columnVisibility.showAll}
              onResetColumns={columnVisibility.reset}
              onApplyDefaultColumns={columnVisibility.applyAsDefault}
              viewMode={viewMode}
              onChangeViewMode={setViewMode}
              extraActions={
                <ExcelActionButtons
                  module="user"
                  label="Pengguna"
                  selection={selection}
                  rows={rows}
                  onRefresh={() => usersQuery.refetch()}
                  onCompleted={() => {}}
                  getRowId={(row) => row.id}
                  allowImport={true}
                  allowExport={true}
                  allowDelete={true}
                />
              }
            />
          )}
        >
          <AsyncState loading={usersQuery.isLoading} error={usersQuery.error ? String(usersQuery.error) : ""} empty={!usersQuery.isLoading && !rows.length} emptyText="Pengguna belum tersedia." />
          {!usersQuery.isLoading && !usersQuery.error && rows.length ? (
            <>
              <div className={viewMode === "grid" ? "sticky top-[var(--list-toolbar-h,0px)] z-30 bg-white [&_tbody]:hidden" : ""}>
              <TopScrollbar {...hScroll} visible={hScroll.hasOverflow} width={hScroll.metrics.scrollWidth} />
                <div ref={hScroll.scrollRef} onScroll={hScroll.handleTableScroll} className="w-full min-w-0 max-w-full overflow-x-auto overscroll-x-contain [overflow-y:clip] border border-slate-200 bg-white">
                  <table className="table-fixed text-left text-sm border-collapse" style={{ width: Math.max(tableLayout.totalWidth + (selection.enabled ? 44 : 0), 760), minWidth: "100%" }}>
                    <InteractiveColGroup columns={tableLayout.orderedColumns} getColumnStyle={tableLayout.getColumnStyle} leadingWidth={selection.enabled ? 44 : 0} trailingWidth={0} />
                    <thead className="sticky top-[var(--list-toolbar-h,0px)] z-20 bg-slate-50">
                      <tr className="bg-slate-50">
                        <TableSelectionHeader enabled={selection.enabled} checked={selection.allSelected} onToggle={selection.toggleAll} />
                        {tableLayout.orderedColumns.map((column) => (
                          <ColumnFilterHeader
                            key={column.key}
                            column={column}
                            filterType={filterTypes[column.key] || "text"}
                            filterValue={filterState.columnFilters[column.key]}
                            options={filterOptions[column.key] || []}
                            onFilterChange={(value) => filterState.changeFilter(column.key, value)}
                            headerProps={tableLayout.getHeaderProps(column.key)}
                            columnStyle={tableLayout.getColumnStyle(column.key)}
                            onResizeStart={tableLayout.startResize}
                            onResetWidth={tableLayout.resetWidth}
                            dragging={tableLayout.dragKey === column.key}
                            dropTarget={tableLayout.dropKey === column.key}
                            onClearAllFilters={filterState.resetFilters}
                            onResetSort={filterState.resetSort}
                            className="bg-slate-50 px-4 py-3 text-[11px] uppercase tracking-[0.18em] text-slate-400 shadow-[inset_0_-1px_0_0_#e2e8f0]"
                          />
                        ))}
                      </tr>
                    </thead>
                    <tbody>
                      {filteredRows.map((user) => (
                        <tr key={user.id} onClick={selection.enabled ? () => selection.toggleRow(user.id) : () => editor.edit(user)} className={cn("cursor-pointer border-b border-slate-100 hover:bg-slate-50 group", !activeToggle.isActive(user) && "bg-slate-50 text-slate-400 [&_td]:opacity-70")}>
                          <TableSelectionCell enabled={selection.enabled} checked={selection.selectedIds.has(String(user.id))} onToggle={() => selection.toggleRow(user.id)} />
                          {tableLayout.orderedColumns.map((column) => {
                            const value = resolveTableValue(user, column.key);
                            return (
                              <td key={column.key} className="px-4 py-3 text-slate-700">
                                {column.key === "role" ? (
                                  <span className={`inline-flex items-center rounded-full px-2 py-0.5 text-[10px] font-bold ${roleBadgeClass(user.role)}`}>
                                    {roleLabel(user.role)}
                                  </span>
                                ) : column.key === "status" ? (
                                  <span onClick={(event) => event.stopPropagation()} className="inline-flex items-center gap-2">
                                    <InlineActiveSwitch
                                      checked={activeToggle.isActive(user)}
                                      pending={updateMutation.isPending && updateMutation.variables?.id === user.id}
                                      activeLabel="Aktif"
                                      inactiveLabel="Nonaktif"
                                      compact
                                      onChange={(next) => handleActivate(user, next)}
                                    />
                                  </span>
                                ) : column.key === "createdAt" ? (
                                  formatUserDate(value)
                                ) : column.key === "avatar" ? (
                                  value ? <img src={resolveMediaUrl(value)} alt="" className="h-8 w-8 rounded-full object-cover ring-1 ring-slate-200" /> : <span className="text-slate-400 text-xs">—</span>
                                ) : (
                                  formatTableValue(value)
                                )}
                              </td>
                            );
                          })}
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              </div>
              {viewMode === "grid" ? (
                <RecordCardGrid
                  rows={filteredRows}
                  columns={visibleColumns}
                  card={userCard}
                  onRowClick={(user) => editor.edit(user)}
                  rowKey={(user) => user.id}
                  emptyText="Pengguna belum tersedia."
                  selectionEnabled={selection.enabled}
                  selectedIds={selection.selectedIds}
                  onToggleRow={(id) => selection.toggleRow(id)}
                />
              ) : null}
            </>
          ) : null}
        </ListPageFrame>
      ) : null}

      <AdminUserEditor
        key={editor.activeTab?.id || "users-editor"}
        open={editor.open}
        user={editor.entity}
        onClose={editor.close}
        onSave={handleSave}
        onDelete={editor.entity ? () => remove(editor.entity) : undefined}
        saving={updateMutation.isPending || createMutation.isPending}
      />
    </>
  );
}
