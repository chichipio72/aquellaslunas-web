#!/usr/bin/env bash
set -euo pipefail

if [ "$#" -ne 2 ]; then
    echo "Uso: $0 ldem_64_uint.tif lola_64ppd_physical_normal_8k.png" >&2
    exit 2
fi

source_map="$1"
target_map="$2"
expected_sha256="0f40bce8b42864deddb6943a38474879e691d5b20647aa5e54c2612b23106499"
actual_sha256="$(sha256sum "$source_map" | cut -d ' ' -f 1)"

# Fuente: NASA SVS CGI Moon Kit, LOLA 64 píxeles/grado, 23040 x 11520.
# Cada unidad unsigned equivale a 0,5 m con offset +20.000 m respecto de la
# esfera lunar de referencia de 1.737,4 km; el offset se cancela al derivar.
# https://svs.gsfc.nasa.gov/vis/a000000/a004700/a004720/ldem_64_uint.tif
if [ "$actual_sha256" != "$expected_sha256" ]; then
    echo "La fuente LOLA no coincide con el archivo NASA SVS esperado." >&2
    exit 1
fi

python3 "$(dirname "$0")/generate-moon-physical-normal-map.py" \
    "$source_map" "$target_map" --width 8192 --radius-m 1737400 --meters-per-unit 0.5
