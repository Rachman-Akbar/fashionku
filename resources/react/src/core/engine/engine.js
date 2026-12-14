import { apiClient } from "@/core/utils/apiClient";

const AUTH_PATH = "/api/v1/identity/auth";

export class EmailVerificationEngineError extends Error {
  constructor(message, cause = null) {
    super(message);
    this.name = "EmailVerificationEngineError";
    this.cause = cause;
  }
}

export function toEmailVerificationError(error, fallback = "Gagal memverifikasi email.") {
  const responseData = error?.response?.data;

  if (typeof responseData?.message === "string" && responseData.message.trim()) {
    return new EmailVerificationEngineError(responseData.message, error);
  }

  if (responseData?.errors && typeof responseData.errors === "object") {
    const first = Object.values(responseData.errors).flat().find(Boolean);

    if (first) {
      return new EmailVerificationEngineError(String(first), error);
    }
  }

  if (typeof error?.message === "string" && error.message.trim() && !/^request failed/i.test(error.message)) {
    return new EmailVerificationEngineError(error.message, error);
  }

  return new EmailVerificationEngineError(fallback, error);
}

export const emailVerificationEngine = Object.freeze({
  async sendCode(captcha_token) {
    const response = await apiClient.post(`${AUTH_PATH}/send-verification-code`, {
      captcha_token,
    });

    return response.data;
  },

  async sendPasswordResetCode(email, captcha_token) {
    const targetEmail = String(email || "").trim();

    if (!targetEmail) {
      throw new EmailVerificationEngineError("Email wajib diisi.");
    }

    const response = await apiClient.post(`${AUTH_PATH}/send-password-reset-code`, {
      email: targetEmail,
      captcha_token,
    });

    return response.data;
  },

  async verifyEmailCode(email, code, captcha_token) {
    const response = await apiClient.post(`${AUTH_PATH}/verify-email-code`, {
      email,
      code,
      captcha_token,
    });

    return response.data;
  },

  async resetPasswordWithCode({ email, code, password, password_confirmation, captcha_token }) {
    const response = await apiClient.post(`${AUTH_PATH}/reset-password-with-code`, {
      email,
      code,
      password,
      password_confirmation,
      captcha_token,
    });

    return response.data;
  },
});

