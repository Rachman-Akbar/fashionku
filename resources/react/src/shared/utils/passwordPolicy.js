/**
 * Kebijakan password aplikasi (sama dengan backend PasswordPolicy).
 *
 * Password wajib: minimal 8 karakter, kombinasi huruf besar, huruf kecil,
 * angka, dan simbol.
 */

export const PASSWORD_MIN_LENGTH = 8;

export const PASSWORD_HINT =
  "Minimal 8 karakter, wajib kombinasi huruf besar, huruf kecil, angka, dan simbol.";

export const PASSWORD_RULES = [
  {
    key: "length",
    label: `Minimal ${PASSWORD_MIN_LENGTH} karakter`,
    test: (value) => value.length >= PASSWORD_MIN_LENGTH,
  },
  {
    key: "uppercase",
    label: "Huruf besar (A-Z)",
    test: (value) => /[A-Z]/.test(value),
  },
  {
    key: "lowercase",
    label: "Huruf kecil (a-z)",
    test: (value) => /[a-z]/.test(value),
  },
  {
    key: "number",
    label: "Angka (0-9)",
    test: (value) => /[0-9]/.test(value),
  },
  {
    key: "symbol",
    label: "Simbol (! @ # $ % …)",
    test: (value) => /[^A-Za-z0-9]/.test(value),
  },
];

/**
 * @returns {{ valid: boolean, failed: Array<{key: string, label: string}> }}
 */
export function checkPassword(value) {
  const password = String(value ?? "");
  const failed = PASSWORD_RULES.filter((rule) => !rule.test(password));

  return { valid: failed.length === 0, failed };
}

export function isPasswordValid(value) {
  return checkPassword(value).valid;
}

/**
 * Pesan error siap tampil, atau null bila password sudah memenuhi kebijakan.
 */
export function getPasswordError(value, { label = "Password" } = {}) {
  const { valid, failed } = checkPassword(value);

  if (valid) {
    return null;
  }

  if (failed.some((rule) => rule.key === "length")) {
    return `${label} minimal ${PASSWORD_MIN_LENGTH} karakter.`;
  }

  const missing = failed
    .map((rule) => rule.label.replace(/\s*\(.*\)$/, "").toLowerCase())
    .join(", ");

  return `${label} wajib mengandung ${missing}.`;
}
