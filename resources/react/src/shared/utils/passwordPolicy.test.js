import { describe, expect, it } from "vitest";
import {
  PASSWORD_MIN_LENGTH,
  checkPassword,
  getPasswordError,
  isPasswordValid,
} from "./passwordPolicy";

describe("passwordPolicy", () => {
  it("menerima password dengan huruf besar, huruf kecil, angka, dan simbol", () => {
    expect(isPasswordValid("Secret123!")).toBe(true);
    expect(checkPassword("Secret123!").failed).toEqual([]);
  });

  it("menolak password yang kurang dari panjang minimum", () => {
    const result = checkPassword("Ab1!");

    expect(result.valid).toBe(false);
    expect(result.failed.map((rule) => rule.key)).toContain("length");
    expect(getPasswordError("Ab1!")).toContain(`minimal ${PASSWORD_MIN_LENGTH}`);
  });

  it("menolak password tanpa huruf besar", () => {
    expect(checkPassword("secret123!").failed.map((rule) => rule.key)).toEqual(["uppercase"]);
    expect(getPasswordError("secret123!")).toContain("huruf besar");
  });

  it("menolak password tanpa huruf kecil", () => {
    expect(checkPassword("SECRET123!").failed.map((rule) => rule.key)).toEqual(["lowercase"]);
  });

  it("menolak password tanpa angka", () => {
    expect(checkPassword("SecretPass!").failed.map((rule) => rule.key)).toEqual(["number"]);
    expect(getPasswordError("SecretPass!")).toContain("angka");
  });

  it("menolak password tanpa simbol", () => {
    expect(checkPassword("Secret123").failed.map((rule) => rule.key)).toEqual(["symbol"]);
    expect(getPasswordError("Secret123")).toContain("simbol");
  });

  it("mengembalikan null untuk password yang valid", () => {
    expect(getPasswordError("Marketku2024#")).toBeNull();
  });

  it("memakai label khusus bila diminta", () => {
    expect(getPasswordError("Secret123", { label: "Password baru" })).toContain("Password baru");
  });
});
