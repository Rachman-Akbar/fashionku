import { afterEach, describe, expect, it, vi } from "vitest";
import {
  apiClient,
  BASE_TOKEN_KEY,
  getApiMessage,
  unwrapApiData,
  unwrapCollection,
} from "@/core/utils/apiClient";

const originalToken = localStorage.getItem(BASE_TOKEN_KEY);

afterEach(() => {
  if (originalToken === null) {
    localStorage.removeItem(BASE_TOKEN_KEY);
  } else {
    localStorage.setItem(BASE_TOKEN_KEY, originalToken);
  }
  sessionStorage.removeItem("marketku_window_auth_token");
});

describe("getApiMessage", () => {
  it("returns the response message when present", () => {
    const error = { response: { data: { message: "Data tidak valid" } } };
    expect(getApiMessage(error, "fallback")).toBe("Data tidak valid");
  });

  it("returns the first flat validator error", () => {
    const error = {
      response: { data: { message: "", errors: { name: ["Nama wajib diisi.", "Minimal 3 karakter."] } } },
    };
    expect(getApiMessage(error, "fallback")).toBe("Nama wajib diisi.");
  });

  it("returns the fallback when the response has no usable message", () => {
    expect(getApiMessage({ response: { data: {} } }, "fallback")).toBe("fallback");
    expect(getApiMessage({}, "fallback")).toBe("fallback");
    expect(getApiMessage(undefined, "fallback")).toBe("fallback");
  });

  it("ignores an empty/whitespace message", () => {
    expect(getApiMessage({ response: { data: { message: "   " } } }, "fallback")).toBe("fallback");
  });

  it("uses the default fallback when none is provided", () => {
    expect(getApiMessage({})).toBe("Terjadi kesalahan. Silakan coba lagi.");
  });
});

describe("unwrapApiData", () => {
  it("prefers the nested data.data", () => {
    expect(unwrapApiData({ data: { data: { id: 1 }, message: "ok" } })).toEqual({ id: 1 });
  });

  it("unwraps a single data wrapper", () => {
    expect(unwrapApiData({ data: { id: 1 } })).toEqual({ id: 1 });
  });

  it("returns the payload unchanged when there is no wrapper", () => {
    const payload = { id: 1 };
    expect(unwrapApiData(payload)).toBe(payload);
  });
});

describe("unwrapCollection", () => {
  it("returns the array from data.data", () => {
    expect(unwrapCollection({ data: { data: [1, 2] } })).toEqual([1, 2]);
  });

  it("returns the array from data", () => {
    expect(unwrapCollection({ data: [1, 2] })).toEqual([1, 2]);
  });

  it("returns the array from data.data.data", () => {
    expect(unwrapCollection({ data: { data: { data: [1] } } })).toEqual([1]);
  });

  it("returns an empty array otherwise", () => {
    expect(unwrapCollection({ data: { foo: 1 } })).toEqual([]);
    expect(unwrapCollection(null)).toEqual([]);
    expect(unwrapCollection(undefined)).toEqual([]);
  });
});

describe("API unauthorized session handling", () => {
  it("does not expire a newer session when a stale request returns 401", async () => {
    sessionStorage.removeItem("marketku_window_auth_token");
    localStorage.setItem(BASE_TOKEN_KEY, "old-session-token");

    const handleUnauthorized = vi.fn();
    window.addEventListener("marketku:unauthorized", handleUnauthorized);
    const request = apiClient.get("/api/protected-resource", {
      adapter: (config) =>
        new Promise((resolve, reject) => {
          queueMicrotask(() => {
            localStorage.setItem(BASE_TOKEN_KEY, "new-session-token");
            reject({
              config,
              response: { status: 401 },
            });
          });
        }),
    });

    await expect(request).rejects.toMatchObject({
      response: { status: 401 },
    });
    expect(handleUnauthorized).not.toHaveBeenCalled();
    window.removeEventListener("marketku:unauthorized", handleUnauthorized);
  });

  it("expires the current session when its request returns 401", async () => {
    sessionStorage.removeItem("marketku_window_auth_token");
    localStorage.setItem(BASE_TOKEN_KEY, "current-session-token");

    const handleUnauthorized = vi.fn();
    window.addEventListener("marketku:unauthorized", handleUnauthorized);

    await expect(
      apiClient.get("/api/protected-resource", {
        adapter: (config) =>
          Promise.reject({
            config,
            response: { status: 401 },
          }),
      }),
    ).rejects.toMatchObject({
      response: { status: 401 },
    });

    expect(handleUnauthorized).toHaveBeenCalledOnce();
    expect(handleUnauthorized.mock.calls[0][0].detail).toEqual({
      scope: "base",
      token: "current-session-token",
    });
    window.removeEventListener("marketku:unauthorized", handleUnauthorized);
  });
});