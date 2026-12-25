# 📊 Benchmark Elo AI

Halaman ini melaporkan kekuatan empiris lima tingkat AI catur Arcade (Mudah,
Sedang, Sulit, Ahli, Extreme/Berbahaya) melawan Stockfish 19 Lite WASM. Isinya
mencakup dua run final pada skala nominal, build lawan, dan set 12 pembukaan
lama yang sama: **run Easy–Expert 576 game** (`full-20261222`, 144 game per
tingkat) dan **run Extreme 144 game** (`extreme-20261222`, 72 game melawan
`2200` dan 72 melawan `2400`). Ringkasan agregat terpisah untuk mode WASM
`extreme-upgrade` dari run `merged` (144 game, 72 per acuan) juga dilaporkan
di bawah; game/log mentah run tersebut tidak tersedia. Run head-to-head 96 game
yang lebih baru (`h2h-20261224-final`) membandingkan kedua mode upgrade langsung
melawan baseline JS produksinya pada pembukaan bersama, dengan validasi replay.
Run lanjutan 48 game (`h2h-20261225-extreme-vs-expert-upgrade`) membandingkan
`extreme` JS dengan `expert-upgrade` untuk memeriksa posisi lintas mode.
Harness benchmark manual berada di folder
`benchmark/chess-elo/` yang di-gitignore dan bukan bagian dari `node --test`
maupun `composer test:all`.

## Ringkasan Eksekutif

Run Easy–Expert memainkan **576 game final** (144 per tingkat kesulitan),
didahului oleh **288 game penyaringan** dan **192 game kalibrasi acuan**. Run
Extreme memainkan **144 game final** tanpa fase penyaringan atau kalibrasi
terpisah. Semua game final di kedua run lolos validasi replay langkah demi
langkah; tidak ada crash, langkah ilegal, atau kalah waktu pada set final.
Estimasi di bawah memakai hanya 720 game final dari kedua run; game penyaringan
dan kalibrasi Easy–Expert dipakai untuk memilih acuan dan mendiagnosis skala.

Estimasi Elo relatif pada skala nominal `UCI_Elo` Stockfish (interval
kepercayaan bootstrap 95%):

- **Mudah:** 860 (IK 95% 775–926; rentang UI **750-950**)
- **Sedang:** 1563 (IK 95% 1513–1616; rentang UI **1500-1650**)
- **Sulit:** 2015 (IK 95% 1951–2078; rentang UI **1950-2100**)
- **Ahli:** 2358 (IK 95% 2304–2414; rentang UI **2300-2450**)
- **Extreme:** 2469 (IK 95% 2416–2527; rentang UI **2400-2550**)

Kelima tingkat terpisah pada skala nominal: setiap pasangan berurutan memiliki
interval kepercayaan 95% yang tidak tumpang tindih (Mudah < Sedang < Sulit <
Ahli < Extreme). Mudah diekstrapolasi jauh di bawah acuan nominal minimum;
Sedang berada di sekitar 1560; Sulit sedikit di atas 2000; Ahli sekitar 2360;
Extreme sekitar 2470, mencetak 77.1% melawan acuan `2200` dan 65.3% melawan
`2400`. Ahli dan Extreme diukur pada run terpisah, jadi celah sempit antara
batas kepercayaannya (2414 vs 2416) tidak boleh ditafsirkan berlebihan.

Skala utama memakai label `UCI_Elo` nominal yang dikonfigurasi pada Stockfish,
bukan rating acuan hasil self-play; kalibrasi di bawah menunjukkan mengapa
label tersebut tidak boleh dianggap sebagai penggaris Elo yang linear.

## Hasil Elo

Estimasi Elo bersifat relatif terhadap skala nominal `UCI_Elo` Stockfish
(lihat [Keterbatasan](#keterbatasan)). Interval kepercayaan adalah interval
bootstrap persentil 95% atas game final. Menang/Remis/Kalah adalah jumlah game
final dan Total adalah jumlahnya.

| Kesulitan | Estimasi Elo | Interval Kepercayaan | Menang | Remis | Kalah | Total |
|---|---|---|---|---|---|---|
| Mudah | 860 | 775–926 | 0 | 19 | 125 | 144 |
| Sedang | 1563 | 1513–1616 | 77 | 26 | 41 | 144 |
| Sulit | 2015 | 1951–2078 | 52 | 28 | 64 | 144 |
| Ahli | 2358 | 2304–2414 | 64 | 38 | 42 | 144 |
| Extreme | 2469 | 2416–2527 | 84 | 37 | 23 | 144 |

Pasangan acuan final (setiap tingkat memainkan 144 game):

| Kesulitan | Acuan final | Game per acuan |
|---|---|---|
| Mudah | `w1`, `w2`, `1320` | 48 masing-masing |
| Sedang | `1320`, `1600` | 72 masing-masing |
| Sulit | `1900`, `2200` | 72 masing-masing |
| Ahli | `2200`, `2400` | 72 masing-masing |
| Extreme | `2200`, `2400` | 72 masing-masing |

Extreme memakai pasangan acuan yang sama dengan Ahli dalam run 144 game
terpisah (`extreme-20261222`). Run ini tidak memiliki fase penyaringan atau
kalibrasi awal; interval kepercayaan per acuan bersifat deskriptif.

### Kalibrasi Acuan

Label `UCI_Elo` Stockfish tidak berjarak linear pada build ini. Kalibrasi
self-play terpisah (24 game per pasangan, dua proses Stockfish 19 Lite
single-thread independen, `movetime 100`) menghasilkan rating relatif berikut
dengan jangkar `1320 = 1320`:

| Pasangan (A:B) | Game | Skor B | Rating B | IK 95% |
|---|---:|---:|---:|---|
| `1320:1600` | 24 | 0.9792 | 1989 | 1790–2916 |
| `1600:1900` | 24 | 0.6042 | 2062 | 1931–2221 |
| `1900:2200` | 24 | 0.7292 | 2234 | 2091–2436 |
| `2200:2400` | 24 | 0.7500 | 2425 | 2292–2608 |
| `2400:max` | 24 | 1.0000 | 3927* | 3927–3927 |
| `1320:w1` | 24 | 0.3958 | 1247 | 1088–1378 |
| `w1:w2` | 24 | 0.4583 | 1218 | 1075–1351 |
| `w2:w3` | 24 | 0.6250 | 1307 | 1174–1473 |

\* `max` menang 24 dari 24 game; nilai fit-nya adalah batas bawah
ekstrapolasi. `w1` adalah `UCI_Elo 1320` dengan `movetime 10`; `w2` adalah
`UCI_Elo 1320` dengan `go nodes 100`; `w3` adalah `UCI_Elo 1320` dengan
`go nodes 1`; `max` adalah Stockfish kekuatan penuh dengan `movetime 100`.

Estimasi MEeL utama karena itu memakai **label nominal yang dikonfigurasi**
sebagai skala acuan. Khususnya, selisih 300 unit label (misalnya `1600` ke
`1900`) bukan berarti 300 Elo pada build ini. Acuan lemah `w1`, `w2`, dan `w3`
membawa label nominal `1320`; rating self-play-nya menunjukkan bahwa mereka
sedikit lebih lemah dalam praktik, sehingga menambah ketidakpastian model pada
Mudah.

## Hasil Performa

Waktu berpikir dalam milidetik (ms) per langkah MEeL; node adalah node
pencarian MEeL per langkah. CPU dan RAM adalah snapshot sistem per game.
Stabilitas mencatat kegagalan replay, langkah ilegal, crash, atau timeout pada
game final.

| Kesulitan | Rata-rata waktu berpikir | Maks waktu berpikir | Rata-rata node | CPU | RAM | Stabilitas |
|---|---|---|---|---|---|---|
| Mudah | 0.2 ms | 3.34 ms | 18.7 | 15.1% rata-rata / 45.9% maks | 181 MB rata-rata / 190 MB maks | 144 valid, 0 kegagalan replay |
| Sedang | 6.2 ms | 58.88 ms | 713.4 | 13.4% rata-rata / 18.2% maks | 188.8 MB rata-rata / 192 MB maks | 144 valid, 0 kegagalan replay |
| Sulit | 91.6 ms | 907.4 ms | 9415.4 | 12.0% rata-rata / 22.9% maks | 197.5 MB rata-rata / 218 MB maks | 144 valid, 0 kegagalan replay |
| Ahli | 600.9 ms | 2400.4 ms | 74452 | 12.3% rata-rata / 25.2% maks | 218.8 MB rata-rata / 220 MB maks | 144 valid, 0 kegagalan replay |
| Extreme | 1978.5 ms | 7888.04 ms | 252566.4 | 15.3% rata-rata / 28.5% maks | 240.9 MB rata-rata / 262 MB maks | 144 valid, 0 kegagalan replay |

- Batas waktu bersifat lunak untuk Sulit (900 ms), Ahli (1800 ms), dan Extreme
  (2600 ms): 4 langkah Sulit, 489 langkah Ahli, dan 3525 langkah Extreme
  melewati batas nominal dalam waktu dinding (maksimum 907.4 ms, 2400.4 ms, dan
  7888.04 ms); Mudah dan Sedang tanpa batas waktu. Rata-rata kedalaman selesai
  Ahli 5.8 (kedalaman maksimum 6); rata-rata kedalaman selesai Extreme 7.
- Semua 720 game final di kedua run lolos validasi replay dengan 0 kegagalan
  replay dan 0 record tidak valid. Skakmat / remis normal / stalemate /
  adjudikasi 160 ply: Mudah 125/0/0/19; Sedang 118/7/1/18; Sulit 116/7/0/21;
  Ahli 106/12/0/26; Extreme 107/6/0/31. Batas 160 ply dihitung remis.
- Snapshot sistem tetap di bawah cutoff termal 95°C (maksimum 82°C Mudah, 83°C
  Sedang, 83°C Sulit, 84°C Ahli, 83°C Extreme); benchmark berjalan satu game
  pada satu waktu dengan governor `powersave` bawaan dan tanpa GPU.

## Ringkasan Upgrade Beracuan (`extreme-upgrade`, run `merged`)

Ringkasan terpisah dari 144 game untuk mode WASM `extreme-upgrade` (72 game
melawan `2200` dan 72 melawan `2400`) tercatat dari run `merged`. Hanya data
ringkasan agregat yang tersedia; game/log mentah tidak dapat diakses, sehingga
rincian per pembukaan/warna dan audit ulang langkah demi langkah tidak dapat
dilakukan. Ringkasan melaporkan **144/144 game selesai, 0 kegagalan**.

| Tingkat | Acuan | Game | M | R | K | Skor | Estimasi Elo | IK 95% |
|---|---:|---:|---:|---:|---:|---:|---:|---|
| `extreme-upgrade` | 2200 | 72 | 55 | 7 | 10 | 81,25% | 2455 | 2372–2561 |
| `extreme-upgrade` | 2400 | 72 | 39 | 12 | 21 | 62,50% | 2489 | 2410–2566 |
| **Keseluruhan** | — | **144** | **94** | **19** | **31** | **71,88%** | **2476** | **2419–2540** |

Ringkasan performa: rata-rata waktu berpikir **5546 ms**, maksimum **6051 ms**,
**0 langkah melewati batas waktu**, rata-rata **1.582.526 node**, rata-rata
kedalaman **10,17**, dan **8.779 langkah total**. Nilai maksimum 51 ms di atas
batas nominal 6000 ms, tetapi harness tetap menghitungnya sebagai 0 over budget
karena toleransi. Throughput rata-rata sekitar 285 ribu node/detik, atau sekitar
13,89 miliar node sepanjang run.

Dibanding run Extreme JS lama (Elo 2469, IK 95% 2416–2527; rata-rata 1978,5 ms,
252.566 node, kedalaman 7, 3525 langkah melewati batas), `extreme-upgrade`
memakai waktu/node jauh lebih banyak dan mencapai kedalaman lebih tinggi, tetapi
estimasi Elo hanya sekitar 7 poin lebih tinggi; interval kepercayaannya banyak
tumpang tindih. Target pengembangan ~3000 belum tercapai dalam ringkasan ini,
dan `expert-upgrade` belum di-benchmark terhadap acuan. Ringkasan ini juga
mendahului optimasi WASM dan perbaikan stack berikutnya, jadi Elo beracuan,
rata-rata waktu, dan jumlah node belum diukur ulang.

## Benchmark Head-to-Head Mode Upgrade (run `h2h-20261224-final`)

Runtime WASM pasca-optimasi dibandingkan head-to-head melawan level `expert` dan
`extreme` JavaScript produksi memakai harness yang sama
(`benchmark/chess-elo/head-to-head.mjs`, lokal/diabaikan Git) dan kode
worker/pencarian produksi yang persis. Tiap pasangan memainkan seluruh 24
pembukaan `openings-v2.json` satu kali dengan tiap warna (48 game per pasangan,
total 96), dengan 10 proses worker paralel, tanpa buku pembukaan, tanpa jeda UI,
dan adjudikasi remis pada 160 ply. Mode upgrade memakai budget produksi
4000 ms / depth 64 (`expert-upgrade`) dan 6000 ms / depth 64
(`extreme-upgrade`); baseline JS memakai 1800 ms / depth 6 untuk Expert dan
2600 ms / depth 8 untuk Extreme. Setiap game divalidasi ulang. Log dan ringkasan
mentah tetap lokal/diabaikan Git.

| Pasangan (JS produksi vs upgrade) | Game | M | R | K | Skor upgrade | Selisih Elo | IK 95% | Putih / Hitam |
|---|---:|---:|---:|---:|---:|---:|---:|---:|
| `expert` vs `expert-upgrade` | 48 | 41 | 6 | 1 | 91,67% | +417 | +307…+597 | 91,7% / 91,7% |
| `extreme` vs `extreme-upgrade` | 48 | 38 | 10 | 0 | 89,58% | +374 | +280…+504 | 89,6% / 89,6% |

Semua 96 game selesai dengan **0 record invalid, 0 kegagalan/trap, dan 0 error
replay**. Kedua level upgrade mencetak skor positif dengan kedua warna,
mendukung kesimpulan bahwa mode pasca-optimasi lebih kuat daripada baseline JS
pasangannya pada kondisi ini. Performa perwakilan (upgrade vs JS): rata-rata
waktu berpikir 2902 vs 957 ms (Expert) dan 4356 vs 2314 ms (Extreme); rata-rata
kedalaman 12,09 vs 5,65 dan 12,48 vs 6,41; rata-rata node 1.145.075 vs 41.124
dan 1.853.680 vs 121.532. Waktu maksimum teramati 4060 ms (Expert upgrade),
6007 ms (Extreme upgrade), 1841 ms (Expert JS), dan 2614 ms (Extreme JS);
harness mencatat 0 langkah melewati toleransi batas+100 ms. Ini estimasi relatif
head-to-head pada pembukaan bersama, bukan rating absolut beracuan Stockfish,
dan budget/kondisinya berbeda dari run acuan di atas.

## Benchmark Lintas Mode (`extreme` vs `expert-upgrade`, run `h2h-20261225-extreme-vs-expert-upgrade`)

Run lanjutan 48 game membandingkan `extreme` JavaScript produksi (2600 ms /
depth 8) melawan `expert-upgrade` (4000 ms / depth 64) memakai worker dan kode
produksi yang sama, 24 pembukaan `openings-v2.json` masing-masing dengan kedua
warna, 10 worker paralel, tanpa buku pembukaan/jeda UI, dan adjudikasi remis
160 ply. Semua 48 game valid dengan 0 record invalid, 0 trap/error, dan 0
kegagalan validasi replay.

```bash
node benchmark/chess-elo/head-to-head.mjs --run h2h-20261225-extreme-vs-expert-upgrade --games 48 --max-plies 160 --workers 10 --pairs extreme-vs-expert-upgrade
```

| Pasangan (JS produksi vs upgrade) | Game | M | R | K | Skor upgrade | Selisih Elo | IK 95% | Putih / Hitam |
|---|---:|---:|---:|---:|---:|---:|---:|---:|
| `extreme` vs `expert-upgrade` | 48 | 34 | 12 | 2 | 83,33% | +280 | +191…+394 | 87,5% / 79,2% |

Hasil berakhir pada 36 skakmat, 9 remis (3 di antaranya adjudikasi 160 ply),
dan 0 stalemate; rata-rata 104,83 ply per game. Performa perwakilan:
`extreme` rata-rata 2118,83 ms (maksimum 2625,49 ms), kedalaman rata-rata 6,63,
120.981 node; `expert-upgrade` rata-rata 2908,23 ms (maksimum 4005,13 ms),
kedalaman rata-rata 12,7, 1.373.884 node; harness mencatat 0 langkah melewati
toleransi batas+100 ms untuk keduanya. Keunggulan `expert-upgrade` signifikan
pada sampel ini dan konsisten di kedua warna (Putih 87,5%, Hitam 79,2%),
sehingga `expert-upgrade` lebih kuat daripada `extreme` JS meskipun namanya
berasal dari tingkat Ahli. Ini estimasi relatif head-to-head, bukan Elo absolut
beracuan Stockfish. `expert-upgrade` dan `extreme-upgrade` belum diadu langsung;
urutan di dalam grup upgrade mengikuti tingkat/budget, bukan klaim peringkat
terukur di antara keduanya.

## Analisis Kekuatan

- **Urutan dan pemisahan:** Estimasi nominal final adalah Mudah 860 (IK 95%
  775–926), Sedang 1563 (1513–1616), Sulit 2015 (1951–2078), Ahli 2358
  (2304–2414), dan Extreme 2469 (2416–2527). Interval kepercayaan berurutan
  tidak tumpang tindih, jadi kelima tingkat terurut sesuai rencana pada skala
  ini. Skor keseluruhan mentah tidak monoton (Mudah 6.6%, Sedang 62.5%, Sulit
  45.8%, Ahli 57.6%, Extreme 71.2%) karena tiap tingkat melawan pasangan acuan
  berbeda; bandingkan estimasi nominalnya.
- **Posisi mode upgrade lintas tingkat:** Dari run 96 game, `expert-upgrade`
  mengalahkan `expert` (+417 Elo) dan `extreme-upgrade` mengalahkan `extreme`
  (+374 Elo). Run lanjutan 48 game menunjukkan `expert-upgrade` juga mengalahkan
  `extreme` JS (+280 Elo, IK 95% +191…+394, 83,33%), konsisten di kedua warna.
  Karena itu kedua mode upgrade ditempatkan setelah lima tingkat standar di grup
  **Mode Upgrade** pada UI; angka-angka ini relatif head-to-head, bukan Elo
  absolut, dan `expert-upgrade` vs `extreme-upgrade` belum diukur langsung.
- **Hasil per acuan:** Mudah mencetak 1.0% melawan 1320 (0M/1R/47K), 4.2%
  melawan `w1` (0/4/44), dan 14.6% melawan `w2` (0/14/34), tanpa kemenangan.
  Sedang mencetak 87.5% melawan 1320 (59/8/5) dan 37.5% melawan 1600
  (18/18/36). Sulit mencetak 52.1% melawan 1900 (32/11/29) dan 39.6% melawan
  2200 (20/17/35). Ahli mencetak 59.7% melawan 2200 (32/22/18) dan 55.6%
  melawan 2400 (32/16/24). Extreme mencetak 77.1% melawan 2200 (48/15/9;
  estimasi 2411, IK 95% 2337–2507) dan 65.3% melawan 2400 (36/22/14; estimasi
  2510, IK 95% 2444–2584). Ini mendukung urutan nominal sekaligus menunjukkan
  bahwa selisih label 2200 ke 2400 kecil dalam praktik untuk dua tingkat teratas.
- **Mode kegagalan dan bentuk game:** Pemilihan langkah Mudah (kedalaman 1
  dengan blunder/acak terbatas) jarang bertahan dari taktik: 125 dari 144 game
  berakhir skakmat, dan seluruh 19 remisnya adalah adjudikasi 160 ply. Sedang
  (kedalaman 2) kuat melawan 1320 tetapi kalah 36 game dari 1600; dari 26
  remisnya, 18 adjudikasi, 7 remis normal, dan satu stalemate. Sulit (kedalaman
  4, batas 900 ms) dekat dengan 1900 tetapi kalah 35 game dari 2200; skornya
  50.0% sebagai Putih dan 41.7% sebagai Hitam, dengan 21 remis adjudikasi.
  Ahli (kedalaman 6, batas 1800 ms) di atas 50% melawan kedua acuan tetapi
  memiliki 26 remis adjudikasi dan 12 remis normal, sehingga mengubah
  keunggulan menjadi kemenangan masih menjadi celah utama. Extreme (kedalaman
  8, batas 2600 ms, check extension) lebih sering mengonversi: 107 skakmat dan
  hanya 6 remis normal, dengan 31 remis adjudikasi dan 23 kekalahan. Sebanyak
  3525 langkah melewati batas waktu lunak, menunjukkan batas sering terlampaui
  pada pencarian panjang.
- **Warna dan pembukaan:** Sedang (Putih 68.1%, Hitam 56.9%) dan Ahli (Putih
  64.6%, Hitam 50.7%) lebih kuat sebagai Putih; Mudah hampir seimbang (6.3%
  vs 6.9%) dan Sulit sedikit lebih baik sebagai Putih (50.0% vs 41.7%).
  Extreme mencetak 72.9% sebagai Putih dan 69.4% sebagai Hitam (72 game
  masing-masing). Skor pembukaan bervariasi dengan 12 game per pembukaan:
  Sedang Caro-Kann 79.2% vs London 45.8%; Sulit Italian 62.5% vs
  Slav/Caro-Kann 29.2%; Ahli Sicilian Najdorf 75.0% vs French 33.3%; Extreme
  French/Nimzo-Indian 83.3% vs King's Indian 41.7%. Mudah tidak menang di
  pembukaan mana pun (terbaik 12.5% lewat remis). Sampel pembukaan kecil, jadi
  ini deskriptif, bukan evaluasi pembukaan yang stabil.

## Rekomendasi

- **Pertahankan pemisahan tingkat saat ini:** Interval kepercayaan final
  terpisah pada skala nominal; hindari penyetelan ulang hanya berdasarkan
  sampel pembukaan yang kecil. Jalankan ulang turnamen final setelah perubahan
  engine atau build Stockfish.
- **Mudah:** Jika tingkat pemula yang lebih kuat diinginkan, perbaiki keamanan
  taktik dan raja sebelum mengurangi jendela blunder/acak (saat ini kedalaman
  1, blunderRate 0.25, windowCp 90, randomPool 4). Jika tetap dibuat sangat
  lemah, dokumentasikan sebagai ekstrapolasi di bawah acuan nominal 1320; ia
  tidak menang di game final mana pun.
- **Sedang:** Fokus pada celah melawan 1600 (skor 37.5%) dan konversi remis:
  18 dari 26 remisnya mencapai batas 160 ply. Perbaikan taktik/endgame
  kedalaman 2 atau pencarian lebih dalam secara selektif adalah target
  penyetelan pertama.
- **Sulit:** Sudah dekat dengan 1900 tetapi di bawah 2200; perbaiki konsistensi
  sebagai Hitam dan konversi (21 remis adjudikasi) sebelum menaikkan batas 900
  ms, yang jarang mengikat (4 langkah melewati batas).
- **Ahli:** Tingkat terkuat dari empat tingkat awal (2358, di atas 50% melawan
  2200 dan 2400). Prioritaskan konversi keunggulan (26 remis adjudikasi plus
  12 remis normal) dan permainan Hitam (50.7% vs 64.6% Putih). Tinjau manajemen
  waktu jika batas nominal 1800 ms harus ketat (489 langkah melewatinya dalam
  waktu dinding).
- **Extreme:** Tingkat terkuat yang diukur (2469, 77.1% melawan 2200 dan 65.3%
  melawan 2400) dan jelas di atas Ahli pada skala nominal, dengan remis lebih
  sedikit daripada Ahli. Pertahankan sebagai level MEeL tertinggi; jika batas
  lunak 2600 ms atau waktu langkah maksimum 7888 ms perlu diperketat, tambahkan
  pemeriksaan deadline yang lebih ketat di dalam pencarian (3525 langkah
  melewati batas lunak pada run ini). Sebanyak 31 remis adjudikasi tetap
  menjadi target konversi utama.
- **Ukuran sampel dan jadwal:** 144 game final per tingkat cukup untuk
  memisahkan tingkat berurutan pada run ini, tetapi sel per acuan/pembukaan
  tetap bising. Gunakan anggaran final penuh 576 game Easy–Expert ditambah run
  Extreme 144 game terpisah untuk rilis berikutnya, dan jangan membandingkan
  hasil lintas build Stockfish atau perangkat keras tanpa menjalankan ulang.

## Keterbatasan

- **Elo relatif saja:** estimasi relatif terhadap skala nominal `UCI_Elo`
  Stockfish 19 Lite yang berjalan single-thread; bukan rating kekuatan absolut
  dan tidak bisa dibandingkan langsung dengan Elo FIDE atau online.
- **Revisi sumber:** kedua run final memakai `engine.js` single-file sebelum
  modularisasi (SHA-256 `98d8...`). Facade modular saat ini beserta modul
  `engine/` mempertahankan API publik, pengaturan kesulitan, dan evaluasi yang
  dituju, tetapi perbaikan keandalan pencarian diterapkan setelah run ini;
  hasilnya belum dijalankan ulang terhadap sumber modular saat ini.
- **Dua run final:** tingkat Easy–Expert berasal dari run 576 game
  `full-20261222` dan Extreme dari run 144 game terpisah `extreme-20261222`.
  Keduanya memakai hash engine MEeL, build Stockfish Lite, dan set 12 pembukaan
  lama yang sama, tetapi Extreme tidak melalui penyaringan/kalibrasi sehingga
  perbandingan lintas run membawa ketidakpastian tambahan.
- **Benchmark upgrade beracuan hanya ringkasan:** run terpisah `extreme-upgrade`
  `merged` hanya melaporkan agregat (144 game, M/R/K, estimasi Elo, waktu, node,
  kedalaman). Game/log mentah, hash engine/commit, rincian pembukaan/warna, dan
  validasi replay tidak tersedia untuk run acuan itu, jadi buktinya lebih lemah
  daripada dataset 720 game Easy–Expert/Extreme di atas; `expert-upgrade` belum
  memiliki rating Stockfish beracuan. Run lebih baru `h2h-20261224-final` (96
  game) dan `h2h-20261225-extreme-vs-expert-upgrade` (48 game) menambahkan game
  head-to-head relatif yang tervalidasi penuh untuk kedua mode upgrade dan
  perbandingan lintas mode, tetapi tidak beracuan Stockfish dan tidak dapat
  menggantikan estimasi Elo absolut.
- **Label `UCI_Elo` nominal dan tidak linear:** kalibrasi self-play di atas
  menunjukkan bahwa jarak label yang sama bukan jarak Elo yang sama pada build
  ini. Skala utama memakai label nominal agar sebanding dengan lawan yang
  dikonfigurasi, bukan rating acuan hasil kalibrasi.
- **Ekstrapolasi acuan lemah:** acuan final Mudah semuanya bernominal `1320`
  (minimum `UCI_Elo` Stockfish) dan Mudah mencetak skor jauh di bawah 50%
  melawannya. Estimasinya diekstrapolasi di bawah klaster acuan dan memiliki
  ketidakpastian model tambahan; kalibrasi menilai `w1`/`w2` sedikit di bawah
  1320.
- **Lite bukan Stockfish penuh:** Stockfish 19 Lite adalah build tereduski;
  permainannya berbeda dari build Stockfish penuh, jadi hasilnya tidak bisa
  dipindahkan langsung. Bot dan mesin ulasan Stockfish penuh tersedia di UI
  dengan pemuatan cache-first otomatis (aset server lokal di-cache saat pertama
  dipakai; fallback CDN remote on-demand hanya bila lokal tidak ada), tetapi
  tidak dipakai sebagai lawan atau entri benchmark ini.
- **Batas waktu bergantung perangkat:** batas waktu per langkah bergantung
  pada CPU, runtime, dan beban; waktu berpikir dan hasil yang terpotong batas
  waktu berbeda antar perangkat. Kedua run memakai satu game pada satu waktu,
  tanpa GPU, dan governor `powersave` bawaan sistem.
- **Adjudikasi:** game dibatasi 160 ply dan dinilai remis saat mencapai batas
  (`max-plies`). Tidak ada jam catur atau kalah waktu; remis juga mengikuti
  aturan repetisi tiga kali, 50 langkah, dan materi tidak cukup.
- **Sampel pembukaan:** kedua run memakai set benchmark 12 pembukaan lama yang
  sama; set benchmark baru 24 garis dan buku pembukaan di aplikasi tidak
  dicampur ke hasil ini. Keragaman pembukaan terbatas.
- **Artefak di-gitignore:** harness, game mentah, log, dan hasil di bawah
  `benchmark/chess-elo/` adalah artefak lokal yang di-gitignore; tidak ada di
  repositori, CI, atau paket rilis. Hanya halaman ringkasan ini yang di-commit.

## Reproduksibilitas

### Perintah

Jalankan dari root repositori dengan Node.js (ES module):

```bash
# Kalibrasi: rantai acuan utama (pasangan default)
node benchmark/chess-elo/run.mjs --phase calibrate --run full-20261222 --games 24 --max-plies 160

# Kalibrasi: ujung atas dan acuan lemah
node benchmark/chess-elo/run.mjs --phase calibrate --run full-20261222 --games 24 --max-plies 160 --pairs "2200:2400,2400:max,1320:w1,w1:w2,w2:w3"

# Tulis ratings.json dan calibration.json
node benchmark/chess-elo/run.mjs --phase calibrate-summary --run full-20261222

# Penyaringan awal: 288 game
node benchmark/chess-elo/run.mjs --phase initial --run full-20261222 --games 24 --max-plies 160 --anchor-plan "easy=w1,w2,1320;medium=1320,1600,1900;hard=1320,1600,1900;expert=1600,1900,2200" --resume

# Turnamen final: Mudah (3 acuan x 48) lalu tingkat lain (2 acuan x 72)
node benchmark/chess-elo/run.mjs --phase final --run full-20261222 --games 48 --max-plies 160 --anchor-plan "easy=w1,w2,1320" --resume
node benchmark/chess-elo/run.mjs --phase final --run full-20261222 --games 72 --max-plies 160 --anchor-plan "medium=1320,1600;hard=1900,2200;expert=2200,2400" --resume

# Analisis dan laporan ringkas
node benchmark/chess-elo/analyze.mjs full-20261222
node benchmark/chess-elo/report.mjs full-20261222

# Run final Extreme/Berbahaya (144 game: 72 vs 2200, 72 vs 2400)
node benchmark/chess-elo/run.mjs --phase final --run extreme-20261222 --games 72 --max-plies 160 --anchor-plan "extreme=2200,2400" --resume
node benchmark/chess-elo/analyze.mjs extreme-20261222
node benchmark/chess-elo/report.mjs extreme-20261222
```

### Versi Engine

| Item | Nilai |
|---|---|
| Versi Arcade | 1.2.2 (`arcade/module.php`) |
| Sumber MEeL Engine (run benchmark) | `arcade/chess/assets/model-chess/meel-default/engine.js` single-file sebelum modularisasi — SHA-256 `98d8121104557f5399a5c48da982063a860c9894f2f8af93b5763077650fea0a` |
| Sumber MEeL Engine (saat ini) | Facade `arcade/chess/assets/model-chess/meel-default/engine.js` — SHA-256 `0d939e93010d9d7c133cae7ee3819dd8c3faae6c8becf43d2181c83ee9bce6ca` + `arcade/chess/assets/model-chess/meel-default/{constants,rules,state,evaluation,search,ai}.js`; modularisasi dan perbaikan keandalan pencarian masuk setelah run benchmark dan belum di-benchmark ulang |
| Lawan acuan | Stockfish 19 Lite WASM single-thread (`arcade/chess/assets/model-chess/stockfish/stockfish-19-lite-single.js` — SHA-256 `2ecba87750dc4dbd47085c1975610980f0cedba87ebab2e47a91f43ba5c3404c`; `.wasm` — SHA-256 `ee4f115bdb2d32cadf96cada104a05b5ec257d7ad6f57582190b49bc71f096de`) |
| Aset Stockfish penuh | `stockfish-19-single.js` — 28.260 byte, SHA-256 `e0e7d840d43fdd3070ff90390573dc75f89ff36798ac94b9daf1e5a83343fd08` (worker bawaan); `.wasm` — 99.169.054 byte, SHA-256 `991bede2f253ebb08ff01fcc48270f4b9c8e66b12d5bd5f8d6f52eb3e3b3a740` (diabaikan Git; otomatis di-cache dari aset server lokal saat pertama dipakai lalu dilayani cache-first dengan fallback server lokal, fallback CDN remote on-demand hanya bila lokal tidak ada); `.wasm.br` — 73.358.868 byte, SHA-256 `904246fbb589d8d1dca7e4ea67986caebee22085fac5ecfb802630b95ed5481d` (hanya lokal/opsional; diabaikan Git karena melebihi batas unggah proyek) |
| Pengaturan lawan | Threads 1, Hash 16 MB, Move Overhead 0, Ponder false, MultiPV 1; `UCI_LimitStrength true` dengan `UCI_Elo` 1320/1600/1900/2200/2400; `go movetime 100` (acuan lemah: `w1` 10 ms, `w2` 100 node, `w3` 1 node; `max` kekuatan penuh 100 ms); `ucinewgame` + `Clear Hash` per game |
| Tanggal / commit run | 2026-12-22; commit dasar `f1d458bbe883ed30b07b544a5ae4550361eb8a24` (working tree berisi perubahan docs/UI yang belum di-commit) |

### Konfigurasi Turnamen

| Pengaturan | Nilai |
|---|---|
| Tingkat kesulitan | Mudah, Sedang, Sulit, Ahli (run 576 game); Extreme/Berbahaya (run 144 game) |
| Game per pasangan | Final Easy–Expert: Mudah 48 per acuan × 3 acuan; Sedang/Sulit/Ahli 72 per acuan × 2 acuan — 144 game per tingkat, total 576. Penyaringan awal: 24 per acuan × 3 acuan per tingkat — total 288. Kalibrasi: 24 per pasangan × 8 pasangan — total 192. Final Extreme: 72 per acuan × 2 acuan — total 144. |
| Warna | Bergantian; setiap pembukaan dimainkan sekali dengan MEeL Putih dan sekali dengan MEeL Hitam per blok. |
| Batas waktu / kedalaman / node per langkah | MEeL: Mudah depth 1, blunderRate 0.25, windowCp 90, randomPool 4; Sedang depth 2; Sulit depth 4, batas waktu 900 ms; Ahli depth 6, batas waktu 1800 ms; Extreme depth 8, batas waktu 2600 ms, check extension maksimum 4 per jalur. Stockfish: `movetime 100` pada nominal `UCI_Elo` 1320/1600/1900/2200/2400 (ditambah varian lemah dan `max` untuk kalibrasi). |
| Set dan jumlah pembukaan | 12 pembukaan dari `benchmark/chess-elo/openings.json` (6–8 ply masing-masing), dipakai sama persis di kedua run; lihat [Daftar Pembukaan](#daftar-pembukaan). |
| Aturan adjudikasi dan remis | Aturan catur standar; checkmate/stalemate; remis repetisi tiga kali, 50 langkah, dan materi tidak cukup; batas 160 ply dinilai remis (`max-plies`); tanpa kalah waktu; validasi replay untuk setiap game. |
| Stockfish `UCI_Elo` / level lawan | Label nominal pada skala acuan; acuan final: Mudah `w1`/`w2`/`1320`, Sedang `1320`/`1600`, Sulit `1900`/`2200`, Ahli dan Extreme `2200`/`2400`. |

### Daftar Pembukaan

Daftar pembukaan adalah `benchmark/chess-elo/openings.json` (di-gitignore,
SHA-256 `39000c094679b5f16765e403e8521b46cd8d46a5f9b3e4f3694224fa79698e30`):

| Pembukaan | Langkah (UCI) |
|---|---|
| Italian | `e2e4 e7e5 g1f3 b8c6 f1c4 f8c5` |
| Ruy Lopez | `e2e4 e7e5 g1f3 b8c6 f1b5 a7a6` |
| Sicilian Najdorf | `e2e4 c7c5 g1f3 d7d6 d2d4 c5d4 f3d4 g8f6` |
| French | `e2e4 e7e6 d2d4 d7d5 b1c3 g8f6` |
| Caro-Kann | `e2e4 c7c6 d2d4 d7d5 b1c3 d5e4 c3e4 c8f5` |
| Queen's Gambit | `d2d4 d7d5 c2c4 e7e6 b1c3 g8f6` |
| Slav | `d2d4 d7d5 c2c4 c7c6 g1f3 g8f6` |
| King's Indian | `d2d4 g8f6 c2c4 g7g6 b1c3 f8g7 e2e4 d7d6` |
| Nimzo-Indian | `d2d4 g8f6 c2c4 e7e6 b1c3 f8b4` |
| English | `c2c4 e7e5 b1c3 g8f6 g1f3 b8c6` |
| Reti | `g1f3 d7d5 c2c4 e7e6` |
| London | `d2d4 d7d5 g1f3 g8f6 c1f4 c7c5` |

Setiap pembukaan final muncul empat kali per acuan untuk Mudah (dua blok) dan
enam kali per acuan untuk Sedang/Sulit/Ahli/Extreme (tiga blok), terbagi rata
menurut warna.

### Hasil Mentah dan Log

- Direktori run: `benchmark/chess-elo/results/full-20261222/` dan
  `benchmark/chess-elo/results/extreme-20261222/` (di-gitignore).
- Game mentah: `full-20261222/games.jsonl` (total 1056 record: 192 kalibrasi +
  288 awal + 576 final) dan `extreme-20261222/games.jsonl` (144 record final);
  setiap record berisi langkah, pembukaan, hasil, waktu per langkah, dan data
  sistem.
- Sampel monitor: `monitor.jsonl` di masing-masing direktori run.
- Log run: `run.log` di masing-masing direktori run.
- Rating dan kalibrasi: `ratings.json`, `calibration.json` (run full).
- Analisis dan laporan: `analysis.json`, `report.txt` di masing-masing direktori
  run.
- Simpan kedua direktori tersebut bersama-sama agar ringkasan bisa diaudit.

### Skrip

- Harness: `benchmark/chess-elo/run.mjs` (orkestrator, kalibrasi, fase,
  resume, batas termal).
- Analisis: `benchmark/chess-elo/analyze.mjs`,
  `benchmark/chess-elo/report.mjs`, `benchmark/chess-elo/compare-scales.mjs`,
  `benchmark/chess-elo/calib-scale.mjs`.
- Pustaka: `benchmark/chess-elo/lib/uci.mjs`,
  `benchmark/chess-elo/lib/engine.mjs`, `benchmark/chess-elo/lib/stats.mjs`,
  `benchmark/chess-elo/lib/sf-proxy.mjs`,
  `benchmark/chess-elo/lib/sf-worker.mjs`.
- Head-to-head: `benchmark/chess-elo/head-to-head.mjs` (pasangan `expert`,
  `extreme`, dan `extreme-vs-expert-upgrade`; 48 game per pasangan secara
  default; mendukung `--resume` dan `--pairs`).
- Data: `benchmark/chess-elo/openings.json` (set lama yang dipakai kedua run;
  SHA-256 `39000c094679b5f16765e403e8521b46cd8d46a5f9b3e4f3694224fa79698e30`),
  ditambah set terpisah `openings-v2.json` dan `openings-match.json`; catatan:
  `benchmark/chess-elo/README.md`.
- Runtime: Node.js v22.23.4, PHP 8.4.27, Linux 6.17, Intel i3-1220P, RAM 15
  GiB, tanpa GPU. Harness bersifat manual dan bukan bagian dari `node --test`
  maupun `composer test:all` (lihat [Testing](testing.md)).
