#!/usr/bin/env bash
set -euo pipefail

if [ "$#" -ne 2 ]; then
    echo "Uso: $0 lroc_color_16bit_srgb_4k.tif lroc_color_4k.jpg" >&2
    exit 2
fi

source_map="$1"
target_map="$2"
expected_sha256="9731fa8af425b6c2f88f277ecca82bf8c603f3743894f64ed7b25c5bfefa22ff"
actual_sha256="$(sha256sum "$source_map" | cut -d ' ' -f 1)"

# Fuente: NASA SVS CGI Moon Kit, mapa LROC 2025 sRGB de 4096 x 2048.
# https://svs.gsfc.nasa.gov/vis/a000000/a004700/a004720/lroc_color_16bit_srgb_4k.tif
if [ "$actual_sha256" != "$expected_sha256" ]; then
    echo "La fuente LROC no coincide con el archivo NASA SVS esperado." >&2
    exit 1
fi

magick "$source_map" -depth 8 -sampling-factor 2x2 -quality 92 -strip "$target_map"
magick identify -format 'Albedo generado: %f · %wx%h · %b\n' "$target_map"
