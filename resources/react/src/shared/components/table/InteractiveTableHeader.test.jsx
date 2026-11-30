// @vitest-environment jsdom
import { afterEach, describe, expect, it } from "vitest";
import { cleanup, render, screen } from "@testing-library/react";
import { InteractiveColGroup } from "./InteractiveTableHeader";

afterEach(() => cleanup());

const columns = [
  { key: "name" },
  { key: "parent" },
];

const getColumnStyle = (key) => ({ width: key === "name" ? 280 : 160 });

function colWidths() {
  return [...document.querySelectorAll("colgroup col")].map((col) => col.style.width);
}

describe("InteractiveColGroup", () => {
  it("satu col untuk satu kolom pendahulu (leadingWidth)", () => {
    render(
      <table>
        <InteractiveColGroup columns={columns} getColumnStyle={getColumnStyle} leadingWidth={44} />
      </table>,
    );

    expect(colWidths()).toEqual(["44px", "280px", "160px"]);
  });

  it("mendukung beberapa kolom pendahulu (leadingWidths) agar header sejajar", () => {
    render(
      <table>
        <InteractiveColGroup columns={columns} getColumnStyle={getColumnStyle} leadingWidths={[44, 40]} />
      </table>,
    );

    expect(colWidths()).toEqual(["44px", "40px", "280px", "160px"]);
  });

  it("mengabaikan lebar pendahulu nol (mis. saat seleksi nonaktif)", () => {
    render(
      <table>
        <InteractiveColGroup columns={columns} getColumnStyle={getColumnStyle} leadingWidths={[0, 40]} />
      </table>,
    );

    expect(colWidths()).toEqual(["40px", "280px", "160px"]);
  });
});
