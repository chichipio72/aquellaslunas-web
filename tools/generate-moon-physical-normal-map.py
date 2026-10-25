#!/usr/bin/env python3
"""Generate a tangent-space lunar normal map from a metric LOLA height map.

The inputs used by Aquellas Lunas are the NASA SVS ``ldem_16_uint.tif`` and
``ldem_64_uint.tif`` rasters, converted without level normalization: one integer
unit is 0.5 m and the offset datum cancels when neighbouring samples are
differentiated. Unlike the older Sobel asset, this tool divides both derivatives
by their real surface distance on a sphere, including the longitude convergence
with latitude.

ImageMagick performs only the image decoding/encoding.  The slope calculation
uses the Python standard library so the result is reproducible without Pillow,
NumPy or a runtime web dependency.
"""

from __future__ import annotations

import argparse
import array
import math
import subprocess
import sys
import tempfile
from pathlib import Path


def image_size(source: Path) -> tuple[int, int]:
    result = subprocess.run(
        ["magick", "identify", "-format", "%w %h", str(source)],
        check=True,
        capture_output=True,
        text=True,
    )
    width, height = (int(value) for value in result.stdout.split())
    if width < 2 or height < 2:
        raise ValueError("El height map debe tener al menos 2 x 2 píxeles.")
    return width, height


def generate(
    source: Path,
    target: Path,
    radius_m: float,
    meters_per_unit: float,
    output_width: int | None,
) -> None:
    source_width, source_height = image_size(source)
    width = output_width or source_width
    height = round(source_height * width / source_width)
    with tempfile.TemporaryDirectory(prefix="moon-physical-normal-") as directory:
        raw_height = Path(directory) / "height.gray"
        raw_normal = Path(directory) / "normal.ppm"
        decode_command = ["magick", str(source)]
        if output_width is not None:
            decode_command.extend(["-filter", "Lanczos", "-resize", f"{width}x{height}!"])
        decode_command.extend([
            "-colorspace", "Gray", "-depth", "16", "-endian", "MSB", f"gray:{raw_height}",
        ])
        subprocess.run(decode_command, check=True)

        samples = array.array("H")
        with raw_height.open("rb") as stream:
            samples.fromfile(stream, width * height)
        if sys.byteorder == "little":
            samples.byteswap()
        if len(samples) != width * height:
            raise ValueError("El raster decodificado no tiene las dimensiones esperadas.")

        longitude_step = 2.0 * math.pi / width
        latitude_step = math.pi / height
        height_scale = meters_per_unit

        with raw_normal.open("wb") as stream:
            stream.write(f"P6\n{width} {height}\n255\n".encode("ascii"))
            for y in range(height):
                previous_y = max(0, y - 1)
                next_y = min(height - 1, y + 1)
                vertical_span = next_y - previous_y
                north_distance = radius_m * latitude_step * vertical_span
                latitude_cosine = math.sin(math.pi * (y + 0.5) / height)
                east_distance = 2.0 * radius_m * longitude_step * max(latitude_cosine, 1e-9)
                row = bytearray(width * 3)
                row_offset = y * width
                previous_offset = previous_y * width
                next_offset = next_y * width

                for x in range(width):
                    left = samples[row_offset + ((x - 1) % width)]
                    right = samples[row_offset + ((x + 1) % width)]
                    above = samples[previous_offset + x]
                    below = samples[next_offset + x]

                    east_slope = (right - left) * height_scale / east_distance
                    image_y_slope = (below - above) * height_scale / north_distance
                    normal_x = -east_slope
                    normal_y = image_y_slope
                    inverse_length = 1.0 / math.sqrt(normal_x * normal_x + normal_y * normal_y + 1.0)
                    index = x * 3
                    row[index] = round((normal_x * inverse_length * 0.5 + 0.5) * 255.0)
                    row[index + 1] = round((normal_y * inverse_length * 0.5 + 0.5) * 255.0)
                    row[index + 2] = round((inverse_length * 0.5 + 0.5) * 255.0)
                stream.write(row)

        target.parent.mkdir(parents=True, exist_ok=True)
        subprocess.run([
            "magick", str(raw_normal), "-depth", "8", "-define", "png:color-type=2",
            "-define", "png:compression-level=9", str(target),
        ], check=True)


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("source", type=Path, help="Height map LOLA uint16 sin normalizar")
    parser.add_argument("target", type=Path, help="Normal map PNG de salida")
    parser.add_argument("--radius-m", type=float, default=1_737_400.0)
    parser.add_argument("--meters-per-unit", type=float, default=0.5)
    parser.add_argument("--width", type=int, default=None, help="Ancho opcional de salida; conserva la relación de aspecto")
    args = parser.parse_args()
    if args.radius_m <= 0 or args.meters_per_unit <= 0:
        parser.error("La escala física debe ser positiva.")
    if args.width is not None and args.width < 2:
        parser.error("El ancho debe ser al menos 2.")
    generate(args.source, args.target, args.radius_m, args.meters_per_unit, args.width)


if __name__ == "__main__":
    main()
