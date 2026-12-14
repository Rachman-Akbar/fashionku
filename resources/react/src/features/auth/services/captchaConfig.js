import { apiClient } from "@/core/utils/apiClient";

/**
 * Konfigurasi CAPTCHA.
 *
 * Site key dibaca dari environment frontend (Vite: VITE_TURNSTILE_SITE_KEY)
 * dan dari endpoint backend publik `/auth/captcha-config`. Endpoint backend
 * dipakai agar frontend & backend tidak pernah berbeda status (mis. backend
 * mengaktifkan Turnstile tetapi build frontend belum punya env-nya).
 *
 * Site key adalah kunci publik; secret key tidak pernah dikirim ke browser.
 */

const CONFIG_PATH = "/api/v1/identity/auth/captcha-config";
const CACHE_TTL_MS = 5 * 60 * 1000;

let cachedConfig = null;
let cachedAt = 0;
let pendingRequest = null;

export function envCaptchaSiteKey() {
  const key = import.meta.env?.VITE_TURNSTILE_SITE_KEY;

  return typeof key === "string" ? key.trim() : "";
}

export function envCaptchaEnabled() {
  return envCaptchaSiteKey() !== "";
}

function normalizeConfig(data) {
  const payload = data?.data ?? data ?? {};

  return {
    enabled: Boolean(payload.enabled),
    siteKey: String(payload.site_key || "").trim(),
    testMode: Boolean(payload.test_mode),
    // Login admin tidak memakai CAPTCHA bila backend mengizinkan.
    skipForAdmin: payload.skip_for_admin !== false,
    actions: payload.actions && typeof payload.actions === "object" ? payload.actions : {},
  };
}

export async function fetchCaptchaConfig() {
  const now = Date.now();

  if (cachedConfig && now - cachedAt < CACHE_TTL_MS) {
    return cachedConfig;
  }

  if (pendingRequest) {
    return pendingRequest;
  }

  pendingRequest = apiClient
    .get(CONFIG_PATH, { timeout: 8000 })
    .then((response) => {
      cachedConfig = normalizeConfig(response?.data);
      cachedAt = Date.now();

      return cachedConfig;
    })
    .catch(() => {
      // Jangan pernah memblokir alur login karena endpoint config gagal.
      return {
        enabled: envCaptchaEnabled(),
        siteKey: envCaptchaSiteKey(),
        testMode: false,
        skipForAdmin: true,
        actions: {},
      };
    })
    .finally(() => {
      pendingRequest = null;
    });

  return pendingRequest;
}

export function resetCaptchaConfigCache() {
  cachedConfig = null;
  cachedAt = 0;
  pendingRequest = null;
}
