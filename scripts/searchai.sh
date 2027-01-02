#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
MODEL="assets/models/search/embeddinggemma-2-Q8_0.gguf"
MMPROJ="assets/models/search/mmproj-embeddinggemma-2-Q8_0.gguf"
HOST="127.0.0.1"
PORT="8081"
ALIAS="embeddinggemma-2"
PID_FILE="temp/searchai.pid"

setting_get() {
  local key="$1" file="$ROOT/auth/settings.php" php="${PHP_BIN:-php}"
  [ -f "$file" ] || return 0
  command -v "$php" >/dev/null 2>&1 || return 0
  "$php" -r '
    require $argv[1];
    if (defined($argv[2])) { echo constant($argv[2]); }
  ' "$file" "$key" 2>/dev/null || true
}

saved_mode="$(setting_get MEEL_AI_MODE)"
saved_device="$(setting_get MEEL_AI_DEVICE)"

usage() {
  cat <<'EOF'
Gunakan --cpu atau --gpu untuk menjalankannya.

  ./scripts/searchai.sh              Mode tersimpan (profil hasil installer)
  ./scripts/searchai.sh --gpu         Vulkan / GPU (foreground, output di terminal)
  ./scripts/searchai.sh --cpu         CPU fallback (foreground)
  ./scripts/searchai.sh --gpu --log   Background + log ke logs/<waktu>-searchai.log
  ./scripts/searchai.sh --stop        Matikan server yang sedang berjalan

Opsi lain:
  -h, --help                          Tampilkan bantuan ini

Tanpa --cpu/--gpu, mode diambil dari env AI_MODE atau MEEL_AI_MODE,
lalu dari MEEL_AI_MODE di auth/settings.php (cpu|vulkan). Override path
binary: MEEL_LLAMA_BIN=/path/ke/llama-server.
Override device Vulkan: MEEL_AI_DEVICE=Vulkan1 ./scripts/searchai.sh --gpu
EOF
}

mode=""
do_log=0
do_stop=0
for arg in "$@"; do
  case "$arg" in
    --gpu|--cpu)
      if [ -n "$mode" ]; then
        echo "Pilih hanya satu mode: --cpu atau --gpu." >&2
        exit 1
      fi
      mode="$arg"
      ;;
    --log)
      do_log=1
      ;;
    --stop)
      do_stop=1
      ;;
    -h|--help)
      usage
      exit 0
      ;;
    *)
      echo "Argumen tidak dikenal: $arg" >&2
      usage >&2
      exit 1
      ;;
  esac
done

listener_pids() {
  ss -ltnp 2>/dev/null \
    | grep -E ":${PORT}[[:space:]]" \
    | grep -o 'pid=[0-9]\+' \
    | cut -d= -f2 \
    | sort -u || true
}

pid_mode() {
  local cmdline
  cmdline="$(tr '\0' ' ' < "/proc/$1/cmdline" 2>/dev/null || true)"
  if [ -n "${MEEL_LLAMA_BIN:-}" ] && [ "$cmdline" != "${cmdline#*"$MEEL_LLAMA_BIN"}" ]; then
    case "${MEEL_AI_MODE:-${AI_MODE:-${saved_mode:-}}}" in
      gpu|vulkan) echo gpu ;;
      cpu) echo cpu ;;
      *) echo unknown ;;
    esac
    return
  fi
  case "$cmdline" in
    *tools/llama-vulkan/llama-b12774/llama-server*) echo gpu ;;
    *tools/llama/llama-b12774/llama-server*) echo cpu ;;
    *) echo unknown ;;
  esac
}

label() {
  if [ "$1" = "--gpu" ]; then echo "GPU"; else echo "CPU"; fi
}

wait_port_free() {
  for _ in $(seq 1 50); do
    [ -z "$(listener_pids)" ] && return 0
    sleep 0.1
  done
  for pid in $(listener_pids); do
    kill -KILL "$pid" 2>/dev/null || true
  done
  sleep 0.5
  [ -z "$(listener_pids)" ]
}

stop_server() {
  local pids running_mode unknown_pid pid current
  pids="$(listener_pids)"
  if [ -z "$pids" ]; then
    echo "Tidak ada server embedding yang berjalan di port $PORT."
    rm -f "$PID_FILE"
    return 0
  fi

  running_mode=""
  unknown_pid=""
  for pid in $pids; do
    current="$(pid_mode "$pid")"
    case "$current" in
      gpu|cpu)
        if [ -n "$running_mode" ] && [ "$running_mode" != "$current" ]; then
          echo "Port $PORT dipakai lebih dari satu mode embedding. Hentikan manual." >&2
          return 1
        fi
        running_mode="$current"
        ;;
      *)
        unknown_pid="$pid"
        ;;
    esac
  done

  if [ -n "$unknown_pid" ] || [ -z "$running_mode" ]; then
    echo "Port $PORT dipakai proses lain (pid ${unknown_pid:-tidak dikenal}). Hentikan manual." >&2
    return 1
  fi

  for pid in $pids; do
    kill -TERM "$pid" 2>/dev/null || true
  done
  if ! wait_port_free; then
    echo "Gagal mematikan instance lama di port $PORT." >&2
    return 1
  fi
  rm -f "$PID_FILE"
  echo "Server $(label "--$running_mode") dimatikan."
}

cd "$ROOT"

if [ "$do_stop" -eq 1 ]; then
  if [ -n "$mode" ] || [ "$do_log" -eq 1 ]; then
    echo "--stop tidak bisa digabung dengan --cpu/--gpu/--log." >&2
    exit 1
  fi
  stop_server
  exit $?
fi

if [ -z "$mode" ]; then
  case "${MEEL_AI_MODE:-${AI_MODE:-${saved_mode:-}}}" in
    gpu|vulkan) mode="--gpu" ;;
    cpu) mode="--cpu" ;;
  esac
fi

if [ -z "$mode" ]; then
  echo "Gunakan --cpu atau --gpu untuk menjalankannya." >&2
  exit 1
fi

for file in "$MODEL" "$MMPROJ"; do
  if [ ! -f "$file" ]; then
    echo "Berkas tidak ditemukan: $ROOT/$file" >&2
    exit 1
  fi
done

if command -v ss >/dev/null 2>&1; then
  running_pids="$(listener_pids)"
  if [ -n "$running_pids" ]; then
    running_mode=""
    unknown_pid=""
    for pid in $running_pids; do
      current="$(pid_mode "$pid")"
      case "$current" in
        gpu|cpu)
          if [ -n "$running_mode" ] && [ "$running_mode" != "$current" ]; then
            echo "Port $PORT dipakai lebih dari satu mode embedding. Hentikan manual." >&2
            exit 1
          fi
          running_mode="$current"
          ;;
        *)
          unknown_pid="$pid"
          ;;
      esac
    done

    if [ -n "$unknown_pid" ] || [ -z "$running_mode" ]; then
      echo "Port $PORT dipakai proses lain (pid ${unknown_pid:-tidak dikenal}). Hentikan manual." >&2
      exit 1
    fi

    if [ "$running_mode" = "${mode#--}" ]; then
      echo "Mode $(label "$mode") sudah berjalan di port $PORT. Gunakan --stop untuk mematikan."
      exit 0
    fi

    if [ ! -t 0 ]; then
      echo "$(label "--$running_mode") sudah berjalan. Matikan dulu atau jalankan skrip dari terminal interaktif untuk beralih ke $(label "$mode")." >&2
      exit 1
    fi

    printf '%s sudah berjalan, ingin matikan dan beralih ke %s? [y/N] ' \
      "$(label "--$running_mode")" "$(label "$mode")"
    read -r answer
    case "$answer" in
      y|Y|ya|YA|yes|YES)
        for pid in $running_pids; do
          kill -TERM "$pid" 2>/dev/null || true
        done
        if ! wait_port_free; then
          echo "Gagal mematikan instance lama di port $PORT." >&2
          exit 1
        fi
        rm -f "$PID_FILE"
        echo "Beralih ke mode $(label "$mode")."
        ;;
      *)
        echo "Dibatalkan."
        exit 0
        ;;
    esac
  fi
fi

if [ "$mode" = "--gpu" ]; then
  BIN="tools/llama-vulkan/llama-b12774/llama-server"
else
  BIN="tools/llama/llama-b12774/llama-server"
fi

if [ -n "${MEEL_LLAMA_BIN:-}" ]; then
  if [ ! -x "$MEEL_LLAMA_BIN" ]; then
    echo "MEEL_LLAMA_BIN tidak bisa dieksekusi: $MEEL_LLAMA_BIN" >&2
    exit 1
  fi
  BIN="$MEEL_LLAMA_BIN"
fi

if [ ! -x "$BIN" ]; then
  echo "Binary tidak ditemukan: $ROOT/$BIN" >&2
  echo "Pasang AI add-on dengan ./install.sh --with-ai=auto atau set MEEL_LLAMA_BIN." >&2
  exit 1
fi

EXTRA_ARGS=()
if [ "$mode" = "--gpu" ]; then
  devices="$("$BIN" --list-devices 2>/dev/null || true)"
  if ! printf '%s\n' "$devices" | grep -qE '^[[:space:]]*Vulkan[0-9]+:'; then
    echo "GPU Vulkan tidak terdeteksi oleh llama-server." >&2
    echo "Pasang driver Vulkan atau gunakan --cpu sebagai fallback." >&2
    exit 1
  fi
  device="${MEEL_AI_DEVICE:-$saved_device}"
  if [ -n "$device" ]; then
    if ! printf '%s\n' "$devices" | grep -qE "^[[:space:]]*${device}:"; then
      echo "Perangkat Vulkan tersimpan tidak tersedia: $device" >&2
      echo "Jalankan ulang installer untuk memilih perangkat atau gunakan --cpu." >&2
      exit 1
    fi
  fi
  EXTRA_ARGS=(-ngl 99 --mmproj-offload)
  [ -n "$device" ] && EXTRA_ARGS+=(--device "$device")
fi

mkdir -p temp logs

CMD_ARGS=(
  -m "$MODEL"
  --mmproj "$MMPROJ"
  --embeddings --pooling mean
  --host "$HOST" --port "$PORT" --alias "$ALIAS" --parallel 1
  --ctx-size 4096 --batch-size 4096 --ubatch-size 4096
  "${EXTRA_ARGS[@]}"
)

if [ "$do_log" -eq 0 ]; then
  echo "Menjalankan llama-server mode ${mode#--} di $HOST:$PORT (foreground)." >&2
  echo "Output tampil di terminal. Tekan Ctrl+C atau gunakan --stop untuk menghentikan." >&2
  echo "$$" > "$PID_FILE"
  exec "$BIN" "${CMD_ARGS[@]}"
fi

LOG_FILE="logs/$(date +%Y%m%d_%H%M%S)-searchai.log"
echo "Menjalankan llama-server mode ${mode#--} di $HOST:$PORT (background)..." >&2
nohup "$BIN" "${CMD_ARGS[@]}" > "$LOG_FILE" 2>&1 < /dev/null &
PID=$!
echo "$PID" > "$PID_FILE"

ready=0
for _ in $(seq 1 200); do
  code="$(curl -s -o /dev/null -w '%{http_code}' -m 1 "http://$HOST:$PORT/v1/models" 2>/dev/null || true)"
  if [ "$code" = "200" ]; then
    ready=1
    break
  fi
  if ! kill -0 "$PID" 2>/dev/null; then
    break
  fi
  sleep 0.1
done

if [ "$ready" -eq 0 ]; then
  echo "Server gagal start. Periksa log: $ROOT/$LOG_FILE" >&2
  tail -n 10 "$LOG_FILE" >&2 || true
  rm -f "$PID_FILE"
  exit 1
fi

echo "Server mode $(label "$mode") berjalan (PID $PID)."
echo "Log: $ROOT/$LOG_FILE"
