"""Offline widget crops from the supplied original screenshots; requires Pillow."""
from pathlib import Path
from PIL import Image, ImageDraw

ROOT = Path(__file__).resolve().parents[1] / 'assets/images/app-android'
# Original screenshot, output name, exact widget bounds, outer corner radius.
WIDGETS = [
    ('Widget real 4.jpeg', 'widget-real-astronomical-clock.webp', (31, 123, 690, 784), 60),
    ('Widget real 3.jpeg', 'widget-real-moon-phase.webp', (23, 99, 698, 806), 28),
    ('Widget real 1.jpeg', 'widget-real-monthly-phases.webp', (23, 99, 698, 990), 28),
    ('Widget real 2.jpeg', 'widget-real-sun-moon-calendar.webp', (23, 99, 698, 1355), 28),
]

for original, output, bounds, radius in WIDGETS:
    with Image.open(ROOT / original) as source:
        crop = source.crop(bounds).convert('RGBA')
    # Remove only the original wallpaper outside each widget's rounded boundary.
    scale = 4
    mask = Image.new('L', (crop.width * scale, crop.height * scale))
    ImageDraw.Draw(mask).rounded_rectangle((0, 0, mask.width - 1, mask.height - 1), radius=radius * scale, fill=255)
    crop.putalpha(mask.resize(crop.size, Image.Resampling.LANCZOS))
    crop.save(ROOT / output, 'WEBP', lossless=True, method=6)
    print(f'{output}: {crop.width} x {crop.height}')
