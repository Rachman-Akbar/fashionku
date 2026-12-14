import { useEffect, useMemo, useRef, useState } from "react";
import { useQuery } from "@tanstack/react-query";
import { Link, useParams } from "react-router-dom";
import { FilterSidebar } from "@/shared/components/ui/FilterSidebar";
import { ProductCard } from "@/features/catalog/product/components/ProductCard";
import { Skeleton, SkeletonProductGrid } from "@/shared/components/feedback/Skeleton";
import { publicQueryOptions } from "@/core/api/publicQueryOptions";
import {
  getCategoryByPath,
  getCategoryHref,
  useInfiniteProductsByCategoryPath,
} from "@/features/catalog/category/services/categoryService";
import { normalizeProduct } from "@/features/catalog/product/services/productService";
import { resolveMediaUrl } from "@/core/utils/mediaUrl";

const INITIAL_FILTERS = {
  categories: [],
  locations: [],
  minPrice: "",
  maxPrice: "",
};

const CATEGORY_IMAGE_PLACEHOLDER = "data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='600' height='600' viewBox='0 0 600 600'%3E%3Crect width='600' height='600' fill='%23f3f4f6'/%3E%3Cpath d='M180 385h240l-74-94-54 68-42-52-70 78Z' fill='%23d1d5db'/%3E%3Ccircle cx='235' cy='235' r='35' fill='%23d1d5db'/%3E%3C/svg%3E";

function handleCategoryImageError(event) {
  if (event.currentTarget.dataset.fallbackApplied === "true") return;
  event.currentTarget.dataset.fallbackApplied = "true";
  event.currentTarget.src = CATEGORY_IMAGE_PLACEHOLDER;
}

function Level3CategoryCarousel({ categories, parentName }) {
  const scrollerRef = useRef(null);

  if (!categories.length) return null;

  return (
    <div>
      <div className="mb-3 flex items-center justify-between gap-3">
        <h2 className="text-base font-black text-white sm:text-lg">{parentName}</h2>
      </div>
      <div
        ref={scrollerRef}
        className="-mx-1 flex w-full flex-nowrap snap-x snap-mandatory gap-4 overflow-x-auto overscroll-x-contain px-1 pb-2 scrollbar-thin"
      >
        {categories.map((child) => {
          const image = resolveMediaUrl(child.image_url || "");
          return (
            <Link
              key={child.id || child.slug}
              to={getCategoryHref(child)}
              className="group relative w-[96px] shrink-0 snap-start sm:w-[104px]"
            >
              <div className="aspect-square overflow-hidden rounded-xl bg-slate-100">
                {image ? (
                  <img
                    src={image}
                    alt={child.name}
                    className="h-full w-full object-cover transition duration-300 group-hover:scale-105"
                    loading="lazy"
                    onError={handleCategoryImageError}
                  />
                ) : (
                  <div className="flex h-full items-center justify-center text-slate-300">
                    <span className="material-symbols-outlined text-4xl">category</span>
                  </div>
                )}
              </div>
              <p className="mt-1.5 line-clamp-1 text-center text-[11px] font-semibold text-white group-hover:text-white/80">
                {child.name}
              </p>
            </Link>
          );
        })}
      </div>
    </div>
  );
}

function titleFromSlug(slug = "") {
  return slug
    .split("-")
    .filter(Boolean)
    .map((word) => word.charAt(0).toUpperCase() + word.slice(1))
    .join(" ");
}

function unique(values = []) {
  return [...new Set(values.filter(Boolean))];
}

function mapSort(value) {
  if (value === "newest") return "latest";
  if (value === "price_asc") return "price_asc";
  if (value === "price_desc") return "price_desc";
  return "relevance";
}

export default function CategoryPage() {
  const params = useParams();
  const slug = params["*"] || params.slug || "";
  const loadMoreRef = useRef(null);
  const [sort, setSort] = useState("relevance");
  const [filters, setFilters] = useState(INITIAL_FILTERS);

  useEffect(() => {
    setFilters(INITIAL_FILTERS);
  }, [slug]);

  const productParams = useMemo(
    () => ({
      sort: mapSort(sort),
      category_ids: filters.categories.length
        ? filters.categories.join(",")
        : undefined,
      locations: filters.locations.length
        ? filters.locations.join(",")
        : undefined,
      min_price: filters.minPrice || undefined,
      max_price: filters.maxPrice || undefined,
    }),
    [filters, sort],
  );

  const categoryQuery = useQuery({
    queryKey: ["catalog", "category", "path", slug],
    queryFn: () => getCategoryByPath(slug),
    enabled: Boolean(slug),
    ...publicQueryOptions,
  });

  const productsQuery = useInfiniteProductsByCategoryPath(slug, {
    per_page: 24,
    ...productParams,
  });

  const category = categoryQuery.data || null;
  const products = useMemo(() => {
    const rows = productsQuery.data?.pages?.flatMap((page) => page?.data || []) || [];
    const seen = new Set();

    return rows
      .map(normalizeProduct)
      .filter((product) => {
        const key = String(product?.id ?? product?.slug ?? "");
        if (!key || seen.has(key)) return false;
        seen.add(key);
        return true;
      });
  }, [productsQuery.data]);
  const firstPage = productsQuery.data?.pages?.[0] || null;
  const rawFacets =
    firstPage?.raw?.facets ||
    firstPage?.raw?.data?.facets ||
    {};
  const categoryName = category?.name || titleFromSlug(slug) || "Kategori";
  const childCategories = category?.children || [];
  const categoryLevel = Number(category?.level || slug.split("/").filter(Boolean).length || 1);
  // Kategori root menampilkan subkategori level 2 sebagai bubble bergambar.
  const categoryBubbles = categoryLevel === 1
    ? childCategories.filter((item) => item.image_url)
    : [];
  const levelThreeCards = categoryLevel === 2
    ? childCategories.filter((item) => Number(item.level || 3) === 3)
    : [];
  const sidebarCategories = childCategories;
  const locations = useMemo(
    () =>
      unique([
        ...(Array.isArray(rawFacets.locations)
          ? rawFacets.locations.map((item) =>
              typeof item === "string" ? item : item?.name || item?.value,
            )
          : []),
        ...products.map((product) => product.location),
      ]),
    [products, rawFacets.locations],
  );
  const totalProducts = products.length;

  useEffect(() => {
    const target = loadMoreRef.current;
    if (!target || !productsQuery.hasNextPage) return undefined;

    const observer = new IntersectionObserver(
      (entries) => {
        if (!entries[0]?.isIntersecting || productsQuery.isFetchingNextPage) return;
        productsQuery.fetchNextPage();
      },
      { rootMargin: "320px 0px" },
    );

    observer.observe(target);
    return () => observer.disconnect();
  }, [productsQuery.fetchNextPage, productsQuery.hasNextPage, productsQuery.isFetchingNextPage]);

  const loading = categoryQuery.isLoading || productsQuery.isLoading;
  const error =
    productsQuery.error?.message || categoryQuery.error?.message || "";

  return (
    <div className="w-full">
      {categoryLevel === 2 && levelThreeCards.length ? (
        <section className="bg-emerald-500 text-white">
          <div className="mx-auto max-w-[1200px] px-6 py-5">
            <Level3CategoryCarousel
              categories={levelThreeCards}
              parentName={categoryName}
            />
          </div>
        </section>
      ) : null}
      {categoryLevel === 1 ? (
        <section className="bg-[#10B981] py-10 text-white">
          <div className="mx-auto max-w-[1200px] px-6">
            <div className="mb-8 flex items-center gap-4">
              {category?.image_url ? (
                <img
                  src={resolveMediaUrl(category.image_url || "")}
                  alt={categoryName}
                  className="h-16 w-16 shrink-0 rounded-xl bg-white/20 object-cover ring-2 ring-white/40 sm:h-20 sm:w-20"
                  loading="lazy"
                  onError={handleCategoryImageError}
                />
              ) : null}
              <h2 className="text-2xl font-bold">{categoryName}</h2>
            </div>
            {categoryBubbles.length ? (
              <div>
                <div
                  className="flex gap-4 overflow-x-auto overscroll-x-contain hide-scrollbar pb-4 scroll-smooth"
                >
                  {categoryBubbles.map((bubble) => (
                    <div
                      key={bubble.id || bubble.slug}
                      className="flex-shrink-0 flex flex-col items-center gap-2 cursor-pointer"
                    >
                      <div className="w-20 h-20 bg-white rounded-xl flex items-center justify-center shadow-sm overflow-hidden border-2 border-transparent hover:border-[#76ff64] transition-all">
                        <img
                          src={resolveMediaUrl(bubble.image_url || "")}
                          alt={bubble.name}
                          className="w-full h-full object-cover"
                          loading="lazy"
                          onError={handleCategoryImageError}
                        />
                      </div>
                      <span className="text-[10px] font-bold uppercase text-center w-20">
                        {bubble.name}
                      </span>
                    </div>
                  ))}
                </div>
              </div>
            ) : null}
          </div>
        </section>
      ) : null}

      <div className="max-w-[1200px] mx-auto px-6 py-6">
        {categoryLevel !== 3 ? <nav className="text-xs text-[#3e4a39] mb-6">
          <span>Beranda</span>
          <span className="mx-2">&gt;</span>
          <span>Kategori Utama</span>
          {category?.parent_id && (
            <>
              <span className="mx-2">&gt;</span>
              <span>Sub Kategori</span>
            </>
          )}
          <span className="mx-2">&gt;</span>
          <span className="text-[#1b1c1c] font-bold">{categoryName}</span>
        </nav> : null}

        <div className="flex gap-4">
          <aside className="sticky top-4 z-10 h-fit w-64 flex-shrink-0 self-start hidden lg:block">
            <FilterSidebar
              showCategories
              categories={sidebarCategories}
              locations={locations}
              filters={filters}
              onChange={setFilters}
            />
          </aside>

          <div className="flex-grow">
            <div className="flex items-center justify-between mb-6">
              <p className="text-sm text-[#3e4a39]">
                Menampilkan {totalProducts} produk untuk "{categoryName}"
              </p>
              <div className="flex items-center gap-2">
                <span className="text-sm">Urutkan:</span>
                <select
                  value={sort}
                  onChange={(event) => setSort(event.target.value)}
                  className="border border-[#bccbb4] rounded-lg text-sm py-1.5 px-3 focus:outline-none focus:border-[#047857] bg-white"
                >
                  <option value="relevance">Paling Sesuai</option>
                  <option value="newest">Terbaru</option>
                  <option value="price_asc">Harga Terendah</option>
                  <option value="price_desc">Harga Tertinggi</option>
                </select>
              </div>
            </div>

            {error && <div className="text-sm text-red-500 py-8">{error}</div>}
            {loading && (
              <div className="pt-2">
                <SkeletonProductGrid count={10} columns="grid-cols-2 md:grid-cols-3 xl:grid-cols-5 gap-4" />
                <div className="mt-4 flex items-center justify-center gap-2">
                  <Skeleton className="h-4 w-48" />
                </div>
              </div>
            )}
            {!loading && !error && !products.length && (
              <div className="text-sm text-gray-500 py-8">
                Produk belum tersedia.
              </div>
            )}
            {!loading && !error && !!products.length && (
              <div className="grid grid-cols-2 lg:grid-cols-4 xl:grid-cols-5 gap-4">
                {products.map((product) => (
                  <ProductCard key={product.id || product.slug} {...product} />
                ))}
              </div>
            )}

            <div ref={loadMoreRef} className="flex min-h-10 items-center justify-center py-4 text-xs font-semibold text-slate-400">
              {productsQuery.isFetchingNextPage
                ? "Lihat produk berikutnya"
                : productsQuery.hasNextPage
                  ? "Geser ke bawah untuk melihat produk berikutnya"
                  : products.length
                    ? "Semua produk sudah ditampilkan"
                    : ""}
            </div>
          </div>
        </div>
      </div>
    </div>
  );
}
