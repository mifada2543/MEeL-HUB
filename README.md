# MEeL-HUB

<div align="center">

**🇮🇩 Indonesia** · [🇬🇧 English](README-en.md)

</div>

<div align="center">
  <img src="assets/MEeL.png" alt="MEeL Logo" width="120" height="120"/>
  <br><br>
  <strong>Platform media pribadi — self-hosted, open source, tanpa biaya langganan.</strong>
  <br>
  <sub>Video streaming, musik, e-book, dan penyimpanan file — semuanya dari server Anda sendiri. <a href="docs/id/arcade/index.md">Arcade</a> tersedia sebagai ekstensi terpisah.</sub>
  <br><br>

[![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?style=flat-square&logo=php&logoColor=white)](https://www.php.net/)
[![MySQL](https://img.shields.io/badge/MySQL-5.7%2B-4479A1?style=flat-square&logo=mysql&logoColor=white)](https://www.mysql.com/)
[![FFmpeg](https://img.shields.io/badge/FFmpeg-n6.1.1%20%28bundled%29-007808?style=flat-square&logo=ffmpeg&logoColor=white)](tools/ffmpeg-lite)
[![License: AGPL v3](https://img.shields.io/badge/License-AGPLv3-blue?style=flat-square)](LICENSE)
[![CI](https://github.com/mifada2543/MEeL-HUB/actions/workflows/ci.yml/badge.svg)](https://github.com/mifada2543/MEeL-HUB/actions/workflows/ci.yml)
[![GitHub Stars](https://img.shields.io/github/stars/mifada2543/MEeL-HUB?style=social)](https://github.com/mifada2543/MEeL-HUB)

</div>
<div align="center">
  <a href="https://github.com/mifada2543/MEeL-HUB">
    <img src="assets/og-image.png" alt="MEeL-HUB — media hub pribadi berbasis PHP & MySQL untuk streaming video HLS, musik lossless, buku digital, dan cloud drive" width="100%"/>
  </a>
</div>

<table>
  <tr>
    <td align="center"><strong>Beranda HUB</strong></td>
    <td align="center"><strong>Koleksi Video</strong></td>
    <td align="center"><strong>Music Discovery</strong></td>
  </tr>
  <tr>
    <td><img src="assets/img/screen-hub-home.webp" alt="Beranda MEeL HUB" width="100%" loading="lazy"/></td>
    <td><img src="assets/img/screen-video-library.webp" alt="Halaman koleksi video MEeL" width="100%" loading="lazy"/></td>
    <td><img src="assets/img/screen-music-library.webp" alt="Halaman penemuan musik MEeL" width="100%" loading="lazy"/></td>
  </tr>
</table>

---

## 📑 Daftar Isi

- [📸 Galeri Screenshot](#-galeri-screenshot)
- [✨ Fitur](#-fitur)
- [📋 Prasyarat](#-prasyarat)
- [⚡ Quick Start](#-quick-start)
- [🛠 Tech Stack](#-tech-stack)
- [📁 Struktur Proyek](#-struktur-proyek)
- [📚 Dokumentasi](#-dokumentasi)
- [🧪 Testing](#-testing)
- [👥 Role-Based Access Control](#-role-based-access-control)
- [🤝 Contributing](#-contributing)
- [🔐 Keamanan](#-keamanan)
- [📄 License](#-license)
- [⚠️ Disclaimer](#-disclaimer)
- [📬 Kontak](#-kontak)

---

## 📸 Galeri Screenshot

Semua halaman di bawah ini dapat dibuka **tanpa login** (mode tamu). Gambar diambil langsung dari instance MEeL yang sedang berjalan, sehingga tampilan di README selalu sesuai dengan kode yang aktif.

<details>
<summary><strong>🖼️ Lihat 15 screenshot lainnya (18 total)</strong></summary>

<h3 align="center">🎬 Video</h3>

<table>
  <tr>
    <td><img src="assets/img/screen-video-library-light.webp" alt="Koleksi video MEeL dalam mode terang" width="100%" loading="lazy"/></td>
    <td><img src="assets/img/screen-video-player.webp" alt="Pemutar video MEeL dengan streaming HLS" width="100%" loading="lazy"/></td>
    <td><img src="assets/img/screen-video-player-2.webp" alt="Pemutar video MEeL" width="100%" loading="lazy"/></td>
  </tr>
  <tr>
    <td><img src="assets/img/screen-video-player-3.webp" alt="Pemutar video MEeL" width="100%" loading="lazy"/></td>
    <td><img src="assets/img/screen-guide.webp" alt="Halaman panduan penggunaan MEeL" width="100%" loading="lazy"/></td>
    <td><img src="assets/img/screen-changelog.webp" alt="Halaman catatan perubahan MEeL" width="100%" loading="lazy"/></td>
  </tr>
</table>

<h3 align="center">🎵 Musik & Akun</h3>

<table>
  <tr>
    <td><img src="assets/img/screen-music-library-light.webp" alt="Music discovery MEeL dalam mode terang" width="100%" loading="lazy"/></td>
    <td><img src="assets/img/screen-music-player.webp" alt="Pemutar musik MEeL dengan visualizer WebAudio" width="100%" loading="lazy"/></td>
    <td><img src="assets/img/screen-auth-login.webp" alt="Halaman masuk MEeL" width="100%" loading="lazy"/></td>
  </tr>
  <tr>
    <td><img src="assets/img/screen-auth-register.webp" alt="Halaman pendaftaran MEeL" width="100%" loading="lazy"/></td>
    <td><img src="assets/img/screen-profile.webp" alt="Halaman profil pengguna MEeL" width="100%" loading="lazy"/></td>
    <td><img src="assets/img/screen-error-404.webp" alt="Halaman kesalahan 404 MEeL" width="100%" loading="lazy"/></td>
  </tr>
</table>

<h3 align="center">🖥️ Sistem</h3>

<table>
  <tr>
    <td><img src="assets/img/screen-hub-home-light.webp" alt="Beranda MEeL HUB dalam mode terang" width="100%" loading="lazy"/></td>
    <td><img src="assets/img/screen-landing.webp" alt="Landing page MEeL" width="100%" loading="lazy"/></td>
    <td><img src="assets/img/screen-docs.webp" alt="Halaman dokumentasi MEeL" width="100%" loading="lazy"/></td>
  </tr>
</table>

</details>

---

## ✨ Fitur

<table>
  <tr>
    <td width="50%">
      <h3>🎬 Video</h3>
      <p>Pemain video berbasis HLS adaptive streaming. Mendukung subtitle, pemilihan resolusi, picture-in-picture, resume otomatis, pratinjau thumbnail, pratinjau video HLS dari kartu koleksi, penanda <strong>Sedang diputar</strong> dengan mini-player yang sinkron antarkartu, permintaan &amp; verifikasi perbaikan video (HEVC, rantai QSV/VAAPI/CPU, antrean job), countdown auto-next, ambient glow, dan pemulihan koneksi.</p>
    </td>
    <td width="50%">
      <h3>🎵 Musik</h3>
      <p>Pemutar audio untuk MP3, FLAC, OGG, M4A dengan visualizer WebAudio. Lirik karaoke real-time dengan sinkronisasi timestamp (LRC). Pembuatan playlist, antrean cerdas, mini-player persisten di bagian bawah layar.</p>
    </td>
  </tr>
  <tr>
    <td width="50%">
      <h3>📚 Buku</h3>
      <p>Pembaca manga (ZIP/CBZ) dan PDF langsung di peramban. Thumbnail dihasilkan otomatis saat unggah, metadata terkelola dengan baik, antarmuka baca yang bersih.</p>
    </td>
    <td width="50%">
      <h3>☁️ Cloud Drive</h3>
      <p>Penyimpanan file dengan direktori publik dan privat. Kuota per anggota, penyaringan otomatis berdasarkan tipe, pratinjau di peramban, validasi magic bytes.</p>
    </td>
  </tr>
  <tr>
    <td colspan="2">
      <h3>🕹️ Arcade <sup>(ekstensi terpisah)</sup></h3>
      <p>
        10 mini-game: <strong>Miku &amp; Teto Run</strong> · <strong>Catur</strong> (multiplayer) · <strong>Snake</strong> · <strong>2048</strong> · <strong>Tetris</strong> · <strong>Breakout</strong> · <strong>Simon Says</strong> · <strong>Ludo</strong> · <strong>MEeL!Mania</strong> (rhythm) · <strong>Tangkap Pukul</strong>
        <br><sub>Ekstensi opsional — diinstal terpisah dari HUB. Lihat <a href="docs/id/arcade/index.md">Panduan Arcade</a>.</sub>
      </p>
    </td>
  </tr>
</table>

**Fitur tambahan:** Dashboard admin · Transcoder · Pengunduh video dari URL (yt-dlp) · Backfill metadata pencarian · Komentar & obrolan · Like/dislike · Profil pengguna · Mode terang/gelap · PWA offline · MFA (TOTP) · Jejak audit · Sistem kuota MEeLCoin · Pembatasan laju

> 🔒 **Tanpa framework** — router, autoloader, dan proxy validasi anti-SSRF semuanya dikembangkan secara mandiri. Lihat [docs/id/security.md](docs/id/security.md) untuk informasi lebih lanjut.

---

## 📋 Prasyarat

| Komponen       | Minimum                                                                                                              |
| -------------- | -------------------------------------------------------------------------------------------------------------------- |
| **PHP**        | 8.2+ dengan ekstensi `mysqli`, `pdo_mysql`, `fileinfo`, `mbstring`, `intl`, `gd`, `zip`, `xml`, dan `curl`            |
| **Database**   | MySQL 5.7+ / MariaDB 10.2+ dengan encoding `utf8mb4`                                                                 |
| **Web server** | Apache 2.4+ dengan `mod_rewrite` dan `mod_headers`                                                                   |
| **Media**      | `ffmpeg-lite` 6.1.1 (bundled di `tools/ffmpeg-lite`) · `yt-dlp` untuk pengunduhan dari URL                           |
| **AI (opsional)** | `llama-server` b12774 via `./install.sh --with-ai=auto\|cpu\|vulkan` — binary diunduh dari `tools/llama/manifest.json`, tidak ikut ZIP |
| **Sumber daya** | RAM 2 GB (4 GB+ untuk transcoding) · ruang penyimpanan 10 GB+                                                        |

> `install.sh` memasang dan memverifikasi seluruh dependensi di atas secara otomatis.

---

## ⚡ Quick Start

```bash
git clone https://github.com/mifada2543/MEeL-HUB.git MEeL
cd MEeL
chmod +x install.sh
./install.sh
```

Satu perintah untuk menyiapkan semuanya — basis data, konfigurasi, folder penyimpanan, Apache, migrasi, dan verifikasi.

> 🖥️ Target utama Linux (diuji di Ubuntu/Debian). Windows/macOS didukung lewat XAMPP/LAMPP dengan keterbatasan — lihat [OS yang Direkomendasikan](docs/id/installation.md#os-yang-direkomendasikan).

Installer menampilkan **pemeriksaan lingkungan** dan **rencana instalasi** sebelum mengubah sistem. Setelah disetujui, setiap tahap berjalan dengan status `RUNNING`/`DONE`/`FAILED` dan durasi. Log tersimpan di `logs/installation/`. Jika gagal, lanjutkan dengan `./install.sh --resume`.

Mode lain: `./install.sh --advanced` (kontrol teknis), `--dry-run` (tanpa perubahan), `--no-color`.

<details>
<summary><strong>Instalasi manual (7 langkah)</strong></summary>

```bash
# 1. Clone
git clone https://github.com/mifada2543/MEeL-HUB.git MEeL && cd MEeL

# 2. Database
mysql -u root -p -e "CREATE DATABASE MEeL DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;"
mysql -u root -p MEeL < database/schema.sql

# 3. Konfigurasi
cp auth/settings.example.php auth/settings.php
cp auth/config.example.php auth/config.php
# Edit auth/settings.php — isi kredensial DB & set MEEL_HDD_BASE

# 4. Storage
mkdir -p data_drive/public data_drive/private_admins temp profile/upload \
         music/upload/file music/upload/thumbnail \
         books/upload/manga books/upload/pdf books/upload/thumbnail
sudo chown -R www-data:www-data data_drive temp profile/upload music/upload books/upload

# 5. Apache
sudo a2enmod rewrite headers && sudo systemctl restart apache2

# 6. Migrasi
php database/migrate.php

# 7. Verifikasi
php tools/check_deploy.php
```

</details>

> 📖 [Panduan instalasi lengkap](docs/id/installation.md) · [English](docs/en/installation.md)

---

## 🛠 Tech Stack

|              |                                               |
| ------------ | --------------------------------------------- |
| **Backend**  | PHP 8.2+ · MySQL/MariaDB · Apache             |
| **Frontend** | TailwindCSS · HTMX · Vanilla JS               |
| **Media**    | Plyr.js · HLS.js · FFmpeg · yt-dlp            |
| **Testing**  | PHPUnit 9.6 · GitHub Actions CI               |
| **Keamanan** | CSRF · Rate Limiting · MFA · Audit Log · RBAC |
| **Lainnya**  | PWA · Service Worker · Class-Map Autoloader   |

---

## 📁 Struktur Proyek

```
MEeL/
├── admin/          # Panel admin
├── arcade/         # Ekstensi arcade (terpisah — lihat arcade/README.md & docs/id/arcade/index.md)
├── assets/         # CSS, JS, gambar (versi library: assets/README.md)
├── auth/           # Autentikasi & config
├── books/          # Pembaca buku digital
├── controllers/    # API endpoints
├── database/       # Schema & migrasi
├── docs/           # Dokumentasi (id + en)
├── drive/          # Cloud drive
├── modules/        # Core logic (OOP)
├── music/          # Pemutar musik
├── scripts/        # Skrip utilitas (build CSS, audit, backup)
├── tests/          # PHPUnit tests (source repo; tidak ikut ZIP utama)
├── tools/          # Toolchain + health check (tools/check_deploy.php)
├── video/          # Pemutar video
└── install.sh      # Installer satu komando
```

---

## 📚 Dokumentasi

|                       |              🇮🇩 ID               |              🇬🇧 EN               |
| --------------------- | :------------------------------: | :------------------------------: |
| Landing Page          |  [ID](docs/id/index.md)          |  [EN](docs/en/index.md)          |
| Instalasi             |  [ID](docs/id/installation.md)   |  [EN](docs/en/installation.md)   |
| Konfigurasi           |  [ID](docs/id/configuration.md)  |  [EN](docs/en/configuration.md)  |
| Modul & Arsitektur    |     [ID](docs/id/modules.md)     |     [EN](docs/en/modules.md)     |
| API                   |       [ID](docs/id/api.md)       |       [EN](docs/en/api.md)       |
| Keamanan              |    [ID](docs/id/security.md)     |    [EN](docs/en/security.md)     |
| Development           |   [ID](docs/id/development.md)   |   [EN](docs/en/development.md)   |
| Testing               |     [ID](docs/id/testing.md)     |     [EN](docs/en/testing.md)     |
| Troubleshooting       | [ID](docs/id/troubleshooting.md) | [EN](docs/en/troubleshooting.md) |
| PWA                   |       [ID](docs/id/pwa.md)       |       [EN](docs/en/pwa.md)       |
| Arcade                | [ID](docs/id/arcade/index.md) | [EN](docs/en/arcade/index.md) |
| Download              |     [ID](docs/id/download.md)     |     [EN](docs/en/download.md)     |

Riwayat perubahan: [CHANGELOG-core.md](CHANGELOG-core.md) · [CHANGELOG-arcade.md](CHANGELOG-arcade.md).

---

## 🧪 Testing

> Jumlah test terus bertambah. Jalankan perintah di bawah untuk angka terkini; CI menjalankan suite unit, integration, functional, dan security.

```bash
composer install
vendor/bin/phpunit --testsuite='MEeL Core Unit Tests'    # Unit
vendor/bin/phpunit --testsuite='MEeL Integration Tests'   # Integration (MySQL)
php tests/functional_test.php                              # Functional
php tests/security_test.php                                # Security
php tools/check_deploy.php                                 # Deployment
```

---

## 👥 Role-Based Access Control

| Role       | Akses                                                                          |
| ---------- | ------------------------------------------------------------------------------ |
| **Admin**  | Kendali penuh atas semua modul, panel admin, manajemen pengguna, transcode, log audit |
| **Member** | Semua media, komentar, buku, cloud drive (20 GB)                               |
| **User**   | Semua media, komentar, buku (tanpa drive)                                      |
| **Guest**  | Menonton/mendengarkan saja, pengaturan tema                                    |

---

## 🤝 Contributing

Kontribusi dalam bentuk laporan bug, saran fitur, atau pull request sangat diterima.

1. Fork repo dan buat branch (`feat/nama-fitur` atau `fix/nama-bug`).
2. Jalankan `composer install`, lalu suite test yang relevan.
3. Buka pull request dengan deskripsi perubahan dan langkah verifikasinya.

Lihat [template laporan bug](.github/ISSUE_TEMPLATE/bug_report.md).

---

## 🔐 Keamanan

Jika menemukan celah keamanan, jangan membuka issue publik. Laporkan secara privat ke [mifada2543@gmail.com](mailto:mifada2543@gmail.com) agar dapat ditangani sebelum dipublikasikan.

---

## 📄 License

[GNU Affero General Public License v3.0 (AGPLv3)](LICENSE) · © 2026 Mifada

---

## ⚠️ Disclaimer

> [!IMPORTANT]
> Mifada (pengembang) tidak bertanggung jawab atas konten media yang diunggah, disimpan, atau didistribusikan oleh pihak ketiga yang menggunakan atau memodifikasi MEeL-HUB. Segala risiko penggunaan dan kepatuhan hak cipta merupakan tanggung jawab masing-masing pengguna.

---

## 📚 Dokumentasi Lanjutan

- [Landing Page Dokumentasi (ID)](docs/id/index.md) · [Documentation Landing (EN)](docs/en/index.md)

---

## 📬 Kontak

**Email:** mifada2543@gmail.com · **GitHub:** [github.com/mifada2543](https://github.com/mifada2543)
