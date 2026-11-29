#!/usr/bin/env bash
# Regresi embedding: cek sintaks, paritas skema, lalu tes integrasi video & musik.
# Paritas sengaja dijalankan dari salinan sementara: skripnya menimpa
# auth/settings.php (lalu memulihkannya), jadi jangan dijalankan di repo kerja.
set -uo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
PHP=/usr/bin/php
PHPUNIT="$ROOT/vendor/bin/phpunit"
VIDEO_TEST=tests/integration/VideoEmbeddingsIntegrationTest.php
MUSIC_TEST=tests/integration/MusicEmbeddingsIntegrationTest.php
WATCH_TEST=tests/integration/WatchSearchSemanticIntegrationTest.php
UNIFIED_TEST=tests/integration/UnifiedSearchIntegrationTest.php
SEARCH_TEST=tests/integration/SearchPageIntegrationTest.php

failed=0
tmp=''

cleanup() {
  if [[ -n "$tmp" && -d "$tmp" && "$tmp" == /tmp/opencode/meel-embedding-regression.* ]]; then
    rm -rf -- "$tmp"
  fi
}
trap cleanup EXIT

printf '═══ 1/3 php -l berkas embedding ═══\n'
shopt -s nullglob
embedding_files=(
  "$ROOT/modules/media/EmbeddingGemmaClient.php"
  "$ROOT/modules/media/MusicSemanticSearch.php"
  "$ROOT/modules/media/VideoSemanticSearch.php"
  "$ROOT/scripts/index-media-embeddings.php"
  "$ROOT"/scripts/index-*-embeddings.php
)
shopt -u nullglob

seen=' '
for file in "${embedding_files[@]}"; do
  case "$seen" in
    *" $file "*) continue ;;
  esac
  seen+="$file "
  if [[ ! -f "$file" ]]; then
    printf '❌ Berkas embedding tidak ada: %s\n' "$file" >&2
    failed=1
    continue
  fi
  if ! output="$("$PHP" -l "$file" 2>&1)"; then
    printf '%s\n' "$output" >&2
    printf '❌ php -l gagal: %s\n' "$file" >&2
    failed=1
  else
    printf '  ✅ %s\n' "${file#"$ROOT"/}"
  fi
done

printf '\n═══ 2/3 Paritas skema dari salinan sementara ═══\n'
mkdir -p /tmp/opencode
if ! tmp="$(mktemp -d /tmp/opencode/meel-embedding-regression.XXXXXX)"; then
  printf '❌ Gagal membuat direktori sementara di /tmp/opencode\n' >&2
  exit 1
fi
if ! tar -C "$ROOT" \
  --exclude='./.git' --exclude='./vendor' --exclude='./node_modules' \
  --exclude='./assets/models' -cf - . | tar -C "$tmp" -xf -; then
  printf '❌ Gagal menyalin repo ke %s\n' "$tmp" >&2
  failed=1
else
  printf '  Salinan: %s\n' "$tmp"
  if (cd "$tmp" && "$PHP" scripts/ci/schema-parity-check.php); then
    printf '  ✅ Paritas skema OK (jalankan dari salinan, repo kerja tidak tersentuh)\n'
  else
    printf '❌ Paritas skema gagal\n' >&2
    failed=1
  fi
fi

printf '\n═══ 3/3 Tes integrasi embedding ═══\n'
if [[ ! -f "$PHPUNIT" ]]; then
  printf '❌ vendor/bin/phpunit tidak ditemukan\n' >&2
  failed=1
else
  if (cd "$ROOT" && "$PHP" "$PHPUNIT" --no-coverage "$VIDEO_TEST" "$MUSIC_TEST"); then
    printf '  ✅ phpunit OK\n'
  else
    printf '❌ phpunit gagal\n' >&2
    failed=1
  fi
  # PHPUnit 9.x hanya memakai argumen path pertama; jalankan test musik
  # terpisah supaya benar-benar ikut tergaransi.
  if [[ -f "$ROOT/$MUSIC_TEST" ]]; then
    if (cd "$ROOT" && "$PHP" "$PHPUNIT" --no-coverage "$MUSIC_TEST"); then
      printf '  ✅ phpunit (music, dijalankan terpisah) OK\n'
    else
      printf '❌ phpunit (music) gagal\n' >&2
      failed=1
    fi
  else
    printf '❌ File test tidak ditemukan: %s\n' "$MUSIC_TEST" >&2
    failed=1
  fi
  # PHPUnit 9.x hanya memakai argumen path pertama; jalankan test watch
  # terpisah supaya regresi pencarian semantik watch ikut tergaransi.
  if [[ -f "$ROOT/$WATCH_TEST" ]]; then
    if (cd "$ROOT" && "$PHP" "$PHPUNIT" --no-coverage "$WATCH_TEST"); then
      printf '  ✅ phpunit (watch search, dijalankan terpisah) OK\n'
    else
      printf '❌ phpunit (watch search) gagal\n' >&2
      failed=1
    fi
  else
    printf '❌ File test tidak ditemukan: %s\n' "$WATCH_TEST" >&2
    failed=1
  fi
  # PHPUnit 9.x hanya memakai argumen path pertama; jalankan test unified
  # search terpisah supaya regresi endpoint hub ikut tergaransi.
  if [[ -f "$ROOT/$UNIFIED_TEST" ]]; then
    if (cd "$ROOT" && "$PHP" "$PHPUNIT" --no-coverage "$UNIFIED_TEST"); then
      printf '  ✅ phpunit (unified search, dijalankan terpisah) OK\n'
    else
      printf '❌ phpunit (unified search) gagal\n' >&2
      failed=1
    fi
  else
    printf '❌ File test tidak ditemukan: %s\n' "$UNIFIED_TEST" >&2
    failed=1
  fi
  # PHPUnit 9.x hanya memakai argumen path pertama; jalankan test halaman
  # search terpisah supaya regresi paging/urutan hasil ikut tergaransi.
  if [[ -f "$ROOT/$SEARCH_TEST" ]]; then
    if (cd "$ROOT" && "$PHP" "$PHPUNIT" --no-coverage "$SEARCH_TEST"); then
      printf '  ✅ phpunit (search page, dijalankan terpisah) OK\n'
    else
      printf '❌ phpunit (search page) gagal\n' >&2
      failed=1
    fi
  else
    printf '❌ File test tidak ditemukan: %s\n' "$SEARCH_TEST" >&2
    failed=1
  fi
fi

if [[ "$failed" -ne 0 ]]; then
  printf '\n❌ Regresi embedding GAGAL.\n' >&2
  exit 1
fi
printf '\n✅ Regresi embedding lolos.\n'
exit 0
