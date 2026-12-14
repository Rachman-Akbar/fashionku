// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { act, cleanup, render, screen } from "@testing-library/react";
import { createRef } from "react";
import { Captcha } from "./Captcha";

/**
 * Widget Cloudflare di-fake: kita hanya memeriksa kontrak komponen
 * (opsi render, callback, reset) tanpa memanggil jaringan Cloudflare.
 */

let widgetOptions = null;
let renderCount = 0;

function installFakeTurnstile() {
  widgetOptions = null;
  renderCount = 0;

  window.turnstile = {
    render: vi.fn((_container, options) => {
      widgetOptions = options;
      renderCount += 1;

      return `widget-${renderCount}`;
    }),
    remove: vi.fn(),
    reset: vi.fn(),
    execute: vi.fn(),
    getResponse: vi.fn(() => ""),
  };
}

beforeEach(() => {
  installFakeTurnstile();
});

afterEach(() => {
  cleanup();
  delete window.turnstile;
});

describe("Captcha (Cloudflare Turnstile)", () => {
  it("merender widget managed dengan action dan sitekey yang diberikan", () => {
    render(<Captcha siteKey="site-key-test" action="otp_request" onTokenChange={() => {}} />);

    expect(renderCount).toBe(1);
    expect(widgetOptions.sitekey).toBe("site-key-test");
    expect(widgetOptions.action).toBe("otp_request");
    expect(widgetOptions.appearance).toBe("always");
    expect(widgetOptions.theme).toBe("auto");
  });

  it("mengirim token ke parent saat verifikasi berhasil", () => {
    const onTokenChange = vi.fn();

    render(<Captcha siteKey="site-key-test" action="otp_request" onTokenChange={onTokenChange} />);

    act(() => {
      widgetOptions.callback("token-abc");
    });

    expect(onTokenChange).toHaveBeenCalledWith("token-abc");
    expect(screen.getByText("Verifikasi keamanan berhasil.")).toBeTruthy();
  });

  it("mengosongkan token dan menampilkan pesan saat token kedaluwarsa", () => {
    const onTokenChange = vi.fn();

    render(<Captcha siteKey="site-key-test" onTokenChange={onTokenChange} />);

    act(() => {
      widgetOptions.callback("token-abc");
    });

    act(() => {
      widgetOptions["expired-callback"]();
    });

    expect(onTokenChange).toHaveBeenLastCalledWith(null);
    expect(
      screen.getByText("Verifikasi CAPTCHA telah kedaluwarsa. Silakan ulangi verifikasi."),
    ).toBeTruthy();
  });

  it("menampilkan pesan gagal saat Cloudflare melaporkan error", () => {
    const onTokenChange = vi.fn();

    render(<Captcha siteKey="site-key-test" onTokenChange={onTokenChange} />);

    act(() => {
      widgetOptions["error-callback"]("invalid-widget");
    });

    expect(onTokenChange).toHaveBeenLastCalledWith(null);
    expect(screen.getByText("Verifikasi CAPTCHA gagal. Silakan coba kembali.")).toBeTruthy();
  });

  it("menjelaskan error domain Turnstile (1102xx) dengan pesan yang bisa ditindaklanjuti", () => {
    render(<Captcha siteKey="site-key-test" onTokenChange={() => {}} />);

    act(() => {
      widgetOptions["error-callback"]("110200");
    });

    expect(screen.getByText(/belum terdaftar pada widget Cloudflare Turnstile/i)).toBeTruthy();
  });

  it("menyediakan tombol coba lagi setelah error", () => {
    render(<Captcha siteKey="site-key-test" onTokenChange={() => {}} />);

    act(() => {
      widgetOptions["error-callback"]("invalid-widget");
    });

    const retry = screen.getByRole("button", { name: /coba lagi/i });

    act(() => {
      retry.click();
    });

    expect(window.turnstile.reset).toHaveBeenCalledWith("widget-1");
  });

  it("reset() mengosongkan token dan me-reset widget", () => {
    const onTokenChange = vi.fn();
    const ref = createRef();

    render(<Captcha ref={ref} siteKey="site-key-test" onTokenChange={onTokenChange} />);

    act(() => {
      widgetOptions.callback("token-abc");
    });

    act(() => {
      ref.current.reset();
    });

    expect(window.turnstile.reset).toHaveBeenCalledWith("widget-1");
    expect(onTokenChange).toHaveBeenLastCalledWith(null);
  });

  it("tidak merender apa pun tanpa site key (mode CAPTCHA nonaktif)", () => {
    vi.stubEnv("VITE_TURNSTILE_SITE_KEY", "");
    const onTokenChange = vi.fn();
    const { container } = render(<Captcha onTokenChange={onTokenChange} />);

    expect(container.querySelector("[data-turnstile-state]")).toBeNull();
    expect(renderCount).toBe(0);
    vi.unstubAllEnvs();
  });

  it("memakai site key dari environment frontend bila prop tidak diisi", () => {
    vi.stubEnv("VITE_TURNSTILE_SITE_KEY", "env-site-key");
    render(<Captcha onTokenChange={() => {}} />);

    expect(widgetOptions.sitekey).toBe("env-site-key");
    vi.unstubAllEnvs();
  });
});
