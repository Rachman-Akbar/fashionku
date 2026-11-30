export const ROLE_NAMES = ["buyer", "admin"];

export function roleLabel(role) {
  if (role === "admin") return "Administrator";
  return "Pembeli";
}

export const ROLE_OPTIONS = ROLE_NAMES.map((role) => ({ value: role, label: roleLabel(role) }));

export function roleBadgeClass(role) {
  if (role === "admin") return "bg-amber-50 text-amber-700";
  return "bg-slate-100 text-slate-600";
}

export function isBuyer(role) {
  return role === "buyer";
}

export function formatUserDate(value) {
  if (!value) return "-";
  try {
    return new Date(value).toLocaleDateString("id-ID", { day: "2-digit", month: "2-digit", year: "numeric" });
  } catch {
    return "-";
  }
}
