#!/usr/bin/env bash
set -euo pipefail
# Build the MEeL-Chess WASM core. Requires Emscripten (em++) on PATH.
# Example: source /path/to/emsdk/emsdk_env.sh && ./build.sh
HERE="$(cd "$(dirname "$0")" && pwd)"
OUT="$HERE/../../meel"
mkdir -p "$OUT"
em++ -std=c++17 "$HERE/engine.cpp" -O3 -flto -fno-exceptions -fno-rtti -msimd128 \
  -s WASM=1 -s EXPORT_ES6=1 \
  -s EXPORTED_FUNCTIONS='["_meel_init","_meel_set_fen","_meel_search","_meel_last_depth","_meel_last_score","_meel_nodes","_meel_eval","_meel_free","_malloc","_free"]' \
  -s EXPORTED_RUNTIME_METHODS='["ccall","cwrap"]' \
  -s ALLOW_MEMORY_GROWTH=1 -s INITIAL_MEMORY=33554432 \
  -s MODULARIZE=1 -s EXPORT_NAME='createMeelEngine' --no-entry \
  -o "$OUT/engine.js"
python3 - "$OUT/engine.wasm" <<'PY'
import brotli, sys
from pathlib import Path
raw = Path(sys.argv[1]).read_bytes()
Path(sys.argv[1] + ".br").write_bytes(brotli.compress(raw, quality=11))
PY
