#!/usr/bin/env bash
set -euo pipefail

if [ "$#" -ne 2 ]; then
    echo "Uso: $0 ldem_16_uint.tif height-map-4k.png" >&2
    exit 2
fi

source_map="$1"
target_map="$2"

# Fuente: NASA SVS CGI Moon Kit, LOLA ldem_16_uint.tif (5760 x 2880).
# https://svs.gsfc.nasa.gov/vis/a000000/a004700/a004720/ldem_16_uint.tif
# SHA-256 de la fuente usada: 45a2b32d56e81ed30db07fead8abc842b249b6511219d9ca2c53f81bc2dc5d62
# Cada unidad entera equivale a 0,5 m y se suma al datum radial de
# 1.727.400 m. No se normalizan los niveles porque el shader reconstruye
# esa escala física al desplazar una esfera de radio medio 1.737.400 m.
magick "$source_map" -filter Lanczos -resize '4096x2048!' \
    -colorspace Gray -depth 16 -define png:color-type=0 \
    -define png:compression-level=9 +profile '*' "$target_map"

magick identify -format 'Height map generado: %f · %wx%h · %z bits · %b\n' "$target_map"
