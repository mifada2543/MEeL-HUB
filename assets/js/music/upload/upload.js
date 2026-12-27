/** MEeL - Media Hub Platform
 * @copyright Copyright (C) 2026 Mifada
 * @license   https://www.gnu.org/licenses/agpl-3.0.html GNU AGPL v3 */
var MEEL_UPLOAD_I18N = window.MEEL_I18N || { js: function (key, fallback, params) {
  if (!params) return fallback;
  return String(fallback).replace(/\{(\w+)\}/g, function (m, n) {
    return Object.prototype.hasOwnProperty.call(params, n) ? params[n] : m;
  });
} };
let coverManual = false;
let metadataCoverUrl = "";
function handleAudioFile(input) {
  if (!input.files || !input.files[0]) return;
  const zone = document.getElementById("audio-zone");
  const label = document.getElementById("audio-label");
  label.textContent = input.files[0].name;
  zone.classList.add("has-file");
}
function handleCoverFile(input) {
  meelPreviewImage(input, {
    preview: "cover-preview",
    iconWrap: "cover-icon-wrap",
    label: "cover-label",
    sub: "cover-sub",
    zone: "cover-zone",
    onManual: () => {
      coverManual = true;
    },
  });
}
function handleSubmit() {
  const audioInput = document.getElementById("audio-input");
  const titleInput = document.getElementById("f-title");
  const overlay = document.getElementById("upload-overlay");
  const fname = document.getElementById("overlay-filename");
  const btn = document.getElementById("btn-upload");
  if (audioInput.files[0]) {
    fname.textContent = audioInput.files[0].name;
  } else if (titleInput.value) {
    fname.textContent = titleInput.value;
  }
  btn.style.opacity = ".5";
  btn.style.pointerEvents = "none";
  overlay.classList.add("active");
  const fileSizeMB = audioInput.files[0]
    ? audioInput.files[0].size / 1024 / 1024
    : 20;
  const baseDelay = Math.max(2000, Math.min(fileSizeMB * 200, 18000));
  window.meelUploadProgress({
    phases: [
      {
        msg: MEEL_UPLOAD_I18N.js('js.upload.phase_sending', 'Mengirim file ke server…'),
        pctVal: 8,
      },
      {
        msg: MEEL_UPLOAD_I18N.js('js.upload.phase_processing_audio', 'Memproses audio…'),
        pctVal: 35,
      },
      {
        msg: MEEL_UPLOAD_I18N.js('js.upload.phase_transcode_opus', 'Transcode ke Opus…'),
        pctVal: 65,
      },
      {
        msg: MEEL_UPLOAD_I18N.js('js.upload.phase_saving_library', 'Menyimpan ke library…'),
        pctVal: 88,
      },
    ],
    baseDelay: baseDelay,
  });
  if (window.meelStartUploadHeartbeat) {
    window.meelStartUploadHeartbeat(audioInput.closest("form"));
  }
}
const audioZone = document.getElementById("audio-zone");
const audioInput = document.getElementById("audio-input");
audioZone.addEventListener("dragover", (e) => {
  e.preventDefault();
  audioZone.classList.add("drag-over");
});
audioZone.addEventListener("dragleave", () =>
  audioZone.classList.remove("drag-over"),
);
audioZone.addEventListener("drop", (e) => {
  e.preventDefault();
  audioZone.classList.remove("drag-over");
  const files = e.dataTransfer.files;
  if (files[0]) {
    const dt = new DataTransfer();
    dt.items.add(files[0]);
    audioInput.files = dt.files;
    handleAudioFile(audioInput);
  }
});
const coverZone = document.getElementById("cover-zone");
const coverInput = document.getElementById("cover-input");
coverZone.addEventListener("dragover", (e) => {
  e.preventDefault();
  coverZone.classList.add("drag-over");
});
coverZone.addEventListener("dragleave", () =>
  coverZone.classList.remove("drag-over"),
);
coverZone.addEventListener("drop", (e) => {
  e.preventDefault();
  coverZone.classList.remove("drag-over");
  const files = e.dataTransfer.files;
  if (!files[0]) return;
  const file = files[0];
  const lowerName = (file.name || "").toLowerCase();
  const looksLikeImage = (file.type && file.type.startsWith("image/")) ||
    /\.(jpe?g|png|webp|gif|avif|bmp|ico)$/.test(lowerName);
  if (!looksLikeImage) {
    if (typeof window.meelAlert === "function") {
      window.meelAlert({
        title: MEEL_UPLOAD_I18N.js('js.upload.format_unsupported', 'Format Tidak Didukung'),
        text: MEEL_UPLOAD_I18N.js('js.upload.image_formats', 'Gunakan JPEG, PNG, WebP, GIF, AVIF, BMP, atau ICO.'),
        icon: "error",
      });
    }
    return;
  }
  try {
    const dt = new DataTransfer();
    dt.items.add(file);
    coverInput.files = dt.files;
    handleCoverFile(coverInput);
  } catch (err) {
    if (typeof window.meelAlert === "function") {
      window.meelAlert({
        title: MEEL_UPLOAD_I18N.js('js.upload.paste_failed', 'Gagal Menempel File'),
        text: MEEL_UPLOAD_I18N.js('js.upload.dragdrop_cover', 'Browser ini tidak mendukung drag & drop. Klik area cover untuk memilih file.'),
        icon: "error",
      });
    }
  }
});
function metadataCoverFromBase64(b64, mime) {
  if (!b64 || typeof b64 !== "string") return null;
  const extensions = {
    "image/jpeg": "jpg",
    "image/png": "png",
    "image/webp": "webp",
    "image/gif": "gif",
    "image/avif": "avif",
    "image/bmp": "bmp",
    "image/x-ms-bmp": "bmp",
    "image/x-icon": "ico",
    "image/vnd.microsoft.icon": "ico",
  };
  let type = String(mime || "image/jpeg").toLowerCase().split(";")[0].trim();
  if (type === "image/jpg") type = "image/jpeg";
  if (!extensions[type]) type = "image/jpeg";
  const ext = extensions[type];
  try {
    const binary = atob(b64);
    const bytes = new Uint8Array(binary.length);
    for (let i = 0; i < binary.length; i++) bytes[i] = binary.charCodeAt(i);
    return { data: bytes, mimeType: type, name: "cover-from-metadata." + ext };
  } catch (err) {
    return null;
  }
}
async function requestServerAudioMetadata(file) {
  const formData = new FormData();
  formData.append("audio", file);
  const csrfInput = document.querySelector('input[name="csrf_token"]');
  if (csrfInput && csrfInput.value) {
    formData.append("csrf_token", csrfInput.value);
  }
  let res;
  try {
    res = await fetch("../api/auto-metadata", {
      method: "POST",
      body: formData,
    });
  } catch (err) {
    const error = new Error("metadata connection failed");
    error.code = "metadata_connection";
    throw error;
  }
  let data = null;
  try {
    data = await res.json();
  } catch (err) {
    data = null;
  }
  if (!data || typeof data !== "object") {
    return {
      status: "error",
      message: MEEL_UPLOAD_I18N.js('js.upload.invalid_response', 'Respons server tidak valid ({status}).', { status: res.status }),
    };
  }
  return data;
}
function applyMetadataCover(cover) {
  if (!cover || !cover.data || cover.data.length === 0) return false;
  const file = new File([cover.data], cover.name || "cover-from-metadata.jpg", {
    type: cover.mimeType || "image/jpeg",
  });
  const dt = new DataTransfer();
  dt.items.add(file);
  const coverInput = document.getElementById("cover-input");
  coverInput.files = dt.files;
  const preview = document.getElementById("cover-preview");
  const iconWrap = document.getElementById("cover-icon-wrap");
  const label = document.getElementById("cover-label");
  const sub = document.getElementById("cover-sub");
  const zone = document.getElementById("cover-zone");
  if (metadataCoverUrl && typeof URL.revokeObjectURL === "function") {
    URL.revokeObjectURL(metadataCoverUrl);
  }
  metadataCoverUrl = URL.createObjectURL(file);
  preview.src = metadataCoverUrl;
  preview.style.display = "block";
  if (iconWrap) iconWrap.style.display = "none";
  if (label) label.textContent = MEEL_UPLOAD_I18N.js('js.upload.cover_from_metadata', 'Cover dari metadata');
  if (sub) sub.textContent = "";
  if (zone) zone.classList.add("has-file");
  return true;
}
async function autoFillMetadata() {
  const audioInput = document.getElementById("audio-input");
  if (!audioInput.files || !audioInput.files[0]) {
    Swal.fire({
      title: MEEL_UPLOAD_I18N.js('js.upload.pick_first', 'Pilih file dulu!'),
      text: MEEL_UPLOAD_I18N.js('js.upload.pick_audio_first', 'Silakan pilih file audio terlebih dahulu sebelum menggunakan Auto-fill.'),
      icon: "warning",
      confirmButtonText: MEEL_UPLOAD_I18N.js('js.upload.got_it', 'Mengerti'),
      confirmButtonColor: "#c2410c",
      background: "#0e1118",
      color: "#fff",
    });
    return;
  }
  const btn = document.getElementById("btn-auto-meta");
  btn.disabled = true;
  btn.innerHTML = '<div class="auto-spinner"></div> ' + MEEL_UPLOAD_I18N.js('js.upload.processing', 'Memproses...');
  try {
    const data = await requestServerAudioMetadata(audioInput.files[0]);
    if (data.status !== "success") {
      Swal.fire({
        title: MEEL_UPLOAD_I18N.js('js.upload.failed', 'Gagal'),
        text: data.message || MEEL_UPLOAD_I18N.js('js.upload.cannot_read_metadata', 'Tidak dapat membaca metadata dari file ini.'),
        icon: "error",
        confirmButtonText: MEEL_UPLOAD_I18N.js('js.upload.got_it', 'Mengerti'),
        confirmButtonColor: "#c2410c",
        background: "#0e1118",
        color: "#fff",
      });
      return;
    }
    const meta = {
      title: String(data.title || "").trim(),
      artist: String(data.artist || "").trim(),
      album: String(data.album || "").trim(),
      description: String(data.description || "").trim(),
      cover: metadataCoverFromBase64(data.cover, data.cover_mime),
    };
    const values = {
      title: String(meta.title || "").trim(),
      artist: String(meta.artist || "").trim(),
      album: String(meta.album || "").trim(),
      description: String(meta.description || "").trim(),
    };
    const targets = {
      title: "f-title",
      artist: "f-artist",
      album: "f-album",
      description: "f-desc",
    };
    const filled = [];
    Object.keys(targets).forEach((key) => {
      const el = document.getElementById(targets[key]);
      if (!el || el.value.trim() !== "" || values[key] === "") return;
      el.value = values[key];
      filled.push(key);
    });
    const hasCover = Boolean(meta.cover && meta.cover.data && meta.cover.data.length > 0);
    if (hasCover && !coverManual) {
      try {
        applyMetadataCover(meta.cover);
      } catch (err) {
        console.error("Cover apply error:", err);
      }
    }
    if (filled.length === 0 && !hasCover) {
      Swal.fire({
        title: MEEL_UPLOAD_I18N.js('js.upload.metadata_not_found', 'Metadata tidak ditemukan'),
        text: MEEL_UPLOAD_I18N.js('js.upload.audio_no_metadata', 'File ini tidak memiliki metadata ID3/FLAC/XMP yang bisa dibaca.'),
        icon: "info",
        confirmButtonText: MEEL_UPLOAD_I18N.js('js.upload.got_it', 'Mengerti'),
        confirmButtonColor: "#c2410c",
        background: "#0e1118",
        color: "#fff",
      });
    } else {
      Swal.fire({
        title: filled.length > 0 ? MEEL_UPLOAD_I18N.js('js.upload.metadata_found', 'Metadata ditemukan!') : MEEL_UPLOAD_I18N.js('js.upload.cover_found', 'Cover ditemukan!'),
        text: filled.length > 0
          ? MEEL_UPLOAD_I18N.js('js.upload.audio_autofilled', 'Formulir telah diisi otomatis dari metadata file audio.')
          : MEEL_UPLOAD_I18N.js('js.upload.cover_from_audio', 'Cover art diambil dari metadata file audio.'),
        icon: "success",
        confirmButtonColor: "#c2410c",
        background: "#0e1118",
        color: "#fff",
        timer: 2000,
        showConfirmButton: false,
      });
    }
  } catch (err) {
    console.error("Auto-metadata error:", err);
    const isConnection = Boolean(err && err.code === "metadata_connection");
    Swal.fire({
      title: MEEL_UPLOAD_I18N.js('js.upload.error_title', 'Kesalahan'),
      text: isConnection
        ? MEEL_UPLOAD_I18N.js('js.upload.metadata_connection_error', 'Terjadi kesalahan koneksi saat memproses metadata.')
        : MEEL_UPLOAD_I18N.js('js.upload.cannot_read_metadata', 'Tidak dapat membaca metadata dari file ini.'),
      icon: "error",
      confirmButtonText: MEEL_UPLOAD_I18N.js('js.upload.got_it', 'Mengerti'),
      confirmButtonColor: "#c2410c",
      background: "#0e1118",
      color: "#fff",
    });
  } finally {
    btn.disabled = false;
    btn.innerHTML =
      '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 4V2"/><path d="M15 16V8"/><path d="M9 10V2"/><path d="M9 22V16"/><path d="M12 10h.01"/><path d="M12 16h.01"/></svg> Auto';
  }
}

/* reference build: MEeL-C10H12N2O [fa7111cce7aceadc] */