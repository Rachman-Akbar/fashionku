import {
  apiClient,
  BASE_SESSION_KEY,
  BASE_TOKEN_KEY,
  WINDOW_SESSION_KEY,
  WINDOW_TOKEN_KEY,
} from "@/core/utils/apiClient";
import { emailVerificationEngine } from "@/core/engine/engine";
import { hasFirebaseConfig, getFirebase } from "./firebaseClient";

const DEFAULT_DEVICE_NAME = "marketplace-web";
const IDENTITY_API_PREFIX = "/api/v1/identity";
const AUTH_PREFIX = "/auth";

let firebaseBackendLoginPromise = null;
let firebaseBackendLoginUid = null;
let currentUserPromise = null;
let currentUserPromiseToken = "";
let googleRedirectPromise = null;

function trimSlash(value = "") {
  return String(value).replace(/^\/+|\/+$/g, "");
}

function makePath(...parts) {
  return parts
    .filter((item) => item !== undefined && item !== null && String(item).trim() !== "")
    .map((item) => trimSlash(item))
    .filter(Boolean)
    .join("/");
}

function getAuthPath(path) {
  return `/${makePath(IDENTITY_API_PREFIX, AUTH_PREFIX, path)}`;
}

export const authApi = apiClient;

function parseJson(value, fallback = null) {
  try {
    return value ? JSON.parse(value) : fallback;
  } catch {
    return fallback;
  }
}

function getFirstValue(...values) {
  return values.find((value) => value !== undefined && value !== null && value !== "");
}

function normalizeRole(value) {
  if (typeof value === "string") {
    return value.toLowerCase().trim();
  }

  return String(value?.name || value?.role || value?.value || value?.slug || "")
    .toLowerCase()
    .trim();
}

function normalizeRoles(value) {
  if (!Array.isArray(value)) {
    return [];
  }

  return [...new Set(value.map(normalizeRole).filter(Boolean))];
}

function getInitial(name = "") {
  const source = String(name || "User").trim();
  return source.slice(0, 1).toUpperCase() || "U";
}

function resolveDeviceName(value, role = "buyer") {
  const deviceName = String(value || "").trim();
  return deviceName || `${DEFAULT_DEVICE_NAME}-${role}`;
}

function getSource(payload = {}) {
  return payload?.data?.data ?? payload?.data ?? payload ?? {};
}

function readBaseSession() {
  if (typeof window === "undefined") {
    return null;
  }

  const session = parseJson(localStorage.getItem(BASE_SESSION_KEY));
  const token = localStorage.getItem(BASE_TOKEN_KEY) || session?.token || "";

  if (!session && !token) {
    return null;
  }

  return {
    ...(session || {}),
    token,
    storageScope: "base",
  };
}

function readWindowSession() {
  if (typeof window === "undefined") {
    return null;
  }

  const session = parseJson(sessionStorage.getItem(WINDOW_SESSION_KEY));
  const token = sessionStorage.getItem(WINDOW_TOKEN_KEY) || session?.token || "";

  if (!session && !token) {
    return null;
  }

  return {
    ...(session || {}),
    token,
    storageScope: "window",
  };
}

export function normalizeAuthPayload(payload = {}, fallbackSession = null) {
  const source = getSource(payload);
  const nestedSource = source?.data && typeof source.data === "object" ? source.data : null;
  const userSource = source?.user || nestedSource?.user || nestedSource || source || {};
  const fallbackUser = fallbackSession?.user || {};
  const roles = normalizeRoles(
    source?.roles ||
      nestedSource?.roles ||
      userSource?.roles ||
      fallbackSession?.roles ||
      fallbackUser?.roles ||
      []
  );
  const requestedActiveRole = getFirstValue(
    source?.active_role,
    source?.activeRole,
    nestedSource?.active_role,
    nestedSource?.activeRole,
    userSource?.active_role,
    userSource?.activeRole,
    userSource?.role,
    fallbackSession?.activeRole,
    fallbackSession?.active_role,
    fallbackUser?.role,
    roles[0],
    "buyer"
  );
  const activeRole = normalizeRole(requestedActiveRole) || "buyer";
  const token = getFirstValue(
    source?.access_token,
    source?.api_token,
    source?.token,
    nestedSource?.access_token,
    nestedSource?.api_token,
    nestedSource?.token,
    payload?.access_token,
    payload?.api_token,
    payload?.token,
    fallbackSession?.token
  );
  const name = getFirstValue(
    userSource?.name,
    userSource?.displayName,
    source?.name,
    fallbackUser?.name,
    "User"
  );
  const email = getFirstValue(
    userSource?.email,
    source?.email,
    fallbackUser?.email,
    ""
  );
  const avatar = getFirstValue(
    userSource?.avatar,
    userSource?.photoURL,
    userSource?.picture,
    source?.avatar,
    source?.picture,
    fallbackUser?.avatar,
    fallbackUser?.photoURL,
    fallbackUser?.picture
  );
  const id = getFirstValue(
    userSource?.id,
    userSource?.uid,
    userSource?.firebase_uid,
    source?.id,
    source?.uid,
    fallbackUser?.id,
    fallbackUser?.uid
  );
  const firebaseUid = getFirstValue(
    userSource?.firebase_uid,
    userSource?.firebaseUid,
    source?.firebase_uid,
    source?.firebaseUid,
    fallbackUser?.firebase_uid,
    fallbackUser?.firebaseUid
  );
  const hasPassword =
    userSource?.has_password !== undefined
      ? Boolean(userSource.has_password)
      : source?.has_password !== undefined
        ? Boolean(source.has_password)
        : Boolean(fallbackUser?.has_password);
  const isEmailVerified =
    userSource?.is_email_verified !== undefined
      ? Boolean(userSource.is_email_verified)
      : source?.is_email_verified !== undefined
        ? Boolean(source.is_email_verified)
        : Boolean(fallbackUser?.is_email_verified);

  return {
    ...(fallbackSession || {}),
    token: token || "",
    tokenType: source?.token_type || fallbackSession?.tokenType || "Bearer",
    user: {
      ...fallbackUser,
      ...userSource,
      id: id ? String(id) : "",
      firebase_uid: firebaseUid ? String(firebaseUid) : null,
      name,
      email,
      avatar: avatar || getInitial(name),
      role: activeRole,
      roles,
      has_password: hasPassword,
      is_email_verified: isEmailVerified,
    },
    roles,
    activeRole,
    storageScope: fallbackSession?.storageScope || "base",
  };
}

function normalizeFirebaseAuthError(error) {
  const code = String(error?.code || "");
  const messages = {
    "auth/popup-closed-by-user": "Popup login Google ditutup. Silakan coba lagi.",
    "auth/cancelled-popup-request": "Permintaan login Google dibatalkan. Silakan coba lagi.",
    "auth/popup-blocked": "Popup login Google diblokir browser. Izinkan popup lalu coba lagi.",
    "auth/unauthorized-domain": "Domain aplikasi belum diizinkan di Firebase Authentication (Authorized domains).",
    "auth/operation-not-allowed": "Login Google belum diaktifkan di Firebase Authentication.",
    "auth/invalid-api-key": "Konfigurasi Firebase (API key) tidak valid.",
    "auth/network-request-failed": "Gagal terhubung ke Firebase. Periksa koneksi internet Anda.",
    "auth/too-many-requests": "Terlalu banyak percobaan. Coba lagi beberapa saat.",
    "auth/user-disabled": "Akun Google ini dinonaktifkan.",
    "auth/account-exists-with-different-credential": "Email ini sudah terdaftar dengan metode login lain.",
  };
  if (messages[code]) return new Error(messages[code]);
  if (typeof error?.message === "string" && error.message.trim()) {
    return new Error(error.message.replace(/^Firebase:\s*/i, ""));
  }
  return new Error("Login Google gagal. Silakan coba lagi.");
}

export function getApiErrorMessage(error, fallback = "Terjadi kesalahan. Silakan coba lagi.") {
  const responseData = error?.response?.data;

  if (typeof responseData?.message === "string" && responseData.message.trim()) {
    return responseData.message;
  }

  if (responseData?.errors && typeof responseData.errors === "object") {
    const firstError = Object.values(responseData.errors).flat().find(Boolean);

    if (firstError) {
      return String(firstError);
    }
  }

  if (String(error?.code || "").startsWith("auth/")) {
    return normalizeFirebaseAuthError(error).message;
  }

  if (typeof error?.message === "string" && error.message.trim()) {
    return error.message;
  }

  return fallback;
}

export function getCurrentSessionScope() {
  return readWindowSession()?.token ? "window" : "base";
}

export function readStoredToken() {
  return readStoredSession()?.token || "";
}

export function readStoredSession() {
  const baseSession = readBaseSession();
  const windowSession = readWindowSession();

  if (windowSession?.token) {
    return {
      ...(baseSession || {}),
      ...windowSession,
      user: {
        ...(baseSession?.user || {}),
        ...(windowSession.user || {}),
      },
      token: windowSession.token,
      storageScope: "window",
    };
  }

  if (baseSession?.token) {
    return baseSession;
  }

  return null;
}

export function persistSession(session, options = {}) {
  if (typeof window === "undefined") {
    return session;
  }

  const scope = options.scope || session?.storageScope || "base";
  const token = String(session?.token || "").trim();

  if (!token) {
    throw new Error("Backend tidak mengembalikan token Sanctum.");
  }

  const nextSession = {
    ...session,
    token,
    storageScope: scope,
  };

  if (scope === "window") {
    sessionStorage.setItem(WINDOW_TOKEN_KEY, token);
    sessionStorage.setItem(WINDOW_SESSION_KEY, JSON.stringify(nextSession));
  } else {
    localStorage.setItem(BASE_TOKEN_KEY, token);
    localStorage.setItem(BASE_SESSION_KEY, JSON.stringify(nextSession));
    sessionStorage.removeItem(WINDOW_TOKEN_KEY);
    sessionStorage.removeItem(WINDOW_SESSION_KEY);
  }

  window.dispatchEvent(
    new CustomEvent("marketku:session-changed", {
      detail: { scope, token, session: nextSession },
    }),
  );

  return nextSession;
}

export function clearStoredSession(options = {}) {
  if (typeof window === "undefined") {
    return;
  }

  const scope = options.scope || getCurrentSessionScope();

  if (options.all || scope === "base") {
    localStorage.removeItem(BASE_TOKEN_KEY);
    localStorage.removeItem(BASE_SESSION_KEY);
    sessionStorage.removeItem(WINDOW_TOKEN_KEY);
    sessionStorage.removeItem(WINDOW_SESSION_KEY);
    return;
  }

  sessionStorage.removeItem(WINDOW_TOKEN_KEY);
  sessionStorage.removeItem(WINDOW_SESSION_KEY);
}

async function ensureFirebaseReady() {
  if (!hasFirebaseConfig()) {
    throw new Error("Konfigurasi Firebase Google Login belum lengkap.");
  }

  const { firebaseAuth } = await getFirebase();
  const { setPersistence, browserSessionPersistence } = await import("firebase/auth");
  try {
    await setPersistence(firebaseAuth, browserSessionPersistence);
  } catch {
  }
}

async function initiateFirebaseGoogleLogin(firebaseUser, options = {}) {
  const requestedRole = normalizeRole(options.role || "buyer") || "buyer";
  const storageScope = options.storageScope || "base";
  const promiseKey = `${firebaseUser.uid}:${requestedRole}:${storageScope}:init`;

  if (firebaseBackendLoginPromise && firebaseBackendLoginUid === promiseKey) {
    return firebaseBackendLoginPromise;
  }

  firebaseBackendLoginUid = promiseKey;
  firebaseBackendLoginPromise = (async () => {
    try {
      const idToken = await firebaseUser.getIdToken(true);
      const response = await authApi.post(
        getAuthPath("firebase-login"),
        {
          role: requestedRole,
          device_name: resolveDeviceName(options.deviceName, requestedRole),
        },
        {
          headers: {
            Authorization: `Bearer ${idToken}`,
          },
        }
      );
      const payload = response?.data?.data ?? response?.data ?? response;
      return {
        ...payload,
        otp_required: Boolean(payload?.otp_required),
        challenge_id: payload?.challenge_id || payload?.challengeId || "",
        email: payload?.email || firebaseUser.email || "",
      };
    } finally {
      firebaseBackendLoginPromise = null;
      firebaseBackendLoginUid = null;
    }
  })();

  return firebaseBackendLoginPromise;
}

export async function loginWithPassword(payload) {
  const email = String(payload?.email || "").trim();
  const password = String(payload?.password || "");
  const role = normalizeRole(payload?.role || payload?.intended_role || "buyer") || "buyer";
  const storageScope = payload?.storageScope || payload?.storage_scope || "base";

  if (!email || !password) {
    throw new Error("Email dan password wajib diisi.");
  }

  const response = await authApi.post(getAuthPath("password-login"), {
    email,
    password,
    role,
    device_name: resolveDeviceName(payload?.deviceName || payload?.device_name, role),
    captcha_token: payload?.captcha_token || payload?.captchaToken || undefined,
  });
  const data = response?.data?.data ?? response?.data ?? response;

  if (data?.otp_required) {
    return {
      otp_required: true,
      challenge_id: data.challenge_id || data.challengeId,
      email: data.email || email,
      expires_in_minutes: data.expires_in_minutes,
      purpose: data.purpose || "login",
      storageScope,
    };
  }

  const normalized = normalizeAuthPayload(response.data, { storageScope });
  return persistSession(normalized, { scope: storageScope });
}

export async function verifyPasswordLoginOtp(payload) {
  const response = await authApi.post(getAuthPath("password-login/verify"), {
    challenge_id: payload?.challenge_id || payload?.challengeId,
    code: String(payload?.code || "").trim(),
    device_name: payload?.deviceName || payload?.device_name,
    captcha_token: payload?.captcha_token || payload?.captchaToken,
  });
  const storageScope = payload?.storageScope || "base";
  const normalized = normalizeAuthPayload(response.data, { storageScope });
  return persistSession(normalized, { scope: storageScope });
}

export async function resendPasswordLoginOtp(payload) {
  const response = await authApi.post(getAuthPath("password-login/resend"), {
    challenge_id: payload?.challenge_id || payload?.challengeId,
    captcha_token: payload?.captcha_token || payload?.captchaToken || undefined,
  });
  return response?.data?.data ?? response?.data ?? response;
}

export async function registerWithPassword(payload) {
  const name = String(payload?.name || "").trim();
  const email = String(payload?.email || "").trim();
  const password = String(payload?.password || "");
  const passwordConfirmation = String(
    payload?.password_confirmation || payload?.confirm || ""
  );

  if (!name || !email || !password || !passwordConfirmation) {
    throw new Error("Semua field wajib diisi.");
  }

  if (password !== passwordConfirmation) {
    throw new Error("Konfirmasi password tidak cocok.");
  }

  const response = await authApi.post(getAuthPath("password-register"), {
    name,
    email,
    password,
    password_confirmation: passwordConfirmation,
    device_name: resolveDeviceName(payload?.deviceName, "buyer"),
  });
  const normalized = normalizeAuthPayload(response.data, {
    storageScope: "base",
  });

  return persistSession(normalized, {
    scope: "base",
  });
}

export async function registerWithOtp(payload) {
  const name = String(payload?.name || "").trim();
  const email = String(payload?.email || "").trim();
  const password = String(payload?.password || "");
  const passwordConfirmation = String(
    payload?.password_confirmation || payload?.confirm || ""
  );
  const phone = String(payload?.phone || "").trim();

  if (!name || !email || !password || !passwordConfirmation) {
    throw new Error("Semua field wajib diisi.");
  }

  if (password !== passwordConfirmation) {
    throw new Error("Konfirmasi password tidak cocok.");
  }

  const response = await authApi.post(getAuthPath("register-with-otp"), {
    name,
    email,
    password,
    password_confirmation: passwordConfirmation,
    phone: phone || undefined,
    device_name: resolveDeviceName(payload?.deviceName, "buyer"),
    captcha_token: payload?.captcha_token || payload?.captchaToken || undefined,
  });

  return response?.data?.data ?? response?.data ?? response;
}

export async function verifyRegistrationOtp(payload) {
  const response = await authApi.post(getAuthPath("verify-registration-otp"), {
    challenge_id: payload?.challenge_id || payload?.challengeId,
    code: String(payload?.code || "").trim(),
    device_name: payload?.deviceName || resolveDeviceName(payload?.deviceName, "buyer"),
    captcha_token: payload?.captcha_token || payload?.captchaToken,
  });
  const normalized = normalizeAuthPayload(response.data, {
    storageScope: "base",
  });

  return persistSession(normalized, {
    scope: "base",
  });
}

export async function resendRegistrationOtp(payload) {
  const response = await authApi.post(getAuthPath("resend-registration-otp"), {
    challenge_id: payload?.challenge_id || payload?.challengeId,
    captcha_token: payload?.captcha_token || payload?.captchaToken || undefined,
  });

  return response?.data?.data ?? response?.data ?? response;
}

export async function loginWithGoogle(options = {}) {
  await ensureFirebaseReady();

  const { firebaseAuth, googleProvider } = await getFirebase();
  googleProvider.setCustomParameters({ prompt: "select_account" });

  const { signInWithPopup, signInWithRedirect } = await import("firebase/auth");

  try {
    const result = await signInWithPopup(firebaseAuth, googleProvider);
    if (!result?.user) {
      throw new Error("Login Google dibatalkan atau gagal.");
    }
    return initiateFirebaseGoogleLogin(result.user, options);
  } catch (err) {
    const code = String(err?.code || "");
    if (code === "auth/popup-closed-by-user" || code === "auth/cancelled-popup-request") {
      throw normalizeFirebaseAuthError(err);
    }
    if (
      code === "auth/popup-blocked" ||
      code === "auth/operation-not-supported-in-this-environment" ||
      code === "auth/web-storage-unsupported"
    ) {
      await signInWithRedirect(firebaseAuth, googleProvider);
      return { redirected: true };
    }
    throw normalizeFirebaseAuthError(err);
  }
}

export async function handleGoogleRedirect(options = {}) {
  if (googleRedirectPromise) {
    return googleRedirectPromise;
  }

  googleRedirectPromise = (async () => {
    try {
      await ensureFirebaseReady();

      const { firebaseAuth } = await getFirebase();
      const { getRedirectResult } = await import("firebase/auth");

      const result = await getRedirectResult(firebaseAuth);

      if (!result?.user) {
        return null;
      }

      return initiateFirebaseGoogleLogin(result.user, options);
    } catch (err) {
      if (String(err?.code || "").startsWith("auth/")) {
        throw normalizeFirebaseAuthError(err);
      }
      throw err;
    }
  })();

  try {
    return await googleRedirectPromise;
  } finally {
    googleRedirectPromise = null;
  }
}

export async function verifyFirebaseLoginOtp(payload) {
  const response = await authApi.post(getAuthPath("firebase-login/verify"), {
    challenge_id: payload?.challenge_id || payload?.challengeId,
    code: String(payload?.code || "").trim(),
    device_name: payload?.deviceName || payload?.device_name,
    captcha_token: payload?.captcha_token || payload?.captchaToken,
  });
  const storageScope = payload?.storageScope || "base";
  const normalized = normalizeAuthPayload(response.data, { storageScope });
  return persistSession(normalized, { scope: storageScope });
}

export async function resendFirebaseLoginOtp(payload) {
  const response = await authApi.post(getAuthPath("firebase-login/resend"), {
    challenge_id: payload?.challenge_id || payload?.challengeId,
    captcha_token: payload?.captcha_token || payload?.captchaToken || undefined,
  });
  return response?.data?.data ?? response?.data ?? response;
}

export async function requestPasswordReset(email, captcha_token) {
  const targetEmail = String(email || "").trim();

  if (!targetEmail) {
    throw new Error("Email wajib diisi.");
  }

  await authApi.post(getAuthPath("forgot-password"), {
    email: targetEmail,
    captcha_token,
  });

  return true;
}

export async function requestPasswordResetCode(email, captcha_token) {
  await emailVerificationEngine.sendPasswordResetCode(email, captcha_token);
  return true;
}

export async function resetPasswordWithCode({
  email,
  code,
  password,
  password_confirmation,
  captcha_token,
}) {
  if (!email || !code || !password) {
    throw new Error("Data tidak lengkap.");
  }

  if (password !== password_confirmation) {
    throw new Error("Konfirmasi password tidak cocok.");
  }

  await emailVerificationEngine.resetPasswordWithCode({
    email,
    code,
    password,
    password_confirmation,
    captcha_token,
  });

  return true;
}

export async function resetPassword({ email, token, password, password_confirmation }) {
  if (!email || !token || !password) {
    throw new Error("Data tidak lengkap.");
  }

  if (password !== password_confirmation) {
    throw new Error("Konfirmasi password tidak cocok.");
  }

  const response = await authApi.post(getAuthPath("reset-password"), {
    email,
    token,
    password,
    password_confirmation,
  });

  return response.data;
}

export async function changePassword({
  current_password,
  new_password,
  new_password_confirmation,
  verification_code,
  captcha_token,
}) {
  if (!current_password || !new_password) {
    throw new Error("Semua field wajib diisi.");
  }

  if (new_password !== new_password_confirmation) {
    throw new Error("Konfirmasi password tidak cocok.");
  }

  const response = await authApi.post(getAuthPath("change-password"), {
    current_password,
    new_password,
    new_password_confirmation,
    verification_code,
    captcha_token,
  });

  return response.data;
}

export async function fetchCurrentAuthUser() {
  const currentSession = readStoredSession();

  if (!currentSession?.token) {
    throw new Error("Sesi login tidak ditemukan.");
  }

  const token = String(currentSession.token);
  if (currentUserPromise && currentUserPromiseToken === token) {
    return currentUserPromise;
  }

  currentUserPromiseToken = token;
  currentUserPromise = (async () => {
    try {
      const response = await authApi.get(getAuthPath("me"));
      const normalized = normalizeAuthPayload(response.data, currentSession);

      return persistSession(normalized, {
        scope: currentSession.storageScope || getCurrentSessionScope(),
      });
    } finally {
      currentUserPromise = null;
      currentUserPromiseToken = "";
    }
  })();

  return currentUserPromise;
}

export async function switchActiveRole(role, options = {}) {
  const targetRole = normalizeRole(role);

  if (!targetRole) {
    throw new Error("Role tujuan tidak valid.");
  }

  const currentSession = readStoredSession();

  if (!currentSession?.token) {
    throw new Error("Sesi login tidak ditemukan.");
  }

  const response = await authApi.post(getAuthPath("switch-role"), {
    role: targetRole,
    device_name: resolveDeviceName(options.deviceName, targetRole),
  });
  const storageScope = options.storageScope || "window";
  const normalized = normalizeAuthPayload(response.data, {
    ...currentSession,
    activeRole: targetRole,
    storageScope,
  });

  return persistSession(
    {
      ...normalized,
      activeRole: normalized.activeRole || targetRole,
      user: {
        ...(normalized.user || {}),
        role: normalized.activeRole || targetRole,
      },
      storageScope,
    },
    {
      scope: storageScope,
    }
  );
}

export async function logoutFromApi() {
  const scope = getCurrentSessionScope();
  const hasToken = Boolean(readStoredToken());

  try {
    if (hasToken) {
      await authApi.post(getAuthPath("logout"));
    }
  } finally {
    clearStoredSession({ scope });

    if (scope === "base" && hasFirebaseConfig()) {
      try {
        const { firebaseAuth } = await getFirebase();

        if (firebaseAuth?.currentUser) {
          const { signOut } = await import("firebase/auth");
          await signOut(firebaseAuth);
        }
      } catch {
      }
    }
  }
}
