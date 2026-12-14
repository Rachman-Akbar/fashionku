// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { act, cleanup, renderHook, waitFor } from "@testing-library/react";

vi.mock("@/features/auth/services/captchaConfig", () => ({
  envCaptchaSiteKey: () => "env-site-key",
  fetchCaptchaConfig: vi.fn(async () => ({
    enabled: true,
    siteKey: "backend-site-key",
    testMode: false,
    skipForAdmin: true,
    actions: {},
  })),
}));

import { useCaptchaGate } from "./useCaptchaGate";

afterEach(() => cleanup());

describe("useCaptchaGate", () => {
  beforeEach(() => {
    vi.clearAllMocks();
  });

  it("menandai CAPTCHA wajib ketika site key tersedia", async () => {
    const { result } = renderHook(() => useCaptchaGate({ action: "otp_request" }));

    await waitFor(() => expect(result.current.configReady).toBe(true));

    expect(result.current.required).toBe(true);
    expect(result.current.verified).toBe(false);
    expect(result.current.action).toBe("otp_request");
  });

  it("guard() menolak permintaan sebelum token tersedia", async () => {
    const { result } = renderHook(() => useCaptchaGate());

    let allowed = true;

    act(() => {
      allowed = result.current.guard();
    });

    expect(allowed).toBe(false);
    expect(result.current.error).toContain("verifikasi keamanan");
  });

  it("guard() mengizinkan permintaan setelah token diterima", () => {
    const { result } = renderHook(() => useCaptchaGate());

    act(() => {
      result.current.bind.onTokenChange("token-valid");
    });

    let allowed = false;

    act(() => {
      allowed = result.current.guard();
    });

    expect(allowed).toBe(true);
    expect(result.current.verified).toBe(true);
    expect(result.current.token).toBe("token-valid");
  });

  it("reset() mengosongkan token agar harus verifikasi ulang", () => {
    const { result } = renderHook(() => useCaptchaGate());

    act(() => {
      result.current.bind.onTokenChange("token-valid");
    });

    act(() => {
      result.current.reset();
    });

    expect(result.current.token).toBeNull();
    expect(result.current.verified).toBe(false);
    expect(result.current.status).toBe("idle");
  });

  it("mengekspos info backend: test mode & pengecualian admin", async () => {
    const { result } = renderHook(() => useCaptchaGate());

    await waitFor(() => expect(result.current.configReady).toBe(true));

    expect(result.current.skipForAdmin).toBe(true);
    expect(result.current.siteKey).toBe("backend-site-key");
  });

  it("status kedaluwarsa mengosongkan token", () => {
    const { result } = renderHook(() => useCaptchaGate());

    act(() => {
      result.current.bind.onTokenChange("token-valid");
      result.current.bind.onStatusChange("expired");
      result.current.bind.onTokenChange(null);
    });

    expect(result.current.verified).toBe(false);
    expect(result.current.status).toBe("expired");
  });
});
