import { CrudDialog, FormActionDock, FormEditorFooter, FormEditorLayout } from "@/shared/components/crud";

export function FormModal({ open, title, subtitle, header, children, onClose, onSubmit, busy, dirty = true, submitLabel = "Simpan", onDelete, deleteLabel = "Hapus", tone = "emerald", saveIcon = "save", extraActions = [], presentation = "overlay" }) {
  const disabled = Boolean(busy) || dirty === false;
  return (
    <CrudDialog presentation={presentation} open={open} title={header ? undefined : title} subtitle={header ? undefined : subtitle} onClose={onClose}>
      <form onSubmit={onSubmit}>
        {header ? <div className="sticky top-0 z-30">{header}</div> : null}
        <FormEditorLayout
          actions={<FormActionDock tone={tone} save={{ icon: saveIcon, label: submitLabel }} disabled={disabled} onDelete={onDelete} deleteLabel={deleteLabel} extraActions={extraActions} />}
        >
          <div className="grid gap-4">{children}</div>
        </FormEditorLayout>
        <FormEditorFooter onCancel={onClose} submitLabel={submitLabel} submitIcon={saveIcon} disabled={disabled} tone={tone} onDelete={onDelete} deleteLabel={deleteLabel} />
      </form>
    </CrudDialog>
  );
}

export function Field({ label, children, hint, required = false, error = "", className = "" }) {
  return (
    <label className={`grid min-w-0 gap-1.5 text-sm font-bold text-slate-700 ${className}`}>
      <span>{label}{required ? <span className="ml-1 text-red-500">*</span> : null}</span>
      {children}
      {error ? <span className="text-xs font-semibold text-red-600">{error}</span> : hint ? <span className="text-xs font-normal text-slate-500">{hint}</span> : null}
    </label>
  );
}
