#!/usr/bin/env node
/**
 * Pemeriksa import React sebelum build.
 *
 * Menangkap bug yang lolos dari `vite build` tetapi meledak di browser dengan
 * `ReferenceError`, yaitu:
 *
 * 1. Hook / komponen react-router dipakai tanpa di-import
 *    (mis. `useCallback is not defined`).
 * 2. Kata nyasar di module scope, mis. baris `perbaiki` yang menjadi ekspresi
 *    identifier tidak terdefinisi.
 * 3. Tag komponen JSX yang tidak dideklarasikan/di-import.
 *
 * Jalankan: node scripts/check-react-imports.mjs
 */
import { readdirSync, readFileSync, statSync } from "node:fs";
import { join, relative } from "node:path";

const ROOT = "resources/react/src";
const EXTENSIONS = [".js", ".jsx", ".ts", ".tsx"];

const REACT_NAMES = [
  "useState", "useEffect", "useMemo", "useCallback", "useRef", "useReducer",
  "useLayoutEffect", "useContext", "useImperativeHandle", "useId",
  "useTransition", "useDeferredValue", "useSyncExternalStore", "createContext",
  "forwardRef", "memo", "lazy", "Suspense", "Fragment",
];

const ROUTER_NAMES = [
  "Link", "NavLink", "Navigate", "Outlet", "Route", "Routes", "useNavigate",
  "useLocation", "useParams", "useSearchParams", "useOutletContext", "useMatch",
  "BrowserRouter", "MemoryRouter",
];

const HTML_TAGS = new Set(
  `a abbr address area article aside audio b base bdi bdo blockquote body br button canvas
   caption cite code col colgroup data datalist dd del details dfn dialog div dl dt em embed
   fieldset figcaption figure footer form h1 h2 h3 h4 h5 h6 head header hgroup hr html i iframe
   img input ins kbd label legend li link main map mark menu meta meter nav noscript object ol
   optgroup option output p param picture pre progress q rp rt ruby s samp script section select
   slot small source span strong style sub summary sup table tbody td template textarea tfoot th
   thead time title tr track u ul var video wbr svg path g circle rect line polyline polygon
   ellipse defs use linearGradient stop filter feGaussianBlur feColorMatrix mask pattern text
   tspan clipPath foreignObject`.split(/\s+/).filter(Boolean),
);

const STRAY_WORDS = new Set([
  "perbaiki", "diperbaiki", "fix", "fixed", "ubah", "diubah", "hapus", "dihapus",
  "ganti", "diganti", "catatan", "note", "rapikan",
]);

const NEWLINE = /\r?\n/;

function walk(dir) {
  const out = [];

  for (const entry of readdirSync(dir)) {
    const full = join(dir, entry);

    if (statSync(full).isDirectory()) {
      if (entry === "node_modules") continue;
      out.push(...walk(full));
      continue;
    }

    if (!EXTENSIONS.some((ext) => entry.endsWith(ext))) continue;
    if (entry.includes(".test.")) continue;

    out.push(full);
  }

  return out;
}

/** Buang komentar agar contoh kode di dokumentasi tidak ikut dianggap kode. */
function stripComments(source) {
  return source
    // Komentar JSX: {/* ... */}
    .replace(/\{\/\*[\s\S]*?\*\/\}/g, "")
    // Blok komentar yang menempati barisnya sendiri. Sengaja tidak memakai pola
    // bebas karena string seperti "/category/*" akan menelan kode berikutnya.
    .replace(/^[ \t]*\/\*[\s\S]*?\*\/[ \t]*$/gm, "")
    .split(NEWLINE)
    .filter((line) => !/^\s*\/\//.test(line))
    .join("\n");
}

function importedNames(source) {
  const names = new Set();

  for (const match of source.matchAll(/import\s+(?:type\s+)?([^;]*?)\s+from\s+["'][^"']+["']/gs)) {
    const clause = match[1];

    for (const part of clause.replace(/[{}]/g, " ").split(",")) {
      const cleaned = part.trim();
      if (!cleaned || cleaned.startsWith("*")) continue;

      const name = cleaned.split(/\s+as\s+/).pop().trim();

      if (/^[A-Za-z_$][\w$]*$/.test(name)) names.add(name);
    }
  }

  const usesNamespaceReact =
    /import\s+React\b/.test(source)
    || /import\s+\*\s+as\s+\w+\s+from\s+["']react["']/.test(source);

  if (usesNamespaceReact) REACT_NAMES.forEach((name) => names.add(name));

  return names;
}

function declaredNames(source) {
  const names = new Set(importedNames(source));

  for (const match of source.matchAll(/\b(?:const|let|var|function|class)\s+([A-Za-z_$][\w$]*)/g)) {
    names.add(match[1]);
  }

  // Destructuring pada parameter/assignment props, termasuk alias
  // seperti `{ icon: Icon }` (kedua sisi dianggap terdeklarasi).
  for (const match of source.matchAll(/\{([^{}]*)\}\s*(?:=\s*[\w$?.]+\s*)?(?:\)|=>)/g)) {
    for (const part of match[1].split(",")) {
      for (const candidate of part.split("=")[0].split(":")) {
        const name = candidate.trim();
        if (/^[A-Za-z_$][\w$]*$/.test(name)) names.add(name);
      }
    }
  }

  return names;
}

const problems = [];

for (const file of walk(ROOT)) {
  const source = stripComments(readFileSync(file, "utf8"));
  const rel = relative(".", file);
  const declared = declaredNames(source);

  for (const name of [...REACT_NAMES, ...ROUTER_NAMES]) {
    if (declared.has(name)) continue;

    const called = new RegExp(`(?<![\\w.$])${name}\\s*\\(`).test(source);
    const rendered = new RegExp(`<${name}[\\s/>]`).test(source);

    if (called || rendered) {
      problems.push(`${rel}: "${name}" dipakai tetapi tidak di-import/dideklarasikan`);
    }
  }

  for (const match of source.matchAll(/<([A-Z][\w$]*)[\s/>]/g)) {
    const tag = match[1];

    if (HTML_TAGS.has(tag) || declared.has(tag)) continue;
    // Abaikan generic TypeScript seperti `Record<Status, X | null>`.
    if (new RegExp(`${tag}\\s*[|&,>]`).test(source)) continue;

    problems.push(`${rel}: <${tag}> dipakai tetapi tidak di-import/dideklarasikan`);
  }

  // Kata nyasar hanya berbahaya di module scope; di dalam komponen biasanya itu
  // teks JSX seperti label tombol "Hapus".
  let depth = 0;

  for (const [index, line] of source.split(NEWLINE).entries()) {
    const trimmed = line.trim();

    if (trimmed && depth === 0 && STRAY_WORDS.has(trimmed.toLowerCase())) {
      problems.push(`${rel}:${index + 1}: kata nyasar "${trimmed}" di module scope`);
    }

    const opens = (line.match(/{/g) || []).length;
    const closes = (line.match(/}/g) || []).length;
    depth = Math.max(0, depth + opens - closes);
  }
}

if (problems.length > 0) {
  console.error(`✗ ${problems.length} masalah import React ditemukan:\n`);
  problems.forEach((problem) => console.error(`  - ${problem}`));
  console.error("\nPerbaiki file di atas sebelum `npm run build`.");
  process.exit(1);
}

console.log("✓ Semua hook, komponen, dan import React lengkap.");
