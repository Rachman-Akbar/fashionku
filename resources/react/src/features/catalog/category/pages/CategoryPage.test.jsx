import { describe, expect, it, vi } from "vitest";
import { render, screen } from "@testing-library/react";
import { MemoryRouter, Route, Routes } from "react-router-dom";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";

vi.mock("@/features/catalog/category/services/categoryService", () => ({
  getCategoryByPath: vi.fn(async (path) => {
    if (path === "gaya-hidup/tas") {
      return {
        id: 2,
        name: "Tas",
        slug: "tas",
        full_slug: "gaya-hidup/tas",
        level: 2,
        children: [
          {
            id: 3,
            name: "Tas Ransel",
            slug: "tas-ransel",
            full_slug: "gaya-hidup/tas/tas-ransel",
            level: 3,
            image_url: "http://cdn.test/tas-ransel.jpg",
          },
        ],
      };
    }

    if (path === "gaya-hidup/tas/tas-ransel") {
      return {
        id: 3,
        name: "Tas Ransel",
        slug: "tas-ransel",
        level: 3,
        image_url: "http://cdn.test/tas-ransel.jpg",
        children: [],
      };
    }

    return {
      id: 1,
      name: "Pakaian",
      slug: "pakaian",
      level: 1,
      image_url: "http://cdn.test/pakaian.jpg",
      children: [
        {
          id: 2,
          name: "Pakaian Pria",
          slug: "pakaian-pria",
          level: 2,
          image_url: "http://cdn.test/pakaian-pria.jpg",
          children: [],
        },
      ],
    };
  }),
  getCategoryHref: (category) => `/category/${category.full_slug || category.slug}`,
  useInfiniteProductsByCategoryPath: () => ({
    data: { pages: [{ data: [], raw: {} }] },
    isLoading: false,
    hasNextPage: false,
    isFetchingNextPage: false,
    fetchNextPage: vi.fn(),
  }),
}));

import CategoryPage from "@/features/catalog/category/pages/CategoryPage";

function renderCategory(path) {
  const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false } } });

  return render(
    <QueryClientProvider client={queryClient}>
      <MemoryRouter initialEntries={[`/category/${path}`]}>
        <Routes>
          <Route path="/category/*" element={<CategoryPage />} />
        </Routes>
      </MemoryRouter>
    </QueryClientProvider>,
  );
}

describe("CategoryPage images", () => {
  it("renders child category images on a root category page", async () => {
    renderCategory("pakaian");

    const currentImage = await screen.findByAltText("Pakaian");
    expect(currentImage.getAttribute("src")).toBe("http://cdn.test/pakaian.jpg");

    const childImage = screen.getByAltText("Pakaian Pria");
    expect(childImage.getAttribute("src")).toBe("http://cdn.test/pakaian-pria.jpg");
  });

  it("shows level 3 categories in a compact carousel on level 2 pages", async () => {
    renderCategory("gaya-hidup/tas");

    const categoryLink = (await screen.findAllByText("Tas Ransel"))[0].closest("a");
    expect(categoryLink.getAttribute("href")).toBe("/category/gaya-hidup/tas/tas-ransel");
    expect(categoryLink.className).toContain("w-[96px]");
    expect(screen.getByRole("heading", { name: "Tas" })).toBeTruthy();
    expect(screen.queryByRole("button", { name: "Kategori berikutnya" })).toBeNull();
  });

  it("starts directly with product results on level 3 pages", async () => {
    renderCategory("gaya-hidup/tas/tas-ransel");

    expect(
      await screen.findByText('Menampilkan 0 produk untuk "Tas Ransel"'),
    ).toBeTruthy();
    expect(screen.queryByRole("img", { name: "Tas Ransel" })).toBeNull();
    expect(screen.queryByText("Kategori Utama")).toBeNull();
  });
});
