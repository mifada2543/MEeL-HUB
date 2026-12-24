/* reference build: MEeL-C₂H₅NO₂ [212901d51ba7fda2] */
import {
  getEngineMeta,
  saveEngineMeta,
  deleteEngineMeta,
} from "./chess-db.js?v=20261224-4";

export const ENGINE_CACHE_NAME = "meel-chess-engines-v1";

const STOCKFISH_WORKER_URL = new URL(
  "../model-chess/stockfish/stockfish-19-lite-single.js",
  import.meta.url,
);
const STOCKFISH_WASM_URL = new URL(
  "../model-chess/stockfish/stockfish-19-lite-single.wasm",
  import.meta.url,
);
const STOCKFISH_FULL_WORKER_URL = new URL(
  "../model-chess/stockfish/stockfish-19-single.js",
  import.meta.url,
);
const STOCKFISH_FULL_WASM_URL = new URL(
  "../model-chess/stockfish/stockfish-19-single.wasm",
  import.meta.url,
);
const STOCKFISH_FULL_REMOTE_SOURCES = [
  "https://unpkg.com/stockfish@19.0.2/bin/stockfish-19-single.wasm",
];
const STOCKFISH_FULL_WASM_BYTES = 99169054;
const STOCKFISH_FULL_WASM_SHA256 =
  "991bede2f253ebb08ff01fcc48270f4b9c8e66b12d5bd5f8d6f52eb3e3b3a740";
const AVAILABILITY_TTL_MS = 20000;
const availabilityCache = new Map();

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
    remoteUrls: STOCKFISH_FULL_REMOTE_SOURCES,
    version: "19-single",
    label: "Stockfish",
    files: [STOCKFISH_FULL_WORKER_URL.href, STOCKFISH_FULL_WASM_URL.href],
    totalBytes: 99197314,
    wasmBytes: STOCKFISH_FULL_WASM_BYTES,
    wasmSha256: STOCKFISH_FULL_WASM_SHA256,
  },
};

export function getEngineDescriptor(engineId) {
  return ENGINE_MANIFEST[engineId] || null;
}

export function isCacheSupported() {
  return typeof caches !== "undefined" && Boolean(caches) && typeof fetch === "function";
}

function abortError() {
  try {
    return new DOMException("Unduhan dibatalkan.", "AbortError");
  } catch {
    const error = new Error("Unduhan dibatalkan.");
    error.name = "AbortError";
    return error;
  }
}

function isAbortError(error) {
  return error?.name === "AbortError";
}

function invalidateAvailability(engineId) {
  if (engineId) availabilityCache.delete(engineId);
}

function emitEngineStatus(engineId) {
  if (typeof document === "undefined" || typeof CustomEvent !== "function") {
    return;
  }
  document.dispatchEvent(
    new CustomEvent("meel-chess:engine-status-changed", {
      detail: { engineId },
    }),
  );
}

async function probeUrl(url, timeoutMs = 4000) {
  if (typeof fetch !== "function" || !url) return false;
  const controller =
    typeof AbortController === "function" ? new AbortController() : null;
  const timer = controller ? setTimeout(() => controller.abort(), timeoutMs) : null;
  try {
    const response = await fetch(url, {
      method: "HEAD",
      mode: "cors",
      cache: "no-store",
      signal: controller?.signal,
    });
    return Boolean(response?.ok);
  } catch {
    return false;
  } finally {
    if (timer) clearTimeout(timer);
  }
}

async function getAvailability(engineId, force = false) {
  const descriptor = getEngineDescriptor(engineId);
  if (!descriptor || typeof fetch !== "function") {
    return { available: false, source: "unavailable" };
  }
  const cached = availabilityCache.get(engineId);
  if (!force && cached && Date.now() - cached.at < AVAILABILITY_TTL_MS) {
    return cached;
  }
  let available = false;
  let source = "unavailable";
  if (await probeUrl(descriptor.wasmUrl.href)) {
    available = true;
    source = "local";
  }
  if (!available && isCacheSupported()) {
    for (const url of descriptor.remoteUrls || []) {
      if (await probeUrl(url)) {
        available = true;
        source = "remote";
        break;
      }
    }
  }
  const result = { at: Date.now(), available, source };
  availabilityCache.set(engineId, result);
  return result;
}

export async function getEngineCacheStatus(engineId, options = {}) {
  const descriptor = getEngineDescriptor(engineId);
  const supported = isCacheSupported();
  let meta = null;
  try {
    meta = await getEngineMeta(engineId);
  } catch {}
  const status = {
    supported,
    cached: false,
    available: false,
    source: "unavailable",
    version: meta?.version ?? descriptor?.version ?? null,
    savedAt: meta?.savedAt ?? null,
    totalBytes: meta?.totalBytes ?? descriptor?.totalBytes ?? 0,
    wasmBytes: descriptor?.wasmBytes ?? null,
  };
  if (!descriptor) return status;
  if (supported && meta && meta.version === descriptor.version) {
    try {
      const cache = await caches.open(ENGINE_CACHE_NAME);
      const checks = await Promise.all(
        descriptor.files.map((url) => cache.match(url).then(Boolean)),
      );
      status.cached =
        checks.length === descriptor.files.length && checks.every(Boolean);
    } catch {}
  }
  if (status.cached) {
    status.available = true;
    status.source = "cache";
    return status;
  }
  if (options.checkAvailability !== false) {
    const availability = await getAvailability(engineId, options.force === true);
    status.available = availability.available;
    status.source = availability.source;
  }
  return status;
}

async function fetchBlob(url, { signal, cache = "no-store", onProgress } = {}) {
  if (signal?.aborted) throw abortError();
  const response = await fetch(url, { cache, signal });
  if (!response.ok) {
    throw new Error(`HTTP ${response.status} saat memuat ${url}.`);
  }
  const contentType = response.headers?.get?.("content-type") || "";
  if (response.body && typeof response.body.getReader === "function") {
    const reader = response.body.getReader();
    const chunks = [];
    let loaded = 0;
    while (true) {
      if (signal?.aborted) {
        try {
          await reader.cancel();
        } catch {}
        throw abortError();
      }
      const { done, value } = await reader.read();
      if (done) break;
      if (!value || !value.byteLength) continue;
      chunks.push(value);
      loaded += value.byteLength;
      onProgress?.(loaded);
    }
    const blob = new Blob(chunks, { type: contentType });
    if (!blob.size) throw new Error(`Berkas engine kosong: ${url}.`);
    return blob;
  }
  const blob = await response.blob();
  if (!blob || !blob.size) throw new Error(`Berkas engine kosong: ${url}.`);
  onProgress?.(blob.size);
  return blob;
}

async function verifyWasm(blob, descriptor, source) {
  if (
    Number.isFinite(descriptor.wasmBytes) &&
    descriptor.wasmBytes > 0 &&
    blob.size !== descriptor.wasmBytes
  ) {
    throw new Error(
      `Ukuran WASM Stockfish penuh tidak sesuai (${blob.size} dari ${descriptor.wasmBytes} byte).`,
    );
  }
  if (!descriptor.wasmSha256) return;
  const subtle = globalThis.crypto?.subtle;
  if (!subtle) {
    if (source === "remote") {
      throw new Error(
        "Verifikasi integritas SHA-256 tidak tersedia di browser ini untuk unduhan remote.",
      );
    }
    return;
  }
  const buffer = await blob.arrayBuffer();
  const digest = await subtle.digest("SHA-256", buffer);
  const hex = [...new Uint8Array(digest)]
    .map((byte) => byte.toString(16).padStart(2, "0"))
    .join("");
  if (hex !== descriptor.wasmSha256) {
    throw new Error("Hash SHA-256 WASM Stockfish penuh tidak cocok.");
  }
}

export async function saveEngine(engineId, options = {}) {
  const descriptor = getEngineDescriptor(engineId);
  const supported = isCacheSupported();
  if (!supported) {
    return {
      ok: false,
      status: await getEngineCacheStatus(engineId, { checkAvailability: false }),
      error: "Cache Storage tidak didukung browser ini.",
    };
  }
  if (!descriptor) {
    return {
      ok: false,
      status: await getEngineCacheStatus(engineId, { checkAvailability: false }),
      error: "Engine tidak dikenal.",
    };
  }
  const existing = await getEngineCacheStatus(engineId, { checkAvailability: false });
  if (existing.cached && options.force !== true) {
    return { ok: true, status: await getEngineCacheStatus(engineId) };
  }

  const hadExisting = existing.cached === true;
  const { signal = null, onProgress = null, allowRemote = false } = options;
  const written = [];
  const report = (progress) => {
    if (typeof onProgress !== "function") return;
    try {
      onProgress({
        engineId,
        total: descriptor.totalBytes,
        percent: Math.max(
          0,
          Math.min(100, Math.round((progress.loaded / descriptor.totalBytes) * 100)),
        ),
        ...progress,
      });
    } catch {}
  };

  try {
    if (signal?.aborted) throw abortError();
    report({ loaded: 0, phase: "worker", source: "local", label: descriptor.label });
    const workerBlob = await fetchBlob(descriptor.workerUrl.href, {
      signal,
      cache: "no-store",
      onProgress: (loaded) =>
        report({ loaded, phase: "worker", source: "local", label: descriptor.label }),
    });

    const wasmCandidates =
      engineId === "stockfish-full"
        ? [
            { url: descriptor.wasmUrl.href, source: "local" },
            ...(allowRemote === true
              ? (descriptor.remoteUrls || []).map((url) => ({
                  url,
                  source: "remote",
                }))
              : []),
          ]
        : [{ url: descriptor.wasmUrl.href, source: "local" }];
    let wasmResult = null;
    let lastError = null;
    for (const candidate of wasmCandidates) {
      if (signal?.aborted) throw abortError();
      report({
        loaded: workerBlob.size,
        phase: "wasm",
        source: candidate.source,
        label: descriptor.label,
        url: candidate.url,
      });
      try {
        const blob = await fetchBlob(candidate.url, {
          signal,
          cache: "no-store",
          onProgress: (loaded) =>
            report({
              loaded: workerBlob.size + loaded,
              phase: "wasm",
              source: candidate.source,
              label: descriptor.label,
              url: candidate.url,
            }),
        });
        await verifyWasm(blob, descriptor, candidate.source);
        wasmResult = {
          blob,
          source: candidate.source,
          url: descriptor.wasmUrl.href,
          contentType: "application/wasm",
        };
        break;
      } catch (error) {
        if (isAbortError(error)) throw error;
        lastError = error;
      }
    }
    if (!wasmResult) {
      throw new Error(
        engineId === "stockfish-full"
          ? `Stockfish penuh tidak tersedia dari aset lokal maupun unduhan on-demand.${
              lastError?.message ? ` ${lastError.message}` : ""
            }`
          : lastError?.message || "Berkas WASM engine gagal dimuat.",
      );
    }

    const workerEntry = {
      url: descriptor.workerUrl.href,
      bytes: workerBlob.size,
      blob: workerBlob,
      contentType: "text/javascript",
    };
    const wasmEntry = {
      url: wasmResult.url,
      bytes: wasmResult.blob.size,
      blob: wasmResult.blob,
      contentType: wasmResult.contentType,
    };
    const totalBytes = workerEntry.bytes + wasmEntry.bytes;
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
    for (const entry of [workerEntry, wasmEntry]) {
      await cache.put(
        entry.url,
        new Response(entry.blob, {
          status: 200,
          headers: { "Content-Type": entry.contentType },
        }),
      );
      written.push(entry.url);
    }

    const storage = globalThis.navigator?.storage;
    if (storage && typeof storage.persist === "function") {
      try {
        await storage.persist();
      } catch {}
    }

    await saveEngineMeta({
      engineId,
      version: descriptor.version,
      label: descriptor.label,
      source: wasmResult.source,
      files: [workerEntry, wasmEntry].map(({ url, bytes }) => ({ url, bytes })),
      totalBytes,
      savedAt: Date.now(),
    });
    invalidateAvailability(engineId);
    emitEngineStatus(engineId);
    return { ok: true, status: await getEngineCacheStatus(engineId) };
  } catch (error) {
    if (written.length) {
      try {
        const cache = await caches.open(ENGINE_CACHE_NAME);
        await Promise.all(written.map((url) => cache.delete(url)));
      } catch {}
    }
    if (written.length || !hadExisting) {
      try {
        await deleteEngineMeta(engineId);
      } catch {}
    }
    invalidateAvailability(engineId);
    if (written.length || !hadExisting) emitEngineStatus(engineId);
    const aborted = isAbortError(error);
    return {
      ok: false,
      aborted,
      status: await getEngineCacheStatus(engineId, {
        checkAvailability: aborted ? false : undefined,
      }),
      error: aborted ? "Unduhan dibatalkan." : error?.message || "Gagal menyimpan engine.",
    };
  }
}

export async function ensureEngineCached(engineId, options = {}) {
  const descriptor = getEngineDescriptor(engineId);
  if (!descriptor) {
    return { ok: false, status: null, error: "Engine tidak dikenal." };
  }
  const status = await getEngineCacheStatus(engineId, { force: true });
  if (status.cached) return { ok: true, status };
  if (!status.available) {
    return {
      ok: false,
      status,
      error: descriptor.remoteUrls?.length
        ? "Stockfish penuh tidak tersedia: aset lokal dan unduhan on-demand gagal dimuat."
        : "Model engine tidak tersedia di cache maupun aset lokal.",
    };
  }
  if (!status.supported) {
    if (status.source === "local") return { ok: true, status, direct: true };
    return {
      ok: false,
      status,
      error: "Cache Storage tidak didukung browser ini.",
    };
  }
  const saved = await saveEngine(engineId, {
    ...options,
    allowRemote: status.source === "remote",
  });
  if (saved.ok || saved.aborted || status.source !== "local") return saved;
  if (/Ukuran|Hash|SHA-256/i.test(saved.error || "")) return saved;
  // Cache write failed; load the local server asset directly instead.
  return { ok: true, status, direct: true };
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
  invalidateAvailability(engineId);
  emitEngineStatus(engineId);
  return getEngineCacheStatus(engineId);
}

export async function estimateStorage() {
  try {
    const storage = globalThis.navigator?.storage;
    if (storage && typeof storage.estimate === "function") {
      return await storage.estimate();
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
