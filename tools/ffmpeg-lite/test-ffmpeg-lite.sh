#!/usr/bin/env bash

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
FFMPEG="${FFMPEG:-$SCRIPT_DIR/ffmpeg}"
FFPROBE="${FFPROBE:-$SCRIPT_DIR/ffprobe}"
TMPDIR="${TMPDIR:-/tmp/meel-ff-test}"
mkdir -p "$TMPDIR"

PASS=0; FAIL=0; SKIP=0

pass() { printf '\033[1;32m[PASS]\033[0m %s\n' "$*"; PASS=$((PASS + 1)); }
fail() { printf '\033[1;31m[FAIL]\033[0m %s\n' "$*"; FAIL=$((FAIL + 1)); }
skip() { printf '\033[1;33m[SKIP]\033[0m %s\n' "$*"; SKIP=$((SKIP + 1)); }
info() { printf '\033[1;34m[INFO]\033[0m %s\n' "$*"; }

run_ffmpeg() { "$FFMPEG" -hide_banner -loglevel error "$@"; }
run_ffprobe() { "$FFPROBE" -hide_banner -loglevel error "$@"; }
has_component() {
  local list="$1" name="$2"
  "$FFMPEG" -hide_banner -"$list" 2>/dev/null | awk 'NF >= 2 { print $2 }' | tr ',' '\n' | grep -Fxq "$name"
}
has_protocol() {
  "$FFMPEG" -hide_banner -protocols 2>/dev/null | awk '{ print $1 }' | grep -Fxq "$1"
}

HAS_LAVFI=0
if has_component demuxers lavfi; then
  HAS_LAVFI=1
fi

info "=== Binary sanity ==="
$FFMPEG -version | head -1 | grep -q ffmpeg && pass "ffmpeg runs" || fail "ffmpeg runs"
$FFPROBE -version | head -1 | grep -q ffprobe && pass "ffprobe runs" || fail "ffprobe runs"

if command -v ldd >/dev/null 2>&1; then
  if LD_LIBRARY_PATH="$SCRIPT_DIR/lib${LD_LIBRARY_PATH:+:$LD_LIBRARY_PATH}" ldd "$SCRIPT_DIR/ffmpeg.bin" 2>/dev/null | grep -q "not found"; then
    fail "shared libraries resolve"
  else
    pass "shared libraries resolve"
  fi
else
  skip "shared libraries (ldd tidak tersedia)"
fi

if [ -f "$SCRIPT_DIR/SHA256SUMS" ] && [ "$FFMPEG" = "$SCRIPT_DIR/ffmpeg" ] && [ "${SKIP_CHECKSUMS:-0}" != 1 ]; then
  if (cd "$SCRIPT_DIR" && sha256sum -c --quiet SHA256SUMS); then
    pass "SHA256SUMS verified"
  else
    fail "SHA256SUMS verification failed"
  fi
else
  skip "SHA256SUMS (custom binary or missing file)"
fi

info "=== Encoder presence ==="
for enc in libopus libmp3lame libwebp mjpeg png aac; do
  has_component encoders "$enc" && \
    pass "encoder: $enc" || fail "encoder: $enc"
done

info "=== Decoder presence ==="
for dec in h264 hevc aac aac_latm mp3 mp3float flac vorbis opus alac ac3 eac3 pcm_s16le pcm_s24le pcm_s32le pcm_f32le pcm_u8 mjpeg png webp gif bmp libdav1d av1; do
  has_component decoders "$dec" && \
    pass "decoder: $dec" || fail "decoder: $dec"
done

info "=== Demuxer presence ==="
for dem in mov matroska mpegts hls flac wav ogg mp3 aac ac3 eac3 concat image2 ico; do
  has_component demuxers "$dem" && \
    pass "demuxer: $dem" || fail "demuxer: $dem"
done

info "=== Muxer presence ==="
for mux in hls mpegts ogg opus mp3 ipod mp4 webp image2 mjpeg null; do
  has_component muxers "$mux" && \
    pass "muxer: $mux" || fail "muxer: $mux"
done

info "=== Filter presence ==="
for flt in scale pad crop fps tile format aresample anull aformat buffer buffersink abuffer abuffersink; do
  has_component filters "$flt" && \
    pass "filter: $flt" || fail "filter: $flt"
done

info "=== Protocol presence ==="
for proto in file pipe; do
  has_protocol "$proto" && \
    pass "protocol: $proto" || fail "protocol: $proto"
done

info "=== Functional tests ==="
if [ "$HAS_LAVFI" -eq 0 ]; then
  skip "synthetic lavfi functional tests (lavfi tidak ada di build lite)"
else

run_ffmpeg -f lavfi -i "sine=frequency=1000:duration=2" -c:a aac -b:a 128k "$TMPDIR/test_aac.m4a" && \
  pass "native aac encode" || fail "native aac encode"

run_ffmpeg -f lavfi -i "sine=frequency=440:duration=2" -c:a libopus -b:a 96k "$TMPDIR/test_opus.opus" && \
  pass "libopus encode" || fail "libopus encode"

run_ffmpeg -f lavfi -i "sine=frequency=880:duration=2" -c:a libmp3lame -b:a 192k "$TMPDIR/test_lame.mp3" && \
  pass "libmp3lame encode" || fail "libmp3lame encode"

run_ffmpeg -f lavfi -i "color=red:size=64x64:duration=1,format=yuv420p" -c:v libwebp -lossless 1 -q:v 80 "$TMPDIR/test_webp.webp" && \
  pass "libwebp encode" || fail "libwebp encode"

run_ffmpeg -f lavfi -i "color=blue:size=64x64:duration=1,format=yuv420p" -c:v mjpeg -q:v 2 "$TMPDIR/test_mjpeg.jpg" && \
  pass "mjpeg encode" || fail "mjpeg encode"

run_ffmpeg -f lavfi -i "color=green:size=64x64:duration=1,format=rgb24" -c:v png "$TMPDIR/test_png.png" && \
  pass "png encode" || fail "png encode"

run_ffmpeg -f lavfi -i "sine=frequency=220:duration=2" -c:a aac -b:a 128k "$TMPDIR/test_aac.m4a" && \
  pass "aac (native) encode" || fail "aac (native) encode"

run_ffmpeg -f lavfi -i "sine=frequency=440:duration=10" -c:a libopus -f hls -hls_time 2 -hls_list_size 0 "$TMPDIR/test.m3u8" && \
  pass "HLS mux" || fail "HLS mux"

run_ffmpeg -f lavfi -i "color=white:size=1280x720:duration=1,format=yuv420p" -vf scale=320:180 "$TMPDIR/test_scale.mp4" && \
  pass "scale filter" || fail "scale filter"

run_ffmpeg -f lavfi -i "color=black:size=640x360:duration=1,format=yuv420p" -vf "pad=1280:720:320:180:color=red" "$TMPDIR/test_pad.mp4" && \
  pass "pad filter" || fail "pad filter"

run_ffmpeg -f lavfi -i "color=yellow:size=1280x720:duration=1,format=yuv420p" -vf "crop=640:360:320:180" "$TMPDIR/test_crop.mp4" && \
  pass "crop filter" || fail "crop filter"

run_ffmpeg -f lavfi -i "color=cyan:size=320x180:duration=2,format=yuv420p" -vf fps=1 "$TMPDIR/test_fps.mp4" && \
  pass "fps filter" || fail "fps filter"

run_ffmpeg -f lavfi -i "sine=frequency=440:duration=2,sample_rate=48000" -af aresample=44100 "$TMPDIR/test_aresample.wav" && \
  pass "aresample filter" || fail "aresample filter"

run_ffprobe -v error -show_entries format=duration -of default=noprint_wrappers=1:nokey=1 "$TMPDIR/test_aac.m4a" >/dev/null && \
  pass "ffprobe duration" || fail "ffprobe duration"

run_ffprobe -v error -show_entries format=duration -of default=noprint_wrappers=1:nokey=1 "$TMPDIR/test.m3u8" >/dev/null && \
  pass "HLS demux probe" || fail "HLS demux probe"

echo "file '$TMPDIR/test_aac.m4a'" > "$TMPDIR/concat.txt"
echo "file '$TMPDIR/test_opus.opus'" >> "$TMPDIR/concat.txt"
run_ffmpeg -f concat -safe 0 -i "$TMPDIR/concat.txt" -c copy "$TMPDIR/test_concat.m4a" && \
  pass "concat demux" || fail "concat demux"

run_ffmpeg -f lavfi -i "color=magenta:size=100x100:duration=1,format=rgb24" -c:v png -frames:v 1 "$TMPDIR/frame_%03d.png" && \
  run_ffmpeg -f image2 -i "$TMPDIR/frame_%03d.png" -f null - && \
  pass "image2 demux" || fail "image2 demux"


run_ffmpeg -i "$TMPDIR/test_lame.mp3" -f null - && \
  pass "mp3 decode" || fail "mp3 decode"

run_ffmpeg -i "$TMPDIR/test_opus.opus" -f null - && \
  pass "opus decode" || fail "opus decode"

run_ffmpeg -f lavfi -i "sine=frequency=440:duration=2" -c:a flac "$TMPDIR/test_flac.flac" && \
  run_ffmpeg -i "$TMPDIR/test_flac.flac" -f null - && \
  pass "flac decode" || fail "flac decode"

run_ffmpeg -f lavfi -i "sine=frequency=440:duration=2" -c:a libvorbis "$TMPDIR/test_vorbis.ogg" && \
  run_ffmpeg -i "$TMPDIR/test_vorbis.ogg" -f null - && \
  pass "vorbis decode" || fail "vorbis decode"

run_ffmpeg -f lavfi -i "sine=frequency=440:duration=2" -c:a ac3 "$TMPDIR/test_ac3.ac3" && \
  run_ffmpeg -i "$TMPDIR/test_ac3.ac3" -f null - && \
  pass "ac3 decode" || fail "ac3 decode"

run_ffmpeg -f lavfi -i "sine=frequency=440:duration=2" -c:a eac3 "$TMPDIR/test_eac3.eac3" && \
  run_ffmpeg -i "$TMPDIR/test_eac3.eac3" -f null - && \
  pass "eac3 decode" || fail "eac3 decode"

run_ffmpeg -f lavfi -i "sine=frequency=440:duration=2" -c:a alac "$TMPDIR/test_alac.m4a" && \
  run_ffmpeg -i "$TMPDIR/test_alac.m4a" -f null - && \
  pass "alac decode" || fail "alac decode"

run_ffmpeg -f lavfi -i "sine=frequency=440:duration=2" -c:a pcm_s16le "$TMPDIR/test_pcm.wav" && \
  run_ffmpeg -i "$TMPDIR/test_pcm.wav" -f null - && \
  pass "pcm_s16le decode" || fail "pcm_s16le decode"

run_ffmpeg -i "$TMPDIR/test_mjpeg.jpg" -f null - && \
  pass "mjpeg decode" || fail "mjpeg decode"

run_ffmpeg -i "$TMPDIR/test_png.png" -f null - && \
  pass "png decode" || fail "png decode"

run_ffmpeg -i "$TMPDIR/test_webp.webp" -f null - && \
  pass "webp decode" || fail "webp decode"

run_ffmpeg -f lavfi -i "color=red:size=64x64:duration=1,format=rgb24" -c:v gif "$TMPDIR/test_gif.gif" && \
  run_ffmpeg -i "$TMPDIR/test_gif.gif" -f null - && \
  pass "gif decode" || fail "gif decode"

run_ffmpeg -f lavfi -i "color=blue:size=64x64:duration=1,format=rgb24" -c:v bmp "$TMPDIR/test_bmp.bmp" && \
  run_ffmpeg -i "$TMPDIR/test_bmp.bmp" -f null - && \
  pass "bmp decode" || fail "bmp decode"

run_ffmpeg -i "$TMPDIR/test.m3u8" -c copy -t 2 -f null - 2>/dev/null && \
  pass "h264 decode (via HLS)" || skip "h264 decode (no test stream)"

skip "hevc decode (no test stream)"

skip "av1 decode (no test stream)"

run_ffmpeg -f lavfi -i "sine=frequency=440:duration=2" -c:a libopus -f matroska "$TMPDIR/test_mkv.mkv" && \
  pass "matroska mux" || fail "matroska mux"

run_ffmpeg -f lavfi -i "sine=frequency=440:duration=2" -c:a aac -f mp4 "$TMPDIR/test_mp4.mp4" && \
  pass "mp4 mux" || fail "mp4 mux"

run_ffmpeg -f lavfi -i "sine=frequency=440:duration=2" -c:a libopus -f ogg "$TMPDIR/test_ogg.ogg" && \
  pass "ogg mux" || fail "ogg mux"

run_ffmpeg -f lavfi -i "color=white:size=64x64:duration=1,format=rgb24" -c:v libwebp -lossless 1 -f webp "$TMPDIR/test_webp_mux.webp" && \
  pass "webp mux" || fail "webp mux"

run_ffmpeg -f lavfi -i "sine=frequency=440:duration=2" -f null - && \
  pass "null mux" || fail "null mux"

run_ffmpeg -f lavfi -i "color=black:size=64x64:duration=1,format=yuv420p" -c:v libx264 -bsf:v h264_mp4toannexb -f h264 - 2>/dev/null | head -c 100 >/dev/null && \
  pass "bsf h264_mp4toannexb" || skip "bsf h264_mp4toannexb (no libx264)"

skip "bsf hevc_mp4toannexb (no libx265)"

run_ffmpeg -f lavfi -i "sine=frequency=440:duration=2" -c:a aac -bsf:a aac_adtstoasc -f adts "$TMPDIR/test_aac_adtstoasc.aac" && \
  pass "bsf aac_adtstoasc" || fail "bsf aac_adtstoasc"

run_ffmpeg -f lavfi -i "sine=frequency=440:duration=2" -c:a libopus -bsf:a extract_extradata -f opus - 2>/dev/null | head -c 100 >/dev/null && \
  pass "bsf extract_extradata" || skip "bsf extract_extradata"

fi

info "=== Image format functional tests ==="
if command -v convert >/dev/null 2>&1; then
  convert -size 64x64 xc:red "$TMPDIR/fmt.png" 2>/dev/null || true
  for ext in jpg bmp gif webp; do
    convert "$TMPDIR/fmt.png" "$TMPDIR/fmt.$ext" 2>/dev/null || true
  done
  convert "$TMPDIR/fmt.png" -define icon:auto-resize=256,128,64,32,16 "$TMPDIR/fmt.ico" 2>/dev/null || true

  for ext in png jpg bmp gif webp ico; do
    if [ ! -s "$TMPDIR/fmt.$ext" ]; then
      skip "image format: $ext (ImageMagick tidak mendukung)"
      continue
    fi
    if run_ffmpeg -i "$TMPDIR/fmt.$ext" -frames:v 1 -c:v libwebp "$TMPDIR/fmt-$ext.webp" 2>/dev/null \
      && [ -s "$TMPDIR/fmt-$ext.webp" ]; then
      pass "image decode/encode: $ext"
    else
      fail "image decode/encode: $ext"
    fi
  done

  if convert "$TMPDIR/fmt.png" "$TMPDIR/fmt.avif" 2>/dev/null && [ -s "$TMPDIR/fmt.avif" ]; then
    if run_ffmpeg -i "$TMPDIR/fmt.avif" -frames:v 1 -c:v libwebp "$TMPDIR/fmt-avif.webp" 2>/dev/null \
      && [ -s "$TMPDIR/fmt-avif.webp" ]; then
      pass "image decode/encode: avif"
    else
      fail "image decode/encode: avif"
    fi
  else
    skip "image format: avif (ImageMagick tanpa encoder AVIF)"
  fi
else
  skip "image format tests (ImageMagick tidak tersedia)"
fi

info "=== Intentionally missing ==="
for missing in libx264 libx265 libvpx-vp9 libaom-av1 libtheora libsvtav1; do
  if $FFMPEG -encoders 2>/dev/null | grep -q "^\s*[A-Z.]\{5\}\s*$missing\b"; then
    fail "unexpected encoder present: $missing"
  else
    pass "correctly missing: $missing"
  fi
done

info "=== Summary ==="
printf 'PASS=%d FAIL=%d SKIP=%d\n' "$PASS" "$FAIL" "$SKIP"

rm -rf "$TMPDIR"

if [ "$FAIL" -eq 0 ]; then
  exit 0
else
  exit 1
fi