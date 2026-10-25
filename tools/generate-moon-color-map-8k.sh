#!/usr/bin/env bash
set -euo pipefail

if [ "$#" -ne 2 ]; then
    echo "Uso: $0 lroc_color_16bit_srgb_8k.tif lroc_color_8k.jpg" >&2
    exit 2
fi

source_map="$1"
target_map="$2"
expected_sha256="db7808e878b6a55eb409bb231eab8deb477f84b5c9d7396d76ff73e5d54992d9"
actual_sha256="$(sha256sum "$source_map" | cut -d ' ' -f 1)"

# Fuente: NASA SVS CGI Moon Kit, mapa LROC 2025 sRGB de 8192 x 4096.
# https://svs.gsfc.nasa.gov/vis/a000000/a004700/a004720/lroc_color_16bit_srgb_8k.tif
if [ "$actual_sha256" != "$expected_sha256" ]; then
    echo "La fuente LROC no coincide con el archivo NASA SVS esperado." >&2
    exit 1
fi

magick "$source_map" -depth 8 -sampling-factor 1x1 -quality 94 -strip "$target_map"
magick identify -format 'Albedo generado: %f · %wx%h · %b\n' "$target_map"
