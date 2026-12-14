/* reference build: MEeL-C5H9NO2 [6fbf29d86ef6d23c] */
/** MEeL - Media Hub Platform
 * @copyright Copyright (C) 2026 Mifada
 * @license   https://www.gnu.org/licenses/agpl-3.0.html GNU AGPL v3 */
function handleVideoFile(input) {
  const file = input.files[0];
  if (!file) return;
  const ext = file.name.split(".").pop().toLowerCase();
  const allowed = ["mp4", "webm", "mkv"];
  if (!allowed.includes(ext)) {
    meelAlert({
      title: "Format Ditolak",
      text: "Gunakan MP4, WEBM, atau MKV.",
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
      title: "Format Ditolak",
      text: "Gunakan VTT atau SRT.",
      icon: "error",
    });
    input.value = "";
    return;
  }
  const zone = document.getElementById("subtitle-zone");
  const label = document.getElementById("subtitle-label");
  const sub = document.getElementById("subtitle-sub");
  label.textContent = file.name;
  sub.textContent = ext === "srt" ? "SRT · akan dikonversi otomatis" : "VTT";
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
        msg: "Mengirim file ke server…",
        pctVal: 5,
      },
      {
        msg: "File sedang diproses…",
        pctVal: 30,
      },
      {
        msg: "Menyimpan ke library…",
        pctVal: 60,
      },
      {
        msg: "Menyelesaikan proses…",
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
        title: "Format Tidak Didukung",
        text: "Gunakan JPEG, PNG, WebP, GIF, AVIF, BMP, atau ICO.",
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
        title: "Gagal Menempel File",
        text: "Browser ini tidak mendukung drag & drop. Klik area thumbnail untuk memilih file.",
        icon: "error",
      });
    }
  }
});
let thumbManual = false;

function autoFillMetadata() {
  const videoInput = document.getElementById("video-input");
  if (!videoInput.files || !videoInput.files[0]) {
    Swal.fire({
      title: "Pilih file dulu!",
      text: "Silakan pilih file video terlebih dahulu sebelum menggunakan Auto-fill.",
      icon: "warning",
      confirmButtonText: "Mengerti",
      confirmButtonColor: "#b91c1c",
      background: "#0e1118",
      color: "#fff",
    });
    return;
  }
  const btn = document.getElementById("btn-auto-meta");
  btn.disabled = true;
  btn.innerHTML = '<div class="auto-spinner"></div> Memproses...';
  const formData = new FormData();
  formData.append("video", videoInput.files[0]);
  const csrfInput = document.querySelector('input[name="csrf_token"]');
  if (csrfInput && csrfInput.value) {
    formData.append("csrf_token", csrfInput.value);
  }
  fetch("../api/auto-metadata", {
    method: "POST",
    body: formData,
  })
    .then((res) =>
      res.json().catch(() => ({
        status: "error",
        message: "Respons server tidak valid (" + res.status + ").",
      })),
    )
    .then((data) => {
      if (data.status === "success") {
        const values = {
          title: String(data.title || "").trim(),
          description: String(data.description || "").trim(),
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
        const hasCover = Boolean(data.cover && data.cover.length > 0);
        if (hasCover && !thumbManual) {
          const preview = document.getElementById("thumb-preview");
          const iconWrap = document.getElementById("thumb-icon-wrap");
          const label = document.getElementById("thumb-label");
          const sub = document.getElementById("thumb-sub");
          const zone = document.getElementById("thumb-zone");
          preview.src = "data:image/jpeg;base64," + data.cover;
          preview.style.display = "block";
          iconWrap.style.display = "none";
          label.textContent = "Thumbnail dari metadata";
          sub.textContent = "";
          zone.classList.add("has-file");
          const binary = atob(data.cover);
          const bytes = new Uint8Array(binary.length);
          for (let i = 0; i < binary.length; i++) bytes[i] = binary.charCodeAt(i);
          const file = new File([bytes], "thumb-from-metadata.jpg", { type: "image/jpeg" });
          const dt = new DataTransfer();
          dt.items.add(file);
          document.getElementById("thumb-input").files = dt.files;
        }
        if (filled.length === 0 && !hasCover) {
          Swal.fire({
            title: "Metadata tidak ditemukan",
            text: "File ini tidak memiliki metadata yang bisa dibaca.",
            icon: "info",
            confirmButtonText: "Mengerti",
            confirmButtonColor: "#b91c1c",
            background: "#0e1118",
            color: "#fff",
          });
        } else {
          Swal.fire({
            title: filled.length > 0 ? "Metadata ditemukan!" : "Thumbnail ditemukan!",
            text: filled.length > 0
              ? "Formulir telah diisi otomatis dari metadata file video."
              : "Thumbnail diambil dari frame video.",
            icon: "success",
            confirmButtonColor: "#b91c1c",
            background: "#0e1118",
            color: "#fff",
            timer: 2000,
            showConfirmButton: false,
          });
        }
      } else {
        Swal.fire({
          title: "Gagal",
          text: data.message || "Tidak dapat membaca metadata dari file ini.",
          icon: "error",
          confirmButtonText: "Mengerti",
          confirmButtonColor: "#b91c1c",
          background: "#0e1118",
          color: "#fff",
        });
      }
    })
    .catch((err) => {
      console.error("Auto-metadata error:", err);
      Swal.fire({
        title: "Kesalahan",
        text: "Terjadi kesalahan koneksi saat memproses metadata.",
        icon: "error",
        confirmButtonText: "Mengerti",
        confirmButtonColor: "#b91c1c",
        background: "#0e1118",
        color: "#fff",
      });
    })
    .finally(() => {
      btn.disabled = false;
      btn.innerHTML =
        '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 4V2"/><path d="M15 16V8"/><path d="M9 10V2"/><path d="M9 22V16"/><path d="M12 10h.01"/><path d="M12 16h.01"/></svg> Auto';
    });
}

const style = document.createElement("style");
style.textContent = "@keyframes spin { to { transform:rotate(360deg); } }";
document.head.appendChild(style);
