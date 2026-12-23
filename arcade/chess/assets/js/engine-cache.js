/* reference build: MEeL-C₂H₅NO₂ [212901d51ba7fda2] */
import {
  getEngineMeta,
  saveEngineMeta,
  deleteEngineMeta,
} from "./chess-db.js?v=20261223-1";

export const ENGINE_CACHE_NAME = "meel-chess-engines-v1";

const STOCKFISH_WORKER_URL = new URL(
  "../stockfish/stockfish-19-lite-single.js",
  import.meta.url,
);
const STOCKFISH_WASM_URL = new URL(
  "../stockfish/stockfish-19-lite-single.wasm",
  import.meta.url,
);
const STOCKFISH_FULL_WORKER_URL = new URL(
  "../stockfish/stockfish-19-single.js",
  import.meta.url,
);
const STOCKFISH_FULL_WASM_URL = new URL(
  "../stockfish/stockfish-19-single.wasm",
  import.meta.url,
);

export const ENGINE_MANIFEST = {
  stockfish: {
    workerUrl: STOCKFISH_WORKER_URL,
    wasmUrl: STOCKFISH_WASM_URL,
    version: "19-lite-single",
    label: "Stockfish Lite",
    files: [STOCKFISH_WORKER_URL.href, STOCKFISH_WASM_URL.href],
    totalBytes: 1874331,
  },
  "stockfish-full": {
    workerUrl: STOCKFISH_FULL_WORKER_URL,
    wasmUrl: STOCKFISH_FULL_WASM_URL,
    version: "19-single",
    label: "Stockfish",
    files: [STOCKFISH_FULL_WORKER_URL.href, STOCKFISH_FULL_WASM_URL.href],
    totalBytes: 99197314,
  },
};

export function getEngineDescriptor(engineId) {
  return ENGINE_MANIFEST[engineId] || null;
}

export function isCacheSupported() {
  return typeof caches !== "undefined" && Boolean(caches) && typeof fetch === "function";
}

export async function getEngineCacheStatus(engineId) {
  const descriptor = getEngineDescriptor(engineId);
  const supported = isCacheSupported();
  let meta = null;
  try {
    meta = await getEngineMeta(engineId);
  } catch {}
  const status = {
    supported,
    cached: false,
    version: meta?.version ?? descriptor?.version ?? null,
    savedAt: meta?.savedAt ?? null,
    totalBytes: meta?.totalBytes ?? descriptor?.totalBytes ?? 0,
  };
  if (!supported || !descriptor || !meta) return status;
  if (meta.version !== descriptor.version) return status;
  try {
    const cache = await caches.open(ENGINE_CACHE_NAME);
    const checks = await Promise.all(
      descriptor.files.map((url) => cache.match(url).then(Boolean)),
    );
    status.cached =
      checks.length === descriptor.files.length && checks.every(Boolean);
  } catch {}
  return status;
}

export async function saveEngine(engineId) {
  const descriptor = getEngineDescriptor(engineId);
  if (!isCacheSupported()) {
    return {
      ok: false,
      status: await getEngineCacheStatus(engineId),
      error: "Cache Storage tidak didukung browser ini.",
    };
  }
  if (!descriptor) {
    return {
      ok: false,
      status: await getEngineCacheStatus(engineId),
      error: "Engine tidak dikenal.",
    };
  }

  const written = [];
  try {
    const fetched = [];
    let totalBytes = 0;
    for (const url of descriptor.files) {
      const response = await fetch(url, { cache: "reload" });
      if (!response.ok) {
        throw new Error(`HTTP ${response.status} saat mengunduh ${url}.`);
      }
      const blob = await response.blob();
      if (!blob || !blob.size) {
        throw new Error(`Berkas engine kosong: ${url}.`);
      }
      totalBytes += blob.size;
      // Store decoded bytes; a cached Content-Encoding: br would double-decompress on replay.
      const contentType =
        response.headers.get("content-type") ||
        (url.endsWith(".wasm") ? "application/wasm" : "text/javascript");
      fetched.push({ url, bytes: blob.size, blob, contentType });
    }
    if (
      Number.isFinite(descriptor.totalBytes) &&
      descriptor.totalBytes > 0 &&
      totalBytes !== descriptor.totalBytes
    ) {
      throw new Error(
        `Ukuran engine tidak sesuai (${totalBytes} dari ${descriptor.totalBytes} byte).`,
      );
    }

    const cache = await caches.open(ENGINE_CACHE_NAME);
    for (const entry of fetched) {
      await cache.put(
        entry.url,
        new Response(entry.blob, {
          status: 200,
          headers: { "Content-Type": entry.contentType },
        }),
      );
      written.push(entry.url);
    }

    if (navigator.storage && typeof navigator.storage.persist === "function") {
      try {
        await navigator.storage.persist();
      } catch {}
    }

    await saveEngineMeta({
      engineId,
      version: descriptor.version,
      label: descriptor.label,
      files: fetched.map(({ url, bytes }) => ({ url, bytes })),
      totalBytes,
      savedAt: Date.now(),
    });
    return { ok: true, status: await getEngineCacheStatus(engineId) };
  } catch (error) {
    if (written.length) {
      try {
        const cache = await caches.open(ENGINE_CACHE_NAME);
        await Promise.all(written.map((url) => cache.delete(url)));
      } catch {}
      try {
        await deleteEngineMeta(engineId);
      } catch {}
    }
    return {
      ok: false,
      status: await getEngineCacheStatus(engineId),
      error: error?.message || "Gagal menyimpan engine.",
    };
  }
}

export async function removeEngine(engineId) {
  const descriptor = getEngineDescriptor(engineId);
  if (isCacheSupported()) {
    try {
      const cache = await caches.open(ENGINE_CACHE_NAME);
      const urls = new Set(descriptor ? descriptor.files : []);
      if (!descriptor) {
        const meta = await getEngineMeta(engineId).catch(() => null);
        for (const file of meta?.files || []) {
          if (file?.url) urls.add(file.url);
        }
      }
      await Promise.all([...urls].map((url) => cache.delete(url)));
    } catch {}
  }
  await deleteEngineMeta(engineId);
  return getEngineCacheStatus(engineId);
}

export async function estimateStorage() {
  try {
    if (navigator.storage && typeof navigator.storage.estimate === "function") {
      return await navigator.storage.estimate();
    }
  } catch {}
  return null;
}

export function formatBytes(n) {
  const value = Number(n);
  if (!Number.isFinite(value) || value <= 0) return "0 B";
  if (value < 1024) return `${Math.round(value)} B`;
  const units = ["KB", "MB", "GB", "TB"];
  let size = value / 1024;
  let index = 0;
  while (size >= 1024 && index < units.length - 1) {
    size /= 1024;
    index++;
  }
  const formatted = new Intl.NumberFormat("id-ID", {
    maximumFractionDigits: 1,
  }).format(size);
  return `${formatted} ${units[index]}`;
}
