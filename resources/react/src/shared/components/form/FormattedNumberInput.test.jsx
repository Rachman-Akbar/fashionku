import { describe, expect, it, vi } from "vitest";
import { fireEvent, render, screen } from "@testing-library/react";
import { FormattedNumberInput, formatNumberDisplay, sanitizeNumberInput } from "@/shared/components/form/FormattedNumberInput";

describe("sanitizeNumberInput", () => {
  it("membaca titik sebagai pemisah ribuan, bukan desimal", () => {
    // Bug lama: "9.000.000" dibaca 9,000000000 sehingga pembayaran jadi Rp 9.
    expect(sanitizeNumberInput("9.000.000", true)).toBe("9000000");
    expect(sanitizeNumberInput("2.150.000", true)).toBe("2150000");
    expect(sanitizeNumberInput("9.2500", true)).toBe("92500");
  });

  it("membaca koma sebagai pemisah desimal", () => {
    expect(sanitizeNumberInput("2.150.000,50", true)).toBe("2150000.50");
    expect(sanitizeNumberInput("1500,75", true)).toBe("1500.75");
  });

  it("membuang digit nol di depan dan karakter selain angka", () => {
    expect(sanitizeNumberInput("Rp 2.150.000", true)).toBe("2150000");
    expect(sanitizeNumberInput("05", true)).toBe("5");
  });

  it("membatasi jumlah desimal bila scale diberikan", () => {
    expect(sanitizeNumberInput("9,00000000", true, 2)).toBe("9.00");
    expect(sanitizeNumberInput("1000,4567", true, 2)).toBe("1000.45");
  });

  it("mode bilangan bulat hanya menyisakan digit", () => {
    expect(sanitizeNumberInput("2.150.000")).toBe("2150000");
    expect(sanitizeNumberInput("-25.000")).toBe("-25000");
  });
});

describe("formatNumberDisplay", () => {
  it("menampilkan pemisah ribuan id-ID", () => {
    expect(formatNumberDisplay("2150000", true)).toBe("2.150.000");
    expect(formatNumberDisplay("92500000")).toBe("92.500.000");
    expect(formatNumberDisplay("")).toBe("");
  });

  it("menampilkan desimal dengan koma", () => {
    expect(formatNumberDisplay("2150000.5", true)).toBe("2.150.000,5");
    expect(formatNumberDisplay("2150000.56", true, 2)).toBe("2.150.000,56");
  });
});

describe("FormattedNumberInput", () => {
  it("mengirim nilai bersih saat pengguna mengetik di tampilan terformat", () => {
    const onChange = vi.fn();
    render(<FormattedNumberInput decimal scale={2} value="2150000" onChange={onChange} />);

    const input = screen.getByRole("textbox");
    expect(input).toHaveValue("2.150.000");

    // Menambah nol di belakang tampilan terformat tetap menambah nominal,
    // bukan mengubahnya menjadi pecahan.
    fireEvent.change(input, { target: { value: "2.150.0000" } });
    expect(onChange).toHaveBeenLastCalledWith("21500000", expect.anything());

    fireEvent.change(input, { target: { value: "9.000.000" } });
    expect(onChange).toHaveBeenLastCalledWith("9000000", expect.anything());
  });
});
