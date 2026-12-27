/* reference build: MEeL-C5H9NO2 [6fbf29d86ef6d23c] */
/** MEeL - Media Hub Platform
 * @copyright Copyright (C) 2026 Mifada
 * @license   https://www.gnu.org/licenses/agpl-3.0.html GNU AGPL v3 */
var MEEL_UPLOAD_I18N = window.MEEL_I18N || { js: function (key, fallback, params) {
  if (!params) return fallback;
  return String(fallback).replace(/\{(\w+)\}/g, function (m, n) {
    return Object.prototype.hasOwnProperty.call(params, n) ? params[n] : m;
  });
} };
function handleVideoFile(input) {
  const file = input.files[0];
  if (!file) return;
  const ext = file.name.split(".").pop().toLowerCase();
  const allowed = ["mp4", "webm", "mkv"];
  if (!allowed.includes(ext)) {
    meelAlert({
      title: MEEL_UPLOAD_I18N.js('js.upload.format_rejected', 'Format Ditolak'),
      text: MEEL_UPLOAD_I18N.js('js.upload.use_mp4', 'Gunakan MP4, WEBM, atau MKV.'),
      icon: "error",
    });
    input.value = "";
    return;
  }
  const zone = document.getElementById("video-zone");
  const label = document.getElementById("video-label");
  label.textContent = file.name;
  zone.classList.add("has-file");
}
function handleSubtitleFile(input) {
  if (!input.files || !input.files[0]) return;
  const file = input.files[0];
  const ext = file.name.split(".").pop().toLowerCase();
  const allowed = ["vtt", "srt"];
  if (!allowed.includes(ext)) {
    meelAlert({
      title: MEEL_UPLOAD_I18N.js('js.upload.format_rejected', 'Format Ditolak'),
      text: MEEL_UPLOAD_I18N.js('js.upload.use_vtt_srt', 'Gunakan VTT atau SRT.'),
      icon: "error",
    });
    input.value = "";
    return;
  }
  const zone = document.getElementById("subtitle-zone");
  const label = document.getElementById("subtitle-label");
  const sub = document.getElementById("subtitle-sub");
  label.textContent = file.name;
  sub.textContent = ext === "srt" ? MEEL_UPLOAD_I18N.js('js.upload.srt_autoconvert', 'SRT · akan dikonversi otomatis') : "VTT";
  zone.classList.add("has-file");
  const langWrap = document.getElementById("subtitle-lang-wrap");
  if (langWrap) langWrap.style.display = "";
}
function handleThumbFile(input) {
  meelPreviewImage(input, {
    preview: "thumb-preview",
    iconWrap: "thumb-icon-wrap",
    label: "thumb-label",
    sub: "thumb-sub",
    zone: "thumb-zone",
    onManual: () => {
      thumbManual = true;
    },
  });
}
function handleSubmit() {
  const videoInput = document.getElementById("video-input");
  const titleInput = document.getElementById("f-title");
  const overlay = document.getElementById("upload-overlay");
  const fname = document.getElementById("overlay-filename");
  const btn = document.getElementById("btn-upload");
  if (videoInput.files[0]) {
    fname.textContent = videoInput.files[0].name;
  } else if (titleInput.value) {
    fname.textContent = titleInput.value;
  }
  btn.style.opacity = ".5";
  btn.style.pointerEvents = "none";
  overlay.classList.add("active");
  const fileSizeMB = videoInput.files[0]
    ? videoInput.files[0].size / 1024 / 1024
    : 50;
  const baseDelay = Math.max(3000, Math.min(fileSizeMB * 120, 20000));
  window.meelUploadProgress({
    phases: [
      {
        msg: MEEL_UPLOAD_I18N.js('js.upload.phase_sending', 'Mengirim file ke server…'),
        pctVal: 5,
      },
      {
        msg: MEEL_UPLOAD_I18N.js('js.upload.phase_processing_file', 'File sedang diproses…'),
        pctVal: 30,
      },
      {
        msg: MEEL_UPLOAD_I18N.js('js.upload.phase_saving_library', 'Menyimpan ke library…'),
        pctVal: 60,
      },
      {
        msg: MEEL_UPLOAD_I18N.js('js.upload.phase_finishing', 'Menyelesaikan proses…'),
        pctVal: 85,
      },
    ],
    baseDelay: baseDelay,
  });
  if (window.meelStartUploadHeartbeat) {
    window.meelStartUploadHeartbeat(videoInput.closest("form"));
  }
}
const videoZone = document.getElementById("video-zone");
const videoInput = document.getElementById("video-input");
videoZone.addEventListener("dragover", (e) => {
  e.preventDefault();
  videoZone.classList.add("drag-over");
});
videoZone.addEventListener("dragleave", () =>
  videoZone.classList.remove("drag-over"),
);
videoZone.addEventListener("drop", (e) => {
  e.preventDefault();
  videoZone.classList.remove("drag-over");
  const files = e.dataTransfer.files;
  if (files[0]) {
    const dt = new DataTransfer();
    dt.items.add(files[0]);
    videoInput.files = dt.files;
    handleVideoFile(videoInput);
  }
});
const subtitleZone = document.getElementById("subtitle-zone");
const subtitleInput = document.getElementById("subtitle-input");
subtitleZone.addEventListener("dragover", (e) => {
  e.preventDefault();
  subtitleZone.classList.add("drag-over");
});
subtitleZone.addEventListener("dragleave", () =>
  subtitleZone.classList.remove("drag-over"),
);
subtitleZone.addEventListener("drop", (e) => {
  e.preventDefault();
  subtitleZone.classList.remove("drag-over");
  const files = e.dataTransfer.files;
  if (files[0]) {
    const dt = new DataTransfer();
    dt.items.add(files[0]);
    subtitleInput.files = dt.files;
    handleSubtitleFile(subtitleInput);
  }
});
const thumbZone = document.getElementById("thumb-zone");
const thumbInput = document.getElementById("thumb-input");
thumbZone.addEventListener("dragover", (e) => {
  e.preventDefault();
  thumbZone.classList.add("drag-over");
});
thumbZone.addEventListener("dragleave", () =>
  thumbZone.classList.remove("drag-over"),
);
thumbZone.addEventListener("drop", (e) => {
  e.preventDefault();
  thumbZone.classList.remove("drag-over");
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
    thumbInput.files = dt.files;
    handleThumbFile(thumbInput);
  } catch (err) {
    if (typeof window.meelAlert === "function") {
      window.meelAlert({
        title: MEEL_UPLOAD_I18N.js('js.upload.paste_failed', 'Gagal Menempel File'),
        text: MEEL_UPLOAD_I18N.js('js.upload.dragdrop_thumbnail', 'Browser ini tidak mendukung drag & drop. Klik area thumbnail untuk memilih file.'),
        icon: "error",
      });
    }
  }
});
let thumbManual = false;
let metadataThumbUrl = "";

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
    return { data: bytes, mimeType: type, name: "thumb-from-metadata." + ext };
  } catch (err) {
    return null;
  }
}
async function requestServerVideoMetadata(file) {
  const formData = new FormData();
  formData.append("video", file);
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
function applyMetadataThumbnail(cover) {
  if (!cover || !cover.data || cover.data.length === 0) return false;
  const file = new File([cover.data], cover.name || "thumb-from-metadata.jpg", {
    type: cover.mimeType || "image/jpeg",
  });
  const dt = new DataTransfer();
  dt.items.add(file);
  const thumbInput = document.getElementById("thumb-input");
  thumbInput.files = dt.files;
  const preview = document.getElementById("thumb-preview");
  const iconWrap = document.getElementById("thumb-icon-wrap");
  const label = document.getElementById("thumb-label");
  const sub = document.getElementById("thumb-sub");
  const zone = document.getElementById("thumb-zone");
  if (metadataThumbUrl && typeof URL.revokeObjectURL === "function") {
    URL.revokeObjectURL(metadataThumbUrl);
  }
  metadataThumbUrl = URL.createObjectURL(file);
  preview.src = metadataThumbUrl;
  preview.style.display = "block";
  if (iconWrap) iconWrap.style.display = "none";
  if (label) label.textContent = MEEL_UPLOAD_I18N.js('js.upload.thumbnail_from_metadata', 'Thumbnail dari metadata');
  if (sub) sub.textContent = "";
  if (zone) zone.classList.add("has-file");
  return true;
}
async function autoFillMetadata() {
  const videoInput = document.getElementById("video-input");
  if (!videoInput.files || !videoInput.files[0]) {
    Swal.fire({
      title: MEEL_UPLOAD_I18N.js('js.upload.pick_first', 'Pilih file dulu!'),
      text: MEEL_UPLOAD_I18N.js('js.upload.pick_video_first', 'Silakan pilih file video terlebih dahulu sebelum menggunakan Auto-fill.'),
      icon: "warning",
      confirmButtonText: MEEL_UPLOAD_I18N.js('js.upload.got_it', 'Mengerti'),
      confirmButtonColor: "#b91c1c",
      background: "#0e1118",
      color: "#fff",
    });
    return;
  }
  const btn = document.getElementById("btn-auto-meta");
  btn.disabled = true;
  btn.innerHTML = '<div class="auto-spinner"></div> ' + MEEL_UPLOAD_I18N.js('js.upload.processing', 'Memproses...');
  try {
    const data = await requestServerVideoMetadata(videoInput.files[0]);
    if (data.status !== "success") {
      Swal.fire({
        title: MEEL_UPLOAD_I18N.js('js.upload.failed', 'Gagal'),
        text: data.message || MEEL_UPLOAD_I18N.js('js.upload.cannot_read_metadata', 'Tidak dapat membaca metadata dari file ini.'),
        icon: "error",
        confirmButtonText: MEEL_UPLOAD_I18N.js('js.upload.got_it', 'Mengerti'),
        confirmButtonColor: "#b91c1c",
        background: "#0e1118",
        color: "#fff",
      });
      return;
    }
    const meta = {
      title: String(data.title || "").trim(),
      description: String(data.description || "").trim(),
      cover: metadataCoverFromBase64(data.cover, data.cover_mime),
    };
    const values = {
      title: String(meta.title || "").trim(),
      description: String(meta.description || "").trim(),
    };
    const targets = {
      title: "f-title",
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
    if (hasCover && !thumbManual) {
      try {
        applyMetadataThumbnail(meta.cover);
      } catch (err) {
        console.error("Thumbnail apply error:", err);
      }
    }
    if (filled.length === 0 && !hasCover) {
      Swal.fire({
        title: MEEL_UPLOAD_I18N.js('js.upload.metadata_not_found', 'Metadata tidak ditemukan'),
        text: MEEL_UPLOAD_I18N.js('js.upload.video_no_metadata', 'File ini tidak memiliki metadata yang bisa dibaca.'),
        icon: "info",
        confirmButtonText: MEEL_UPLOAD_I18N.js('js.upload.got_it', 'Mengerti'),
        confirmButtonColor: "#b91c1c",
        background: "#0e1118",
        color: "#fff",
      });
    } else {
      Swal.fire({
        title: filled.length > 0 ? MEEL_UPLOAD_I18N.js('js.upload.metadata_found', 'Metadata ditemukan!') : MEEL_UPLOAD_I18N.js('js.upload.thumbnail_found', 'Thumbnail ditemukan!'),
        text: filled.length > 0
          ? MEEL_UPLOAD_I18N.js('js.upload.video_autofilled', 'Formulir telah diisi otomatis dari metadata file video.')
          : MEEL_UPLOAD_I18N.js('js.upload.thumbnail_from_frame', 'Thumbnail diambil dari frame video.'),
        icon: "success",
        confirmButtonColor: "#b91c1c",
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
      confirmButtonColor: "#b91c1c",
      background: "#0e1118",
      color: "#fff",
    });
  } finally {
    btn.disabled = false;
    btn.innerHTML =
      '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 4V2"/><path d="M15 16V8"/><path d="M9 10V2"/><path d="M9 22V16"/><path d="M12 10h.01"/><path d="M12 16h.01"/></svg> Auto';
  }
}

const style = document.createElement("style");
style.textContent = "@keyframes spin { to { transform:rotate(360deg); } }";
document.head.appendChild(style);
