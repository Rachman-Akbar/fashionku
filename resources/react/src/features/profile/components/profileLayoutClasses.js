export const profileLayout = {
  page: "flex h-full min-w-0 max-w-full flex-1 overflow-hidden bg-white",
  rail: "hidden h-full min-h-0 w-16 shrink-0 flex-col items-center justify-between border-r border-[#e5e7eb] bg-white py-1 md:flex",
  mobileNav: "fixed inset-x-0 bottom-0 z-50 flex h-16 items-center justify-around border-t border-[#e5e7eb] bg-white px-2 md:hidden",
  sidebar:
    "flex h-full w-full shrink-0 flex-col border-r border-[#e5e7eb] bg-white sm:w-[320px] lg:w-[360px]",
  sidebarHeader:
    "flex h-10 shrink-0 items-center justify-between border-b border-[#e5e7eb] px-2",
  sidebarTitle: "text-xl font-bold leading-none text-slate-950",
  sidebarSearch: "shrink-0 border-b border-[#e5e7eb] px-2 py-1",
  filterRow:
    "flex h-9 shrink-0 items-center gap-0.5 overflow-x-auto border-b border-[#e5e7eb] px-2 text-xs",
  listScroll: "min-h-0 flex-1 overflow-y-auto",
  listItem:
    "grid min-h-[56px] w-full grid-cols-[auto_minmax(0,1fr)_auto] items-start gap-2 px-2 py-1.5 text-left transition",
  listDivider: "col-span-3 mt-1.5 border-[#e5e7eb]",
  chatPanel: "flex h-full min-w-0 max-w-full flex-1 flex-col overflow-hidden bg-[#efeae2]",
  chatHeader:
    "flex h-12 shrink-0 items-center justify-between border-b border-[#e5e7eb] bg-white px-2 shadow-sm",
  chatBody: "relative min-h-0 min-w-0 flex-1 overflow-y-auto overflow-x-hidden px-2 py-2 md:px-4",
  chatFooter:
    "flex h-12 shrink-0 items-center gap-2 border-t border-[#e5e7eb] bg-white px-2",
  contentShell: "h-full min-w-0 max-w-full flex-1 overflow-y-auto overflow-x-hidden bg-white",
  contentInner: "mx-auto w-full min-w-0 max-w-[1200px] px-4 py-4 sm:px-6 sm:py-5",
  contentHeader:
    "mb-6 flex min-h-0 flex-col justify-end gap-2 sm:flex-row sm:items-end sm:justify-between",
  contentTitle: "text-3xl font-light leading-tight text-slate-950",
  contentEyebrow:
    "text-xs font-semibold uppercase tracking-[0.18em] text-[var(--color-primary)]",
  contentDesc: "max-w-2xl text-sm leading-6 text-slate-500",
  divider: "border-[#e5e7eb]",
  searchBox:
    "flex h-11 items-center rounded-lg bg-white px-3 text-slate-400 ring-1 ring-[#e5e7eb] focus-within:ring-[var(--color-primary)]",
  primaryButton:
    "inline-flex h-10 items-center justify-center gap-2 rounded-full bg-[var(--color-primary)] px-5 text-sm font-semibold text-white transition hover:bg-[var(--color-primary-hover)]",
  secondaryButton:
    "inline-flex h-10 items-center justify-center gap-2 rounded-full border border-[#e5e7eb] px-5 text-sm font-semibold text-slate-600 transition hover:border-[var(--color-primary)] hover:text-[var(--color-primary)]",
};
