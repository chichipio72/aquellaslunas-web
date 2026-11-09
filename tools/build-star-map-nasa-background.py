#!/usr/bin/env python3
"""Offline only: pip install OpenEXR numpy Pillow. No spatial filtering at 4K."""
import argparse, hashlib, json
from pathlib import Path
import OpenEXR
import numpy as np
from PIL import Image, __version__ as pillow_version
p = argparse.ArgumentParser()
p.add_argument('exr', type=Path)
p.add_argument('--output', type=Path, default=Path('assets/data/star-map'))
a = p.parse_args()
rgb = OpenEXR.File(str(a.exr)).channels()['RGB'].pixels.astype(np.float32)
assert rgb.shape == (2048, 4096, 3)
# The source is linear RGB in [0,1]. Apply the standard sRGB transfer only:
# no blur, denoising, star removal, sharpening, exposure or geometric resampling.
rgb = np.clip(rgb, 0, 1)
srgb = np.where(rgb <= .0031308, 12.92 * rgb, 1.055 * rgb ** (1 / 2.4) - .055)
im = Image.fromarray(np.rint(srgb * 255).astype('uint8'))
a.output.mkdir(parents=True, exist_ok=True)
manifest = {'tools': {'OpenEXR': OpenEXR.__version__, 'numpy': np.__version__, 'Pillow': pillow_version}, 'source': 'https://svs.gsfc.nasa.gov/vis/a000000/a004800/a004851/milkyway_2020_4k.exr',
 'sourceSha256': hashlib.sha256(a.exr.read_bytes()).hexdigest(),
 'credit': 'NASA/Goddard Space Flight Center Scientific Visualization Studio; Gaia DR2 ESA/Gaia/DPAC',
 'projection': 'ICRF/J2000 plate carree, RA 0 at center; RA increases left; north at top',
 'conversion': 'linear RGB to IEC sRGB, clamp [0,1], round 8 bits, WebP quality 94 method 6; no spatial filter at 4K', 'assets': {}}
for width in (4096, 2048):
 out = a.output / f'milky-way-nasa-{width}.webp'
 image = im if width == 4096 else im.resize((2048,1024), Image.Resampling.LANCZOS)
 image.save(out, 'WEBP', quality=94, method=6)
 manifest['assets'][str(width)] = {'file':out.name, 'bytes':out.stat().st_size, 'sha256':hashlib.sha256(out.read_bytes()).hexdigest()}
(a.output / 'milky-way-nasa.json').write_text(json.dumps(manifest, indent=2)+'\n')
print(json.dumps(manifest, indent=2))
