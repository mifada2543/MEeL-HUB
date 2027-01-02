# Changelog — MEeL-HUB Core (UTAMA)

Mencatat perubahan pada inti platform: video, musik, buku, cloud drive, autentikasi, dan admin.
Modul arcade telah di-extract menjadi **ekstensi terpisah** — dicatat di [CHANGELOG-arcade.md](CHANGELOG-arcade.md).

Format mengikuti [Keep a Changelog](https://keepachangelog.com/), versi mengikuti
[Semantic Versioning](https://semver.org/) dengan tag `core-vX.Y.Z`.

> **Gaya entri:** hanya *apa yang berubah* untuk pengguna. Analisis akar
> masalah, aturan yang berlaku, dan detail implementasi ada di
> [docs/](docs/) — bukan di berkas ini.

## Pre-Release [2.7.4] - 2026-12-31

### Added

- **Backup database terverifikasi:** `scripts/backup.sh` kini mendukung `--to`, `--keep`, `--list`, `--verify-only`, dan `--no-verify`; default tujuan mengikuti `$MEEL_HDD_BASE/backup`, menolak berjalan saat drive media belum terpasang (cek mount + `.meel_mount`), memakai file `0600`, serta me-restore dump ke database sementara unik yang selalu dibuang setelah verifikasi.
- **Backup otomatis sebelum perubahan berisiko:** database yang sudah berisi tabel dicadangkan ke `logs/installation/pre-migrate-*.sql` sebelum migrasi; `auth/settings.php` lama dan VirtualHost lama dicadangkan ke `.bak` sebelum ditimpa.
- **Peringatan settings kustom saat reinstall:** jika `auth/settings.php` berbeda dari `auth/settings.example.php`, installer menampilkan peringatan, meminta persetujuan `yes` sebelum menimpa, dan tetap membuat `auth/settings.php.bak` (`0600`).
- **Pencarian mobile yang responsif:** halaman video, musik, buku, dan Drive kini memakai form submit tunggal dengan fallback GET, indikator loading yang terlihat, penutupan overlay setelah hasil muncul, dan scroll otomatis ke area hasil; input berukuran 16px di mobile untuk mencegah zoom otomatis iOS.
- **Navigasi mobile lebih aksesibel:** drawer memiliki atribut ARIA, focus trap, penutupan dengan Escape, pengembalian fokus, target sentuh 44px, dan tautan Search; safe-area inset diterapkan pada navbar dan drawer.
- **Health check publik:** endpoint `GET api/health` melaporkan status JSON database, storage, ffmpeg, dan ffprobe untuk pemantauan eksternal tanpa membuka kredensial maupun path server (HTTP `200`/`503`).
- **Optimasi data dan render daftar media:** query kartu video, musik, buku, dan playlist hanya mengambil kolom yang dipakai; kartu di luar layar memakai `content-visibility` dan gambar sampul memakai lazy loading/decoding async, dengan transisi hover dimatikan pada perangkat sentuh dan mode hemat gerak.
- **Pemilihan backend AI sesuai perangkat:** `install.sh --with-ai=auto|cpu|vulkan|none` memeriksa kandidat Vulkan, memvalidasi paket melalui `llama-server --list-devices`, memilih fallback CPU hanya pada mode `auto`, serta menyimpan mode dan perangkat Vulkan ke `auth/settings.php`; `searchai.sh` memakai pilihan tersebut tanpa mematok ICD Intel.

### Fixed

- **Pratinjau kartu video:** pratinjau kini diputar dari awal tanpa resume posisi yang bisa memicu frame hitam, buffer dinaikkan mengikuti halaman watch, kegagalan fatal HLS/`hls.js` dicoba ulang sekali lalu ditutup rapi, dan token pratinjau diperpanjang saat stream diputar sehingga tidak perlu refresh.
- **Thumbnail Auto Next:** thumbnail video tujuan kini menutup frame video sebelumnya sampai thumbnail siap dan playback baru dimulai.
- **Transcode video dari URL/upload:** video non-H.264 atau pixel format selain `yuv420p` (HEVC, 10-bit, 4:4:4) otomatis di-encode ulang ke H.264 `yuv420p` dengan GOP tertutup dan penanda segmen independen; segmen HLS upload diselaraskan ke 10 detik agar sesuai buffer pemutar.
- **Pencarian tidak lagi butuh dua trigger:** video watch dan music watch memakai satu form submit sehingga Enter/klik hanya mengirim satu request dengan input yang benar; listener Enter ganda dihapus.
- **Filter Drive tidak salah input:** pencarian memilih input desktop/mobile yang benar-benar tampil, menyinkronkan nilainya, dan menampilkan empty-state ter-i18n saat tidak ada file cocok.
- **Listener pencarian admin:** handler Enter memakai event delegation sehingga tidak terpasang berulang setelah HTMX swap.
- **Mode Quick dan Advanced:** Quick tetap memakai default untuk pertanyaan rutin tetapi masih menanyakan akun admin; Advanced menanyakan kredensial database sebelum plan bila flag `--db-*` tidak diberikan; `--yes` tetap non-interaktif.
- **Checkpoint resume:** `state_init()` mereset checkpoint lama dan `state_resume_step()` memvalidasi nilai tahap tersimpan sebelum melanjutkan.
- **Installer:** migrasi yang gagal kini dilaporkan dengan exit code sebenarnya, versi Arcade dilaporkan dari query versi (bukan jumlah tabel), permission file konfigurasi baru dibatasi `0600`, filter paket XAMPP mencakup paket PHP/MariaDB, dan pesan PHP < 8.2 lebih jelas.
- **Apache/XSendfile:** nama VirtualHost di plan dan aktual konsisten (`meel.conf`), `Options -Indexes +FollowSymLinks` dipakai, `apache_check_xsendfile` tidak lagi error karena variabel `project_root` belum terdefinisi, dan VirtualHost mod_php/XAMPP tidak lagi memaksa proxy FPM port 9000.
- **Skrip deployment:** `verify_security.sh` memakai `MEEL_PHP` dan mengutip argumen `--hdd`; `build-package.sh` gagal-closed bila paket memuat kredensial lokal, cookie, backup, log instalasi, atau dump SQL di luar schema; `backup.sh` memvalidasi opsi yang tidak lengkap dan tidak lagi menganggap warning stderr sebagai kegagalan dump.

### Changed

- **Pipeline unduhan lebih ringkas:** helper metadata yt-dlp dan helper staging/rollback/HLS `DownloadService` dipisah ke trait terpisah tanpa mengubah perilaku antrean, refund, atau validasi publikasi.

### Security

- **Password database tidak lagi muncul di argumen proses:** backup, backup pre-migrasi, verifikasi migrasi, query installer, dan plan memakai `MYSQL_PWD` alih-alih `-p`.
- **Unduhan yt-dlp wajib terverifikasi:** installer membatalkan pemasangan bila `SHA2-256SUMS` tidak tersedia atau checksum tidak cocok, alih-alih melanjutkan tanpa verifikasi.
- **Artefak backup dan konfigurasi dibatasi:** file backup/temp `0600`, backup `.bak` dibuat atomik dengan permission `0600`, dan verifikasi restore memakai nama database unik dengan cleanup trap.

## [2.7.3] - 2026-12-31

### Fixed

- **Transcode audio:** hasil output yang valid tidak lagi dilaporkan gagal hanya karena FFmpeg mengembalikan exit code non-zero setelah file `.m4a`/audio selesai dibuat; output tetap diperiksa berdasarkan ukuran dan durasi.
- **Refund MEeLCoin transcode:** biaya dikembalikan saat transcode benar-benar gagal, termasuk queue yang berhenti saat shutdown, tanpa refund ganda.
- **Halaman transcode:** error JavaScript pada tombol proses diperbaiki dan ikon header kembali dirender; label tombol Bagikan musik juga tersedia pada katalog bahasa ID/EN.
- **Isi metadata otomatis musik dan video:** isian yang sudah diketik pengguna serta cover/thumbnail manual tidak ditimpa, error koneksi tidak lagi tertutup pesan umum, dan endpoint ekstraksi ffmpeg mengembalikan pesan error yang jelas serta membersihkan file sementara.

### Changed

- **Dedicated video subtitle editor:** Admins and video uploaders can create, import, edit, preview, and delete synchronized VTT/SRT subtitles from a dedicated dashboard.
- **Ambient glow video generatif:** glow halaman tonton berupa aliran warna prosedural dari pita tepi video yang melampaui frame di keempat sisi, mempertahankan warna lokal dan sudut membulat, dengan detail di dekat tepi lalu memudar melembut; fullscreen mengisi area letterbox, sedangkan inline memakai margin simetris atas-bawah dan kiri-kanan serta boleh meluas ke area title dan recommendation. Warna glow navbar mengikuti ring atas video.
- **Ambient glow inline disesuaikan:** video tetap berada di atas glow saat area title dan recommendation ikut tertimpa efek.
- **Audio pratinjau kartu video:** status mute/unmute dan volume pratinjau diingat di `sessionStorage`, sehingga pratinjau kartu lain maupun pratinjau ulang kartu yang sama langsung memakai pengaturan suara yang sama tanpa perlu unmute lagi; jika autoplay bersuara diblokir browser, pratinjau sementara muted tanpa menimpa preferensi tersimpan.

## [2.7.2] - 2026-12-27

### Fixed

- **Atribut event HTML meng-escape JSON:** nilai `json_encode()` di atribut `onsubmit`/`onclick` kini di-escape dengan `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')` pada halaman admin (catur, log aktivitas, monitor pengguna, verifikasi video, manajemen pengguna), Drive, unggah video/musik, dan playlist musik; dialog konfirmasi tetap berfungsi dan teks berisi kutip tidak lagi merusak atribut.
- **Cookie yt-dlp tidak ikut dibersihkan GarbageCollector:** `temp/cookies.txt` dipertahankan saat pembersihan file lama; pengecualian hanya berlaku untuk `cookies.txt` di direktori `temp`.

### Changed

- **Dokumentasi aset & Arcade dirapikan:** `assets/VENDOR_VERSIONS.md` menjadi `assets/README.md` (inventaris versi/atribusi library pihak ketiga dan tautan atribusi JMdict) dan `arcade/UPGRADE.md` menjadi `arcade/README.md` (kompatibilitas, langkah upgrade, disable/enable); `README`, `NOTICE`, dokumentasi development, dan dokumentasi Arcade menyesuaikan rujukan ke lokasi baru.

## [2.7.0] - 2026-12-22

### Added

- **Antarmuka bilingual ID/EN (bertahap):** teks antarmuka kini memakai katalog `lang/{id,en}`, bahasa diganti dari tombol **Bahasa** di halaman profil (disimpan di `localStorage` + cookie `meel_lang`), dan `<html lang>`, meta OG, serta waktu relatif mengikuti bahasa aktif. Rollout mencakup modul core, jalur upload/transcode/engine, serta arcade (halaman PHP dan game statis lewat kamus `arcade-i18n.js` + tema terang).
- **Aksesibilitas Arcade:** hub, 10 game, halaman kostum, dan lobby rhythm kini lolos Lighthouse accessibility 100 di mobile dan desktop, mode terang maupun gelap — nama tombol ikon, label form, urutan heading, kontras teks, target sentuh, dan landmark `main` diperbaiki; tema terang Arcade direvisi (chrome terang, area bermain tetap gelap).
- **Performa Arcade:** Lighthouse performance 100 di mobile dan desktop untuk hub, 10 game, halaman kostum, dan lobby/game rhythm. Script non-kritis di-defer, aset game dipangkas/dioptimalkan (Tailwind khusus Arcade, gambar WebP), ruang layout dipesan lebih awal untuk mencegah CLS, dan animasi latar berhenti saat tab hidden atau `prefers-reduced-motion`.
- **Arcade sebagai modul mandiri:** manifest `arcade/module.php` (versi Arcade 1.1.0, kompatibilitas core 2.7.0), dokumentasi `docs/{id,en}/arcade/`, test `tests/arcade/`, dan perintah `composer test:arcade` / `composer test:all -- --arcade`; katalog bahasa Arcade pindah ke `arcade/lang/`.
- **Gear Pengaturan di navigasi:** ikon gear di kanan tautan Panduan (navbar dan drawer) menuju halaman settings `profile/`, termasuk di halaman Arcade.

## [2.6.2] - 2026-12-14

### Added

- **Quick dan Advanced Install:** `./install.sh` kini default ke mode Quick (aman untuk pengguna baru), sedangkan `--advanced` dan `--mode=` memberi kendali teknis atas DB, storage, vhost, dan modul.
- **Environment Inspection:** tabel status AVAILABLE/MISSING/INACTIVE/INCOMPATIBLE/WARNING/UNKNOWN untuk OS, PHP, ekstensi, Apache, MariaDB, FFmpeg, yt-dlp, Node, Composer, XAMPP, storage lama, dan port.
- **Installation Plan:** daftar perubahan nyata ditampilkan sebelum sistem diubah, dengan opsi lihat detail, lanjut, atau batal; aksi berisiko meminta konfirmasi `yes` terpisah.
- **Log dan laporan instalasi:** `logs/installation/` berisi log, environment report, plan, dan state resume dengan permission 750/640.
- **Resume:** `./install.sh --resume` melanjutkan dari tahap terakhir yang sukses setelah preflight ulang.
- **Layar selesai informatif:** status, runtime, database, storage, URL akses nyata, dan lokasi log; `SUCCESS` hanya saat verifikasi lolos.

### Changed

- **Phase 0/1/2 dijelaskan:** deteksi lingkungan, validasi dependency, lalu start dan verifikasi service sebelum setup database.
- **Kebijakan cookie yt-dlp:** cookie tidak lagi dipaksakan pada setiap unduhan; `MEEL_YTDLP_COOKIES` (`auto`/`always`/`never`) menentukan kapan cookie dipakai, dan yt-dlp memakai salinan sementara `0600` sehingga sesi asli tidak dirotasi.
- **Dry-run menyeluruh:** `./install.sh --dry-run` kini juga melewati hardening, migrasi, dan verifikasi tanpa mengubah sistem.

### Fixed

- **Isi metadata otomatis di halaman unggah musik dan video:** deskripsi kini dibaca juga dari XMP (`XMP-dc:Description`), `TIT3`, `synopsis`, `lyrics`, dan nama tag umum lainnya; baris kosong pada deskripsi dipertahankan; komentar sampah seperti `iTunNORM` diabaikan; isian yang sudah diketik pengguna tidak ditimpa; dan batas ukuran video tidak lagi 100 MB.
- **Installer di runner tanpa layanan lokal:** `MEEL_INSTALL_SKIP_RUNTIME_SERVICES=true` kini benar-benar melewati verifikasi modul Apache, konfigurasi Apache, dan start database lokal, sehingga suite installer selesai di lingkungan tanpa `mod_rewrite`, handler PHP, atau service manager.
- **Progress transcode video durasi pecahan:** `emitFfmpegProgress()` kini menerima `float`, sehingga video dengan durasi bukan bilangan bulat tidak lagi memunculkan deprecation `Implicit conversion from float ... to int loses precision` saat FFmpeg melaporkan progres.

## [2.6.1] - 2026-12-14

### Changed

- **Installer mandiri:** `install.sh` kini mendeteksi (Phase 0), memvalidasi (Phase 1), lalu menyalakan dan memverifikasi service (Phase 2) sebelum setup database dan deployment; kegagalan dependency menghentikan installer lebih awal.
- **Tanpa symlink di semua folder upload/Drive:** `install.sh` tidak lagi membuat symlink untuk `video/upload`, `music/upload`, `books/upload`, maupun `data_drive/public`; folder nyata dipakai dan symlink lama dibiarkan apa adanya.
- **Pratinjau Drive publik lewat endpoint PHP:** URL `data_drive/public/...` di-rewrite ke `drive/public.php`, sehingga pratinjau tetap jalan di mode HDD tanpa symlink.
- **Verifikasi deploy sadar-symlink:** `tools/check_deploy.php` menilai folder nyata PASS, symlink sisa WARN, dan symlink rusak FAIL, serta memeriksa endpoint Drive dan rewrite `.htaccess`.

### Fixed

- **Migrasi berhenti pada kegagalan:** `database/migrate.php` dan `arcade/migrate.php` keluar dengan kode non-zero saat langkah atau penulisan versi gagal, dan versi hanya dicatat bila seluruh langkah sukses; verifikasi migrasi kini strict.

## [2.6.0] - 2026-12-14

### Added

- **Permintaan perbaikan video oleh uploader:** uploader dapat mengajukan perbaikan dari editor video (admin & profil), membatalkan selama status masih **Menunggu antrean**, dan menerima notifikasi **Permintaan perbaikan video**, **Sedang diproses**, **Permintaan perbaikan dibatalkan**, atau **Selesai**; notifikasi Selesai menaut langsung ke halaman tonton.
- **Halaman verifikasi perbaikan video:** admin dapat memulai proses dengan pilihan engine **GPU (QSV → VAAPI → CPU)**, **VAAPI → CPU**, **CPU**, atau **Auto** disertai file asli opsional (`.mp4/.webm/.mkv`), lalu **Tandai lolos & publikasikan** dengan alasan atau **Hapus** video.
- **Panel perbaikan di dasbor admin:** panel `#video_repair` merangkum jumlah video, judul, status encode, status permintaan, catatan perbaikan, dan tautan ke halaman verifikasi.
- **Filter statistik video perlu perbaikan:** statistik admin kini menyaring lewat `?type=needs_repair` (berbagai alias) dengan tombol **Verify** per baris; filter dan panel sengaja mencocokkan baik data baru (`ok` + catatan) maupun status `needs_repair` lama.
- **Worker perbaikan lewat CLI:** `php scripts/video_repair_worker.php [job-id]` memproses antrean (tanpa argumen mengambil job pending teroldest); auto-dispatch bersifat best-effort dengan fallback `queued_cli` bila penjadwalan gagal.
- **Backfill metadata pencarian lewat CLI:** `php database/backfill_english_metadata.php` mengisi metadata video dan musik; default dry-run, `--apply` untuk menulis, dengan opsi `--ids`, `--all`, dan `--limit=N`.
- **Helper & alias metadata baru:** `generate_english_search_terms()` dan `merge_search_metadata()` menambah token Inggris tanpa menghapus yang lama, disertai alias untuk Odoryanse, YurryCanon, Hatsune Miku & GUMI, Leo/need, KAITO, dan 3DMV.
- **Kolom & migrasi perbaikan video:** migrasi v13/v14 menambahkan kolom status encode, catatan, dan riwayat permintaan perbaikan pada video serta tabel antrean `video_encode_jobs`.
- **Penanda "Sedang diputar" & mini-player tersinkron:** kartu koleksi kini menampilkan penanda **Sedang diputar** dan mini-player tetap sinkron antarkartu saat berpindah video.

### Changed

- **Video pending/processing disembunyikan:** video dalam status `pending`/`processing` tidak lagi tampil di daftar, pencarian, profil/feed, pencarian semantik, indeks thumbnail, pratinjau, maupun stream; owner dan admin tetap melihatnya.
- **Cache pencarian per-pengunjung:** hasil pencarian kini di-cache per `viewer_user_id` dan dibersihkan setelah pembaruan metadata, sehingga tidak tercampur antarviewer.
- **Edit judul menggabungkan metadata:** mengubah judul video di admin kini me-MERGE `search_metadata` lama dan baru alih-alih menimpanya.
- **Akses tonton & pratinjau mengikuti status encode:** video bukan `ok` mengarahkan pengunjung ke halaman denied (admin ke halaman verifikasi), video `pending`/`processing` hanya dapat diakses owner/admin, dan pratinjau serta referer HLS mengikuti aturan yang sama.
- **Upload dipublikasikan dengan catatan, tanpa auto-repair:** video tetap dipublikasikan (`encode_status='ok'`) walau segmen tidak self-contained; diagnostik disimpan di `repair_note` sebagai warning, tanpa encode ulang atau penghapusan media otomatis.
- **Validasi output repair:** ffprobe memeriksa segmen HEVC; tanpa ffprobe validasi turun ke decode-only dengan catatan keterbatasan.
- **Unduhan 1080p gagal mencoba 720p:** kegagalan unduhan 1080p kini dicoba ulang sekali pada resolusi 720p sebelum dianggap gagal.
- **Retry fragmen dibatasi:** yt-dlp berhenti setelah 3 kali retry fragmen berturut-turut dengan pesan untuk mencoba lagi nanti atau memakai URL lain; satu retry sesaat tidak membatalkan unduhan.
- **Encoder video memakai FFmpeg sistem:** urutan resolusi `MEEL_VIDEO_ENCODER_FFMPEG` → `/usr/bin/ffmpeg` → `/usr/local/bin/ffmpeg` → binary terkonfigurasi; `ffmpeg-lite` bundled tidak dipakai untuk encode video.
- **Rantai perbaikan GPU → CPU:** perbaikan mencoba `encgpu-qsv` (lewat `MEEL_ENCGPU_QSV_BIN`, fallback `command -v`) lalu VAAPI lalu CPU dengan output HEVC `hvc1`, GOP 48 tertutup, segmen 10 detik `independent_segments`, dan AAC 128k; VTT serta `thumb_sprite.webp` dipertahankan. Jalur PHP worker dapat diatur lewat `MEEL_PHP_PATH`.
- **Pratinjau hover dikunci saat mini-player aktif:** pratinjau kartu saat hover tidak lagi muncul bila mini-player aktif, termasuk saat dijeda; kontrol pratinjau kembali setelah mini-player ditutup.
- **Pemulihan HLS lebih sabar:** `recovery.js` melakukan self-heal hingga 3 kali pada `MEDIA_ERROR` sebelum recovery penuh, dengan detail kesalahan di log.
- **Kamus JMdict dipadatkan (skema v3):** gloss disimpan sebagai token varint ke tabel `words`, dan `keys` menyimpan satu baris per reading karena pemenang `ORDER BY pos LIMIT 1` lama sudah dimaterialisasi saat build; `assets/dict/jmdict.sqlite3` turun dari 22 MB ke 18 MB dengan hasil lookup yang sama (diverifikasi untuk seluruh 462.933 reading).

### Removed

- **Pratinjau cuplikan musik dihapus:** fitur pratinjau cuplikan audio dari daftar musik yang ditambahkan di **2.5.3** tidak lagi tersedia; lihat entri 2.5.3 di atas untuk sejarahnya.
- **Endpoint & skrip pratinjau musik:** `music/stream.php?sample=1` dan `build-music-previews.php` tidak lagi dipakai.

### Fixed

- **Tayangan hantu hilang:** `recordView()` kini dipanggil setelah keberadaan media diverifikasi, sehingga video/musik yang tidak ada tidak lagi menambah jumlah tayangan.
- **Durasi pecahan tidak terpotong:** timeout parallel-ffmpeg memakai durasi `float` dengan batas `max(120, ceil(durasi*2))`, sehingga angka desimal tidak dibulatkan.
- **Backfill metadata lebih aman:** mode tulis hanya berjalan dengan `--apply`, opsi `--ids`/`--all` serta `--dry-run`/`--apply` saling eksklusif, dan tiap tabel diperbarui dalam transaksi tersendiri.
- **Deteksi kolom admin lebih tangguh:** panel kini memeriksa kolom lewat `information_schema` sehingga tidak error pada database yang belum termigrasi.
- **State usang dibersihkan saat hard-load:** halaman Koleksi kini membersihkan state lama saat dimuat ulang penuh.
- **Penanda kartu yang tepat:** penanda **Sedang diputar** kini jatuh pada kartu yang benar saat berpindah video.

### Security

- **Verifikasi perbaikan hanya untuk admin:** seluruh POST perbaikan mewajibkan `require_admin()`, token CSRF, dan konteks `MEEL_ADMIN_CONTEXT`/`is_admin`.
- **Akses dibatasi owner/admin:** video `pending`/`processing` serta aksi permintaan dan verifikasi perbaikan hanya tersedia untuk pemilik atau admin.
- **Unggahan sumber dibatasi:** file asli hanya menerima `.mp4/.webm/.mkv` lewat `is_uploaded_file()`/`move_uploaded_file()` dengan nama disanitasi, dan dihapus bila job sudah ada atau gagal.
- **Playlist & segmen divalidasi ketat:** path harus `video/<folder>/<file>.m3u8`, diverifikasi lewat `realpath` tanpa symlink, `..`, atau NUL; segmen `.ts` divalidasi, playlist terenkripsi/fragmented ditolak, dan concat source menolak newline.
- **Penghapusan dibatasi root media:** hapus verifikasi memakai `realpath` + prefiks root media dan turut menghapus baris job serta notifikasi terkait.
- **Rollback dari backup:** kegagalan validasi atau database memulihkan file asli dari backup dan mengembalikan status permintaan ke `pending`.

## [2.5.3] - 2026-11-30

### Added

- **Pratinjau Video HLS di kartu koleksi:** kartu video bersumber HLS kini dapat dipratinjau langsung tanpa membuka halaman Watch. Di desktop pratinjau mulai setelah hover singkat; pada perangkat sentuh lewat tombol **Pratinjau**. Kontrolnya mencakup Play/Jeda, mute/unmute, slider volume, bar seek, dan indikator waktu. Pratinjau dimulai dalam keadaan mute dan posisinya tersimpan selama halaman masih terbuka. Dokumentasi pengguna tersedia di `docs/{id,en}/modules.md`.
- **Pratinjau cuplikan musik dari daftar musik:** baris musik kini dapat dipratinjau tanpa membuka halaman Watch. Di desktop pratinjau mulai setelah hover 3 detik pada baris musik; tidak ada pratinjau sentuh karena tap tetap membuka Watch. Cuplikan MP3 diputar lewat `music/stream.php?sample=1` dan tampil di mini-player dengan tombol Play/Jeda, bar progress, dan kontrol volume. Pratinjau ditutup otomatis 15 detik setelah playback dimulai.

## [2.5.2] - 2026-11-29

### Added

- **Auto-index saat upload:** media baru dari upload biasa maupun `upload_advanced.php` langsung diindeks setelah tersimpan (embedding teks dan, untuk video, embedding thumbnail). Cron tetap berfungsi sebagai cadangan bila server embedding tidak aktif.

### Changed

- **llama-server menjadi satu-satunya runtime embedding:** pencarian semantik teks dan pencarian berdasarkan thumbnail kini memakai satu instance llama-server dengan GGUF EmbeddingGemma 2 dan MMProj yang cocok pada port 8081. Konfigurasi serta dokumentasi KoboldCpp dihapus.
- **Dukungan offload Vulkan:** build Vulkan llama.cpp dapat memakai GPU melalui `-ngl 99 --mmproj-offload`, menurunkan beban CPU saat indexing dan pencarian gambar; build CPU tetap tersedia sebagai fallback.
- **Skrip `scripts/searchai.sh`:** menjalankan server embedding dengan `--gpu` (Vulkan) atau `--cpu` di foreground agar output tetap tampil di terminal; `--log` menjalankannya di background dengan log bertimestamp di `logs/`, dan `--stop` mematikan server. Tanpa opsi, skrip mengingatkan pengguna untuk memilih mode; bila mode lain sudah berjalan, skrip menawarkan konfirmasi sebelum beralih.

### Fixed

- **Fallback pencarian semantik tidak lagi menghasilkan halaman kosong untuk kueri tanpa kecocokan kata kunci:** pencarian video, musik, dan unified search kini menampilkan seluruh hasil terindeks diurutkan dari skor tertinggi ke terendah tanpa ambang skor minimum.
- **Pencarian kata kunci kini kompatibel dengan MySQL 8:** alias `rank` yang merupakan kata kunci reserved diberi tanda kutip, sehingga pencarian video, musik, dan buku tidak lagi menghasilkan galat SQL pada instalasi MySQL 8.

## [2.5.1] - 2026-11-29

### Added

- **Pencarian semantik opsional untuk video dan musik:** saat pencarian kata kunci tidak menemukan hasil, MEeL kini dapat menampilkan media yang mirip secara makna dengan judul dan deskripsi. Fitur ini mati secara default dan memakai model lokal EmbeddingGemma 2, baik lewat llama-server maupun KoboldCpp.
- **Dukungan KoboldCpp 1.125.1:** layanan embedding dapat dijalankan dengan `--nomodel --embeddingsmodel` dan konfigurasi output 512 dimensi; nama model disamakan persis dengan nilai `model` pada respons JSON.
- **Halaman pencarian bersama di `/search`:** kolom pencarian di beranda kini membuka satu halaman yang menggabungkan hasil video dan musik dalam satu urutan relevansi. Tiap kartu memakai format seragam dengan label VIDEO/MUSIK, baris artist untuk musik atau uploader untuk video, dan jumlah tayangan. Halaman menampilkan 30 hasil per halaman dan memuat lebih banyak otomatis saat digulir.
- **Indexer media terpadu:** `php scripts/index-media-embeddings.php --type=all` mengisi indeks video dan musik sekaligus; tersedia juga pemeriksaan regresi otomatis lewat `scripts/ci/embedding-regression-check.sh`.

### Changed

- **Satu tabel indeks untuk kedua jenis media:** `media_embeddings` menggantikan `video_embeddings`. Migrasi v11 membuang tabel lama dan indeks dibangun ulang dari awal.
- **Tidak ada lagi batas lima hasil terkait:** panel "Video terkait"/"Lagu terkait" pada koleksi dan halaman tonton, serta halaman `/search`, kini menampilkan seluruh hasil yang relevan sampai habis.
- **Kata kunci tetap diprioritaskan:** model embedding hanya dipanggil bila pencarian kata kunci kosong untuk video dan musik. Kueri kosong, halaman lanjutan, dan rekomendasi sidebar otomatis tidak memanggil model.
- **Konfigurasi embedding terpusat:** `MEEL_EMBEDDING_URL`, `MEEL_EMBEDDING_MODEL`, `MEEL_EMBEDDING_OUTPUT_DIMENSIONS`, `MEEL_EMBEDDING_API_KEY`, dan `MEEL_EMBEDDING_MIN_SCORE` ditambahkan ke `auth/settings.example.php`. Jumlah worker indeks dapat diatur lewat `MEEL_EMBEDDING_CONCURRENCY` (default 4, maksimal 16).
- **Pencarian model memiliki batas permintaan sendiri:** bucket `semantic_video`, `semantic_music`, dan `semantic_unified` masing-masing 12 permintaan per 60 detik.

### Fixed

- **Thumbnail di halaman pencarian bersama kini dimuat dengan benar:** URL thumbnail memakai path absolut sehingga tidak lagi menunjuk ke direktori yang salah saat halaman dibuka dari beranda.
- **Kartu hasil pencarian kini seragam:** judul dibatasi satu baris, diikuti satu baris artist/uploader dan satu baris jumlah tayangan, dengan ukuran yang sama untuk video dan musik.
- **Instalasi baru dan upgrade menghasilkan skema yang sama:** pemeriksaan paritas kini mencakup tabel `media_embeddings`.

## [2.5.0] - 2026-11-27

### Added

- **Installer menyeed thumbnail default video:** gambar fallback bawaan (`assets/img/video0.webp`) disalin ke `video/upload/thumbnail/default_thumb.webp` saat instalasi, sehingga gambar fallback langsung tersedia setelah instalasi selesai.
- **Pemilihan paket rilis:** tag anotasi dapat memuat baris `packages: ...` sehingga workflow hanya membangun/mengunggah paket yang dipilih. `scripts/ci/build-tests-package.sh` membangun asset tests opsional.
- **Bio bawaan untuk akun baru:** akun yang baru terdaftar kini langsung memiliki bio pengganti, sehingga profil tidak tampil kosong.
- **Tautan unggah yang mengikuti halaman:** menu unggah kini menampilkan "Unggah Video" atau "Unggah Musik" sesuai modul yang sedang dibuka, dan tautannya tetap benar dari halaman mana pun.

### Changed

- **Pengguna biasa kini bisa mengunggah:** selain admin dan member, peran `user` mendapat akses unggah video/musik; halaman unggah tetap menolak peran tanpa izin.
- **Artis musik kosong kini dibaca "By Uploader":** lagu tanpa nama artis tidak lagi menampilkan teks kosong atau "Tidak diketahui" di kartu, daftar, dan halaman musik; data lama juga ikut diperbarui.
- **Penolakan akses admin memakai halaman `denied`:** halaman admin yang tidak diizinkan kini menunjukkan halaman "Access Denied", bukan "Not Found".
- **Halaman ban memakai kode `ban`:** alamat ban kini `?code=ban&reason=...`; tautan lama dengan `code=banned` tetap berfungsi.

### Fixed

- **Thumbnail video yang gagal dibuat tidak lagi menunjuk file yang tidak ada:** video yang thumbnail-nya tidak berhasil diproses menyimpan nama thumbnail kosong, bukan referensi ke `default_thumb.webp` yang belum pernah ada di storage. Fallback kini benar-benar di-seed dan nama yang disimpan selalu bisa resolve.
- **Installer dari ZIP tidak lagi gagal di verifikasi akhir:** health check deployment dipindah ke `tools/check_deploy.php` dan ikut paket core/full. `tests/` tetap tidak masuk paket utama, tetapi tersedia sebagai asset rilis opsional `MEeL-HUB-tests-*.zip`.
- **Rekomendasi tidak lagi berulang saat digulir:** daftar rekomendasi video/musik kini konsisten 15 item unik per halaman dan berhenti saat konten habis.
- **Kartu rekomendasi tidak tercampur dengan kartu halaman utama:** gulir lanjutan kini selalu menampilkan kartu rekomendasi, bukan kartu atau baris dari halaman indeks video/musik.
- **Tamu tidak aktif lebih cepat dibersihkan:** akun tamu yang diam lebih dari 5 menit kini dianggap offline dan ikut dibersihkan otomatis.
- **Ruang catur yang ditinggalkan ikut dibersihkan:** ruang tanpa lawan atau tanpa langkah selama 10 menit kini dihapus otomatis.
- **Antrean transcode yang terhenti tidak lagi hilang:** job yang ditinggalkan proses mati kini tersimpan sebagai gagal dan tidak lagi dihapus saat masih berjalan.

### Security

- **IP server tidak bisa diblokir:** alamat `127.*`, `::1`, `::ffff:127.*`, `localhost`, `lo`, dan `0.0.0.0` kini ditolak sebagai target ban, sehingga server tidak bisa mengunci dirinya sendiri.
- **User yang kena ban langsung dicabut sesinya:** pengguna tidak lagi tetap login setelah IP-nya diblokir; ia menjadi tamu sebelum halaman ban ditampilkan.
- **Halaman ban tidak lagi jatuh ke "Not Found":** alasan ban dari database kini tampil pada halaman yang benar.

## [2.2.2] - 2026-10-31

### Changed

- **Paket distribusi lebih kecil:** binary `yt-dlp` tidak lagi ikut ZIP; installer mengunduhnya ke `tools/yt-dlp/yt-dlp` (bisa dilewati dengan `--skip-ytdlp`). Kamus JMdict dinormalisasi ke skema v2 (41 MB → 21 MB) tanpa mengubah hasil lookup. Paket core/full kini sekitar 19 MB, dengan batas keras 30 MB di `scripts/ci/build-package.sh`.

## [Released]

### Added

- **Pintasan keyboard `B` — Ambient Glow:** `assets/js/video/watch/misc.js` memetakan `B` ke `window.toggleGlow()`, jadi efek ambient glow bisa dinyalakan tanpa membuka menu Settings. Tidak bentrok dengan shortcut bawaan Plyr maupun shortcut MEeL lain, dan tetap terblokir selama modal "Lanjutkan Sesi?" tampil. Tercatat juga di `introduction.php` dan tabel shortcut di `docs/{id,en}/modules.md`.
- **Integrasi FFmpeg-lite bawaan:** `tools/ffmpeg-lite/ffmpeg` dan `ffprobe` kini menjadi default untuk instalasi baru. Path kustom tetap dipertahankan pada instalasi yang sudah ada melalui `lib/install/config.sh`. Resolusi binary menggunakan urutan: `MEEL_FFMPEG_PATH` → `tools/ffmpeg-lite/ffmpeg` → sistem path. Dokumentasi pembangunan FFmpeg-lite tersedia di `tools/ffmpeg-lite/README.md`.

### Changed

- **Resolusi path tidak lagi bergantung pada working directory:** 282 `require`/`include` yang sebelumnya memakai path relatif (di 66 berkas) kini memakai `__DIR__`, begitu pula 47 pemanggilan `filemtime()` di 12 berkas. Sebelumnya halaman yang di-*include* dari tempat lain bisa memuat `config.php` yang salah.
- **Editor admin musik & video berbagi satu berkas:** `admin/includes/media_editor.php` memegang konfigurasi per jenis media, pemeriksaan konteks admin/profil, dan blok unggah thumbnail. Dua halaman editor tidak lagi salinan satu sama lain.
- **Validasi berkas teks (lirik & subtitle) berbagi satu aturan:** `meel_validate_text_upload()` di `modules/core/helpers/text_upload.php`; `validate_lyrics_file()` dan `validate_subtitle_file()` menjadi pembungkus tipis.
- **Query activity log & antrean unggah admin berbagi satu repository:** `modules/media/AdminFilteredRepository.php`; tiap subclass hanya menunjuk tabel, alias, dan filternya sendiri.
- **Stage progres dipetakan ke handler:** `BrowserProgressObserver::STAGE_HANDLERS` menggantikan satu `switch` panjang, jadi stage yang dipancarkan tapi tak terpetakan tidak hilang diam-diam.
- **Aturan protokol proxy validasi dipisah dari berkas server:** `modules/auth/ValidatingProxyProtocol.php` — parsing, penerusan, dan relay bisa diuji tanpa menjalankan server.
- **Dokumentasi dikonsolidasikan:** 28 berkas markdown jadi 24, 22.372 baris jadi 17.588, nav viewer 13 dokumen jadi 12. `info.md` masuk ke `modules.md`, `upload-issues.md` masuk ke `troubleshooting.md`, dan `problem-solved.md` dihapus. Rincian lengkap di `docs/`.
- **URL thumbnail dan gambar profil menggunakan cache-busting versi:** Fungsi helper baru `video_thumbnail_url()`, `music_thumbnail_url()`, `book_thumbnail_url()`, dan `meel_profile_image_url()` menambahkan parameter `?v=<mtime>` untuk memastikan pembaruan instan tanpa mengubah Cache-Control 7 hari. Halaman admin dan profil kini menggunakan helper ini untuk semua gambar media dan profil.
- **Cache HTTP thumbnail dan gambar profil diperpanjang:** Thumbnail video/musik dan gambar profil kini menggunakan `Cache-Control: public, max-age=604800, stale-while-revalidate=86400` (7 hari), sementara thumbnail buku tetap `private` dengan batas waktu yang sama. Service worker (`sw.js.php`) kini memiliki cache khusus thumbnail (`meel-thumbs-<versi>`) dengan TTL 7 hari dan refresh otomatis untuk entri lama.

### Fixed

- **Overlay "Sambungan Terputus" muncul sendiri saat video di-loop:** video yang diulang 2–4 kali memicu player dibangun ulang padahal medianya sehat. `recovery.js` kini memberi *grace period* 8 detik sebelum eskalasi, dan hls.js diberi tahu posisi tujuan saat loop. Rincian di `docs/{id,en}/troubleshooting.md`.
- **Status Loop Playback ter-reset setiap refresh:** status loop kini disimpan di `sessionStorage` dan dipulihkan di semua jalur pembuatan player — load awal, auto-recovery, ganti kualitas, dan pergantian video. Loop juga dibersihkan saat berpindah video, dan Auto Next saling meniadakan dengan Loop.
- **Countdown isi ulang MEeLCoin melompat balik ke 5 jam:** jam PHP dan jam MySQL berbeda zona waktu, jadi kolom `DATETIME` yang ditulis `NOW()` terlihat di masa depan. `bootstrap.php` kini menyetel zona waktu tanpa syarat dan `auth/config.php` menyamakan `time_zone` sesi MySQL dengan offset PHP. Aturan lengkapnya ada di `docs/{id,en}/development.md` § Kontrak Waktu.
- **Sweeper cache menghapus setiap cache yang diketahuinya:** pemeriksaan kedaluwarsa membaca TTL `0` sebagai "sudah kedaluwarsa", jadi tiap sweep menghapus cache yang baru ditulis. Kunci waktu tiap keluarga cache kini dicari berurutan.
- **Slot antrean bisa diklaim dua kali:** pemeriksaan "server sibuk" dan INSERT-nya terpisah. `System::claimQueueSlot()` kini membungkusnya dalam `GET_LOCK()` MySQL.
- **GC menghapus artefak job yang masih berjalan:** `GarbageCollector::STALE_SECONDS` 300 → 1200, di atas kedua batas timeout transcode, supaya marker `.processing` milik job hidup tidak terhapus.
- **Rute `/arcade/rhythm/editor` menunjuk berkas yang tidak ada:** sekarang menuju `arcade/rhythm/manage/edit.php`, sama dengan dua URL editor lainnya.
- **`auth/config.php` dimuat dua kali:** memakai `require_once`, jadi header keamanan dan bookkeeping sesi tidak terulang.
- **Ikon Lucide hilang setelah swap htmx:** `assets/js/shared/htmx-lucide.js` mendaftarkan listener di `document`, bukan `document.body` — di halaman yang memuatnya di `<head>`, `document.body` masih `null` sehingga listener tak pernah terpasang.
- **Galat konfigurasi hilang di halaman:** koneksi database gagal dilaporkan lewat `error_log()` supaya pesan aslinya tidak tertutup fatal error.
- **Balasan komentar bisa menempel ke media lain:** `parent_id` sekarang divalidasi — induknya harus ada dan punya kolom media yang sama; kalau tidak, `parent_id` diset `NULL` sehingga komentar menjadi root.
- **Komentar baru tersembunyi di balik jendela 200 baris:** urutan dibalik menjadi `created_at DESC, id DESC` dan ditambahkan parameter `$offset` untuk paginasi.
- **Rantai balasan tanpa batas:** `MediaViewer::MAX_COMMENT_DEPTH` = 5; melewati batas dipromosikan ke root.
- **Counter `views` naik tiap kali halaman dibuka:** `UNIQUE (user_id, video_id, music_id)` tidak menahan apa pun karena MySQL menganggap NULL berbeda. Dipecah jadi dua unique terpisah per jenis media, seperti tabel `interactions`.
- **Rate limit drive tidak pernah aktif:** tabel `drive_files` tidak pernah diisi, jadi batas 10 file/jam tidak berlaku. Setiap unggahan kini dicatat.
- **Antrean hapus tertunda bisa menghapus path di luar root media:** `cleanupPendingDeletions()` kini mewajibkan `realpath()` berada di salah satu root media atau drive.
- **Pratinjau ekspor admin memuat seluruh tabel:** `fetchAll()` menerima batas, dan pratinjau memakai `countFiltered()` + `fetchPage()`.
- **Thumbnail tidak terlihat di admin stats:** Gambar thumbnail video/musik di halaman admin stats kini menggunakan helper `video_thumbnail_url()`/`music_thumbnail_url()` yang sudah menerapkan cache-busting, sehingga thumbnail yang diperbarui langsung tampil.
- **Label bahasa Inggris dan Indonesia tidak konsisten:** Label "Login", "Register", "views", "Reading:", "Watching:", "Browsing Video Library", dll. diseragamkan ke bahasa Indonesia yang sesuai dengan UI aplikasi.
- **Tampilan halaman login/register tidak konsisten:** Judul halaman dan deskripsi meta kini menggunakan label "Masuk" dan "Daftar" yang konsisten dengan UI.
- **Placeholder thumbnail video/musik di halaman admin hilang:** Helper URL thumbnail kini memastikan path yang valid, dan fallback placeholder digunakan bila thumbnail tidak tersedia.
- **Kesalahan bind_param pada upload rhythm game:** Kolom string di `arcade/rhythm/api/upload.php` sebelumnya di-bind dengan tipe integer, menyebabkan nilai tersimpan sebagai `'0'`. Sekarang tipe bind sudah dikoreksi dan diuji terhadap skema.
- **Label "Synced" di halaman admin views tidak terjemahkan:** Label "Synced" dan "No Data" di halaman analitik tayangan kini ditampilkan sebagai "Tersinkron" dan "Tidak Ada Data".
- **Label "views" di halaman admin stats tidak terjemahkan:** Label "views" di statistik admin kini ditampilkan sebagai "tayangan".
- **Label "Diunggah oleh" di kartu uploader admin tidak konsisten:** Label "Diunggah oleh" kini konsisten di semua halaman admin.
- **Label "Unknown" di aktivitas logger tidak terjemahkan:** Label "Unknown" untuk jenis perangkat kini ditampilkan sebagai "Tidak diketahui".
- **Label "Reading:", "Watching:", "Listening:" di aktivitas logger tidak konsisten:** Label aktivitas kini konsisten: "Membaca:", "Menonton:", "Mendengar:".
- **Label "Viewing Profile:" di aktivitas logger tidak konsisten:** Label kini ditampilkan sebagai "Melihat Profile:".
- **Label "Browsing HUB" dan turunannya tidak konsisten:** Label "Browsing ..." kini ditampilkan dalam bahasa Indonesia yang sesuai: "Menjelajahi perpustakaan Video/Musik/Buku/Arcade/Drive", "Membaca Profil", "Menjelajahi HUB".
- **Label "Cover Art" di halaman upload musik tidak konsisten:** Label "Cover Art" kini ditampilkan sebagai "Sampul".
- **Label "Save to MEeL Music" di halaman upload musik tidak konsisten:** Label "Save to MEeL Music" kini ditampilkan sebagai "Simpan ke MEeL Musik".
- **Label "Song Title..." di halaman upload musik tidak konsisten:** Placeholder "Song Title..." kini ditampilkan sebagai "Judul Lagu...".
- **Label "views" di halaman video/musik cards tidak konsisten:** Label "views" di kartu video dan musik kini ditampilkan sebagai "tayangan".
- **Label "views" di halaman profile manage tidak konsisten:** Label "views" di halaman kelola profil kini ditampilkan sebagai "tayangan".
- **Label "PDF Viewer" di halaman baca buku tidak konsisten:** Label iframe PDF kini ditampilkan sebagai "Penampil PDF".
- **Label "Login", "Register" di halaman auth tidak konsisten:** Judul halaman dan deskripsi meta kini konsisten menggunakan "Masuk" dan "Daftar".
- **Label "MEeL | Login", "MEeL | Register" di halaman auth tidak konsisten:** Judul dan og:title kini konsisten menggunakan "MEeL | Masuk" dan "MEeL | Daftar".
- **Label "Foto Saat Ini" dan "Pratinjau Foto" di halaman edit profil tidak konsisten:** Label dalam modal pratinjau foto profil kini konsisten.
- **Variabel `$my_pl_rows` tidak didefinisikan di music/view_playlist.php:** Variabel `$my_pl_rows` kini dideklarasikan sebelum digunakan dalam dropdown playlist.
- **CSS admin tidak terkompresi dan tidak konsisten:** File CSS admin (`assets/css/admin/shared/*.css`, `assets/css/admin/edit/*.css`) dikompresi, dikonsolidasikan, dan disederhanakan untuk meningkatkan performa dan konsistensi.
- **Kode CSS admin mengandung banyak spasi kosong dan komentar:** CSS admin kini dibersihkan dari komentar dan spasi tidak perlu, serta menggunakan sintaks ringkas.
- **Kode PHP admin mengandung banyak spasi kosong dan komentar:** File PHP admin dibersihkan dari komentar dan spasi tidak perlu untuk meningkatkan keterbacaan dan konsistensi.
- **Kode JavaScript admin tidak konsisten:** Beberapa file JavaScript admin dibersihkan dan disederhanakan.
- **Kode PHP di database/backfill_english_metadata.php tidak perlu:** File backfill kini dibersihkan dari spasi dan komentar yang tidak perlu.
- **Dokumentasi HTML/MD menggunakan bahasa Inggris di beberapa tempat:** Halaman dokumentasi HTML dan file index.md kini menggunakan bahasa Indonesia yang konsisten untuk navigasi dan teks statis.

### Security

- **`MEEL_ENV` tidak lagi bisa dipengaruhi header kiriman klien:** hanya dibaca dari `REMOTE_ADDR`; `install.sh` menulis `UseCanonicalName On` di VirtualHost hasil generate. Sebelumnya `Host: localhost` dari penyerang luar cukup menyalakan `display_errors` dan `unsafe-eval` untuk seluruh situs.
- **Otorisasi admin selalu membaca database:** `is_admin()`/`require_admin()` tidak lagi memakai `$_SESSION['role']` sebagai sumber otoritatif, sehingga pencabutan admin berlaku seketika.
- **Menonaktifkan MFA mewajibkan password + kode TOTP:** sesi yang dibajak tidak lagi bisa menurunkan akun ke 1FA dan menghapus kode cadangan. Seed TOTP tidak pernah dirender ulang untuk sesi login.
- **Kode TOTP hanya bisa dipakai sekali:** time-step yang cocok disimpan di `users.mfa_last_step`, dan pembaruan-nya memakai kondisi yang menolak pemakaian ulang — termasuk dua permintaan bersamaan dengan kode sama.
- **Token CSRF tidak lagi ada di URL:** penghapusan media memakai POST dengan token di body form; token tidak lagi masuk ke riwayat browser, access log, atau header `Referer`.
- **Login tidak membocorkan apakah akun ada:** semua kegagalan memakai pesan yang sama, dan `password_verify` boneka dijalankan ketika user tidak ditemukan supaya waktu respons tidak memisahkan kedua cabang.
- **Escaping dilakukan saat render, bukan saat simpan:** konten yang disimpan tetap data mentah. Halaman yang bisa diakses pengunjung anonim tidak lagi menjadi stored XSS begitu penulis kedua mengedit datanya.
- **Otorisasi streaming gagal-terbuka:** `meel_stream_path_allowed()` memakai allowlist prefiks publik yang eksplisit, jadi path yang tidak dikenali ditolak, bukan lolos.
- **Limiter MFA & login berlaku lintas sesi:** bucket `mfa` dan `login` (10 permintaan / 300 detik) dihitung di sisi server — membuang cookie tidak lagi meresetnya.
- **Migrasi gagal berhenti, bukan melanjutkan:** kegagalan dikumpulkan bersama nomor langkahnya, versi **tidak** dicatat, dan proses keluar dengan kode 1 — skema tidak bisa setengah termigrasi permanen.
- **Open redirect ditutup dengan satu helper:** `meel_same_origin_referer()` membandingkan host referer dengan `MEEL_CANONICAL_HOST` yang dikonfigurasi, hanya menerima http/https, dan menolak URL protocol-relative.
- **Unduhan dibatasi ukuran dan durasinya:** `--max-filesize` dan `--match-filter` pada yt-dlp, ditambah pemeriksaan metadata sebelum unduhan dimulai.
- **Webroot ditutup:** `vendor/`, `node_modules/`, `tools/`, `assets/dict/`, dan `storage/` tidak lagi bisa diunduh tanpa autentikasi.
- **Seluruh `.htaccess` kompatibel dengan Apache 2.4:** direktif `Deny from all` dibungkus `IfModule` — tanpa itu Apache 2.4 membuang seluruh `.htaccess` dan membiarkan `controllers/` terbuka.
- **`global $x;` yang tidak pernah dipakai dihapus:** `log_drive_operation()` sempat bergantung pada global `$conn` yang tidak pernah dibaca.
- **Checker keamanan memindai seluruh repo:** berkas yang dipindai naik dari 9 menjadi 21, dan pola open redirect kini dilacak lewat taint, bukan hanya pencarian `HTTP_REFERER` di dalam `header()`.
- **CI gagal pada peringatan apa pun:** keluar kode selain nol kini merah, jadi setiap peringatan tidak lagi ditunda tanpa batas.
- **Bypass statis thumbnail video/musik:** Thumbnail video dan musik kini dapat disajikan langsung oleh Apache bila symlink storage aktif (bypass statis), dengan fallback ke handler PHP. Konfigurasi Apache di `.htaccess` dan direktori upload menerapkan `Cache-Control: public` untuk thumbnail publik, sementara thumbnail buku tetap dilayani melalui PHP dengan `Cache-Control: private`.
- **Pemaksaan MIME type untuk thumbnail webp/avif:** Root `.htaccess` dan template `.htaccess` di direktori upload kini memaksa `Content-Type: image/webp` dan `image/avif` untuk thumbnail, mencegah response "inherit" dari konfigurasi legacy.
- **Penghapusan Pragma/Expires dari response media:** `meel_serve_media_file()` menghapus header `Pragma` dan `Expires` yang dikirim oleh `session_start()` untuk memastikan Cache-Control media tidak bentrok dengan session-based caching.

## [2.2.0] - 2026-10-31

### Added
-**FFmpeg-lite bawaan:** Bundel `tools/ffmpeg-lite/ffmpeg` dan `ffprobe` disertakan sebagai default untuk instalasi baru. Proses instalasi otomatis mendeteksi dan menggunakan binary bawaan bila tersedia, dengan fallback ke path sistem bila tidak. Dokumentasi pembangunan FFmpeg-lite tersedia di `tools/ffmpeg-lite/README.md` dan `tools/ffmpeg-lite/BUILD-INFO.txt`.
- **Cache-busting URL untuk thumbnail dan gambar profil:** Helper baru `video_thumbnail_url()`, `music_thumbnail_url()`, `book_thumbnail_url()`, dan `meel_profile_image_url()` menambahkan parameter `?v=<mtime>` untuk cache-busting instan. URL ini digunakan di seluruh aplikasi untuk memastikan pembaruan thumbnail langsung tampil tanpa mengubah Cache-Control 7 hari.
- **Cache service worker khusus untuk thumbnail:** Service worker (`sw.js.php`) kini memiliki cache khusus `meel-thumbs-<versi>` dengan TTL 7 hari dan mekanisme refresh otomatis untuk entri lama, memastikan thumbnail selalu segar.

### Changed
- **Path resolution menggunakan `__DIR__`:** 282 `require`/`include` dan 47 pemanggilan `filemtime()` kini menggunakan `__DIR__` untuk menghindari loading `config.php` yang salah saat halaman di-include dari lokasi berbeda.
- **Editor admin musik/video berbagi satu berkas:** `admin/includes/media_editor.php` kini digunakan bersama oleh kedua jenis media, menghilangkan duplikasi kode dan menyederhanakan pemeliharaan.
- **Validasi upload teks (lirik/subtitle) terpusat:** `meel_validate_text_upload()` di `modules/core/helpers/text_upload.php` menjadi titik validasi tunggal, dengan `validate_lyrics_file()` dan `validate_subtitle_file()` sebagai pembungkus ringan.
- **Repository aktivitas dan antrean admin terpusat:** `modules/media/AdminFilteredRepository.php` menjadi superclass untuk semua repository admin, dengan subclass hanya menentukan tabel, alias, dan filter spesifik.
- **Pemetaan stage progres ke handler:** `BrowserProgressObserver::STAGE_HANDLERS` menggantikan `switch` panjang, memastikan stage yang dipancarkan tidak hilang diam-diam.
- **Pemisahan aturan proxy validasi:** Logika parsing, penerusan, dan relay protokol proxy dipindahkan ke `modules/auth/ValidatingProxyProtocol.php`, memungkinkan pengujian unit tanpa menjalankan server.
- **Konsolidasi dokumentasi:** 28 file markdown menjadi 24, 22.372 baris menjadi 17.588. File `info.md` digabung ke `modules.md`, `upload-issues.md` ke `troubleshooting.md`, dan `problem-solved.md` dihapus. Nav viewer berkurang dari 13 dokumen menjadi 12.
- **Cache HTTP thumbnail dan gambar profil diperpanjang:** Thumbnail video/musik dan gambar profil kini menggunakan `Cache-Control: public, max-age=604800, stale-while-revalidate=86400` (7 hari). Thumbnail buku tetap `private` dengan batas waktu yang sama untuk menjaga privasi.
- **Bypass statis untuk thumbnail publik:** Apache kini dapat menyajikan thumbnail video/musik langsung bila symlink storage aktif (bypass statis), dengan fallback ke handler PHP. Konfigurasi di `.htaccess`, `video/upload/.htaccess`, `music/upload/.htaccess`, dll. menerapkan aturan ini.
- **Pemaksaan MIME type untuk thumbnail:** Root `.htaccess` dan template `.htaccess` di direktori upload kini memaksa `Content-Type` yang benar untuk webp/avif/jpg/png/gif/avif, mencegah response "inherit" dari konfigurasi legacy.
- **Penghapusan header Pragma/Expires dari response media:** `meel_serve_media_file()` membersihkan header `Pragma` dan `Expires` yang dikirim oleh `session_start()` untuk memastikan Cache-Control media tidak bentrok dengan session-based caching.
- **Thumbnail tidak memulai session di stream.php:** Request thumbnail kini melewati `meel_boot_session()` di `video/stream.php`, menghindari pengiriman `Set-Cookie` dan header session-based caching yang menghalangi cache browser/CDN.

### Fixed
- **Overlay "Sambungan Terputus" muncul sendiri saat video di-loop:** Loop video memicu recovery berulang. `recovery.js` kini memberi *grace period* 8 detik sebelum eskalasi, dan hls.js diberi tahu posisi tujuan saat loop. Lihat `docs/{id,en}/troubleshooting.md` untuk detail.
- **Status Loop Playback ter-reset setiap refresh:** Status loop kini disimpan di `sessionStorage` dan dipulihkan di semua jalur pembuatan player (load awal, auto-recovery, ganti kualitas, pergantian video). Loop dibersihkan saat berpindah video, dan Auto Next saling meniadakan dengan Loop.
- **Countdown isi ulang MEeLCoin melompat balik ke 5 jam:** Perbedaan zona waktu PHP dan MySQL menyebabkan kolom `DATETIME` terlihat di masa depan. `bootstrap.php` menetapkan zona waktu tanpa syarat, dan `auth/config.php` menyamakan `time_zone` sesi MySQL dengan offset PHP. Lihat `docs/{id,en}/development.md` § Kontrak Waktu.
- **Sweeper cache menghapus cache yang baru ditulis:** Pemeriksaan kedaluwarsa salah membaca TTL `0` sebagai "kedaluwarsa", menyebabkan semua cache terhapus. Kunci waktu kini dicari berurutan per keluarga cache.
- **Slot antrean bisa diklaim dua kali:** Pemeriksaan "server sibuk" dan INSERT terpisah. `System::claimQueueSlot()` kini menggunakan `GET_LOCK()` MySQL untuk atomisitas.
- **GC menghapus artefak job yang masih berjalan:** `GarbageCollector::STALE_SECONDS` dinaikkan dari 300 menjadi 1200 (di atas timeout transcode), mencegah penghapusan marker `.processing` milik job hidup.
- **Rute `/arcade/rhythm/editor` menunjuk berkas yang tidak ada:** Sekarang mengarah ke `arcade/rhythm/manage/edit.php`, konsisten dengan editor lainnya.
- **`auth/config.php` dimuat dua kali:** Menggunakan `require_once` untuk mencegah duplikasi header keamanan dan bookkeeping sesi.
- **Ikon Lucide hilang setelah swap htmx:** Listener didaftarkan di `document` bukan `document.body`, mencegah masalah saat halaman memuat script di `<head>`.
- **Galat konfigurasi tidak terlihat di halaman:** Koneksi database gagal dilaporkan lewat `error_log()` agar pesan asli tidak tertutup fatal error.
- **Balasan komentar bisa menempel ke media lain:** `parent_id` kini divalidasi — induk harus ada dan memiliki kolom media yang sama; bila tidak, `parent_id` diset `NULL` sehingga komentar menjadi root.
- **Komentar baru tersembunyi di balik 200 baris:** Urutan dibalik menjadi `created_at DESC, id DESC`, dan parameter `$offset` ditambahkan untuk paginasi.
- **Rantai balasan tanpa batas:** `MediaViewer::MAX_COMMENT_DEPTH` = 5; melewati batas dipromosikan ke root.
- **Counter `views` naik tiap kali halaman dibuka:** `UNIQUE (user_id, video_id, music_id)` tidak berfungsi karena MySQL menganggap NULL berbeda. Sekarang dipecah menjadi dua unique terpisah per jenis media, seperti tabel `interactions`.
- **Rate limit drive tidak pernah aktif:** Tabel `drive_files` tidak pernah diisi, menyebabkan batas 10 file/jam tidak berlaku. Setiap unggahan kini dicatat.
- **Antrean hapus tertunda bisa menghapus path di luar root media:** `cleanupPendingDeletions()` kini memeriksa `realpath()` berada di salah satu root media atau drive.
- **Pratinjau ekspor admin memuat seluruh tabel:** `fetchAll()` menerima batas, dan pratinjau menggunakan `countFiltered()` + `fetchPage()`.
- **Thumbnail tidak terlihat di admin stats:** Gambar thumbnail video/musik di halaman admin stats kini menggunakan helper `video_thumbnail_url()`/`music_thumbnail_url()` yang menerapkan cache-busting, sehingga thumbnail yang diperbarui langsung tampil.
- **Label bahasa Inggris dan Indonesia tidak konsisten:** Label seperti "Login", "Register", "views", "Reading:", "Watching:", "Browsing Video Library", dll. diseragamkan ke bahasa Indonesia yang sesuai dengan UI aplikasi.
- **Tampilan halaman login/register tidak konsisten:** Judul halaman dan deskripsi meta kini menggunakan label "Masuk" dan "Daftar" yang konsisten.
- **Placeholder thumbnail video/musik di halaman admin hilang:** Helper URL thumbnail memastikan path valid, dan fallback placeholder digunakan bila thumbnail tidak tersedia.
- **Kesalahan bind_param pada upload rhythm game:** Kolom string di `arcade/rhythm/api/upload.php` sebelumnya di-bind dengan tipe integer, menyebabkan nilai tersimpan sebagai `'0'`. Sekarang tipe bind dikoreksi dan diuji terhadap skema.
- **Label "Synced" di halaman admin views tidak terjemahkan:** Label "Synced" dan "No Data" kini ditampilkan sebagai "Tersinkron" dan "Tidak Ada Data".
- **Label "views" di halaman admin stats tidak terjemahkan:** Label "views" kini ditampilkan sebagai "tayangan".
- **Label "Diunggah oleh" di kartu uploader admin tidak konsisten:** Label kini konsisten di semua halaman admin.
- **Label "Unknown" di aktivitas logger tidak terjemahkan:** Label "Unknown" untuk jenis perangkat kini ditampilkan sebagai "Tidak diketahui".
- **Label "Reading:", "Watching:", "Listening:" di aktivitas logger tidak konsisten:** Label aktivitas kini konsisten: "Membaca:", "Menonton:", "Mendengar:".
- **Label "Viewing Profile:" di aktivitas logger tidak konsisten:** Label kini ditampilkan sebagai "Melihat Profile:".
- **Label "Browsing HUB" dan turunannya tidak konsisten:** Label "Browsing ..." kini ditampilkan dalam bahasa Indonesia: "Menjelajahi perpustakaan Video/Musik/Buku/Arcade/Drive", "Membaca Profil", "Menjelajahi HUB".
- **Label "Cover Art" di halaman upload musik tidak konsisten:** Label "Cover Art" kini ditampilkan sebagai "Sampul".
- **Label "Save to MEeL Music" di halaman upload musik tidak konsisten:** Label "Save to MEeL Music" kini ditampilkan sebagai "Simpan ke MEeL Musik".
- **Label "Song Title..." di halaman upload musik tidak konsisten:** Placeholder "Song Title..." kini ditampilkan sebagai "Judul Lagu...".
- **Label "views" di halaman video/musik cards tidak konsisten:** Label "views" kini ditampilkan sebagai "tayangan".
- **Label "views" di halaman profile manage tidak konsisten:** Label "views" kini ditampilkan sebagai "tayangan".
- **Label "PDF Viewer" di halaman baca buku tidak konsisten:** Label iframe PDF kini ditampilkan sebagai "Penampil PDF".
- **CSS admin tidak terkompresi dan tidak konsisten:** File CSS admin (`assets/css/admin/shared/*.css`, `assets/css/admin/edit/*.css`) dikompresi, dikonsolidasikan, dan disederhanakan untuk meningkatkan performa dan konsistensi.
- **Kode CSS admin mengandung banyak spasi kosong dan komentar:** CSS admin kini dibersihkan dari komentar dan spasi tidak perlu, serta menggunakan sintaks ringkas.
- **Kode PHP admin mengandung banyak spasi kosong dan komentar:** File PHP admin dibersihkan dari komentar dan spasi tidak perlu untuk meningkatkan keterbacaan dan konsistensi.
- **Kode JavaScript admin tidak konsisten:** Beberapa file JavaScript admin dibersihkan dan disederhanakan.
- **Kode PHP di database/backfill_english_metadata.php tidak perlu:** File backfill kini dibersihkan dari spasi dan komentar yang tidak perlu.
- **Dokumentasi HTML/MD menggunakan bahasa Inggris di beberapa tempat:** Halaman dokumentasi HTML dan file index.md kini menggunakan bahasa Indonesia yang konsisten untuk navigasi dan teks statis.
- **Variabel `$my_pl_rows` tidak didefinisikan di music/view_playlist.php:** Variabel kini dideklarasikan sebelum digunakan dalam dropdown playlist.

### Security
- **`MEEL_ENV` tidak lagi bisa dipengaruhi header kiriman klien:** Hanya dibaca dari `REMOTE_ADDR`; `install.sh` menulis `UseCanonicalName On` di VirtualHost hasil generate. Sebelumnya `Host: localhost` dari penyerang luar cukup menyalakan `display_errors` dan `unsafe-eval` untuk seluruh situs.
- **Otorisasi admin selalu membaca database:** `is_admin()`/`require_admin()` tidak lagi memakai `$_SESSION['role']` sebagai sumber otoritatif, sehingga pencabutan admin berlaku seketika.
- **Menonaktifkan MFA mewajibkan password + kode TOTP:** Sesi yang dibajak tidak lagi bisa menurunkan akun ke 1FA dan menghapus kode cadangan. Seed TOTP tidak pernah dirender ulang untuk sesi login.
- **Kode TOTP hanya bisa dipakai sekali:** Time-step yang cocok disimpan di `users.mfa_last_step`, dan pembaruannya memakai kondisi yang menolak pemakaian ulang — termasuk dua permintaan bersamaan dengan kode sama.
- **Token CSRF tidak lagi ada di URL:** Penghapusan media memakai POST dengan token di body form; token tidak lagi masuk ke riwayat browser, access log, atau header `Referer`.
- **Login tidak membocorkan apakah akun ada:** Semua kegagalan memakai pesan yang sama, dan `password_verify` boneka dijalankan ketika user tidak ditemukan supaya waktu respons tidak memisahkan kedua cabang.
- **Escaping dilakukan saat render, bukan saat simpan:** Konten yang disimpan tetap data mentah. Halaman yang bisa diakses pengunjung anonim tidak lagi menjadi stored XSS begitu penulis kedua mengedit datanya.
- **Otorisasi streaming gagal-terbuka:** `meel_stream_path_allowed()` memakai allowlist prefiks publik yang eksplisit, jadi path yang tidak dikenali ditolak, bukan lolos.
- **Limiter MFA & login berlaku lintas sesi:** Bucket `mfa` dan `login` (10 permintaan / 300 detik) dihitung di sisi server — membuang cookie tidak lagi meresetnya.
- **Migrasi gagal berhenti, bukan melanjutkan:** Kegagalan dikumpulkan bersama nomor langkahnya, versi **tidak** dicatat, dan proses keluar dengan kode 1 — skema tidak bisa setengah termigrasi permanen.
- **Open redirect ditutup dengan satu helper:** `meel_same_origin_referer()` membandingkan host referer dengan `MEEL_CANONICAL_HOST` yang dikonfigurasi, hanya menerima http/https, dan menolak URL protocol-relative.
- **Unduhan dibatasi ukuran dan durasinya:** `--max-filesize` dan `--match-filter` pada yt-dlp, ditambah pemeriksaan metadata sebelum unduhan dimulai.
- **Webroot ditutup:** `vendor/`, `node_modules/`, `tools/`, `assets/dict/`, dan `storage/` tidak lagi bisa diunduh tanpa autentikasi.
- **Seluruh `.htaccess` kompatibel dengan Apache 2.4:** Direktif `Deny from all` dibungkus `IfModule` — tanpa itu Apache 2.4 membuang seluruh `.htaccess` dan membiarkan `controllers/` terbuka.
- **`global $x;` yang tidak pernah dipakai dihapus:** `log_drive_operation()` sempat bergantung pada global `$conn` yang tidak pernah dibaca.
- **Checker keamanan memindai seluruh repo:** Berkas yang dipindai naik dari 9 menjadi 21, dan pola open redirect kini dilacak lewat taint, bukan hanya pencarian `HTTP_REFERER` di dalam `header()`.
- **CI gagal pada peringatan apa pun:** Keluar kode selain nol kini merah, jadi setiap peringatan tidak lagi ditunda tanpa batas.
- **Bypass statis thumbnail publik:** Thumbnail video/musik kini dapat disajikan langsung oleh Apache bila symlink storage aktif, dengan fallback ke handler PHP. Konfigurasi Apache menerapkan `Cache-Control: public` untuk thumbnail publik, sementara thumbnail buku tetap dilayani melalui PHP dengan `Cache-Control: private`.
- **Pemaksaan MIME type untuk thumbnail webp/avif:** Root `.htaccess` dan template `.htaccess` di direktori upload kini memaksa `Content-Type: image/webp` dan `image/avif` untuk thumbnail, mencegah response "inherit" dari konfigurasi legacy.
- **Penghapusan Pragma/Expires dari response media:** `meel_serve_media_file()` menghapus header `Pragma` dan `Expires` yang dikirim oleh `session_start()` untuk memastikan Cache-Control media tidak bentrok dengan session-based caching.


## [2.1.4] - 2026-10-27

### Added

- **Dukungan WebGPU untuk AI Upscale:** Model upscale lokal (MEeLScale, FSRCNN) kini dapat menggunakan WebGPU bila tersedia, meningkatkan performa dibanding CPU. Dokumentasi dan konfigurasi tersedia di `docs/{id,en}/configuration.md` § AI Upscale.

### Changed

- **Ekstrak Arcade sebagai ekstensi terpisah:** Modul arcade (9 game) dipindahkan ke ekstensi terpisah dengan database dan migrasi sendiri. Dokumentasi dan rilis kini terpisah antara Core dan Arcade. Lihat `CHANGELOG-arcade.md` untuk perubahan spesifik Arcade.

### Fixed

- **Upscale AI tidak berfungsi di beberapa browser:** Model upscale kini dimuat secara lazy-load dari `assets/models/`, dan pengecekan WebGPU dilakukan sebelum inisialisasi.

### Security

- **Peningkatan validasi unduhan:** yt-dlp kini menggunakan `--max-filesize` dan `--match-filter` untuk membatasi ukuran dan durasi unduhan, mencegah abuse bandwidth.
