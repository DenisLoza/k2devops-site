#!/usr/bin/env python3
"""orb-postprocess.py — подготовка сгенерированной сферы для сайта.

Что делает:
  1. кадрирует почти квадрат, центрируя объект;
  2. накладывает радиальную виньетку — звёзды/пол по краям уходят в чёрный;
  3. приводит фон к цвету сайта (#0B0C0E), чтобы картинка «растворялась» на странице;
  4. уменьшает до нужного размера и сохраняет PNG + WebP.

Запуск:  <venv>/bin/python tools/orb-postprocess.py in.png out.png [размер]
"""
import sys
from pathlib import Path

import numpy as np
from PIL import Image, ImageDraw, ImageFilter

BG = (0x0B, 0x0C, 0x0E)          # фон сайта
FEATHER = 0.22                    # мягкость края маски


def fit(src: Path, dst: Path, size: int = 1024, pad: float = 0.06) -> None:
    """Автокадрирование: обрезать по контенту, вписать в квадрат с полями, фон — чёрный."""
    im = Image.open(src).convert('RGB')
    g = np.asarray(im).max(axis=2)
    mask = g > 14                      # всё, что не «чистый» чёрный
    ys, xs = np.where(mask)
    if len(xs) == 0:
        raise SystemExit(f'не нашёл объект в {src}')
    x0, x1, y0, y1 = xs.min(), xs.max(), ys.min(), ys.max()
    w, h = x1 - x0, y1 - y0
    side = int(max(w, h) * (1 + 2 * pad))
    cx, cy = (x0 + x1) / 2, (y0 + y1) / 2
    box = (int(cx - side / 2), int(cy - side / 2), int(cx + side / 2), int(cy + side / 2))
    canvas = Image.new('RGB', (side, side), (0, 0, 0))
    canvas.paste(im.crop(box), (max(0, -box[0]), max(0, -box[1])))
    canvas = canvas.resize((size, size), Image.LANCZOS)
    canvas.save(dst)
    canvas.save(dst.with_suffix('.webp'), quality=88, method=6)
    print(f"fit: {dst.name} ← {src.name} ({w}×{h} → {size}×{size})")


def process(src: Path, dst: Path, size: int = 1200,
            cx: float = 0.50, cy: float = 0.505, r: float = 0.325) -> None:
    im = Image.open(src).convert('RGB')

    # 1) квадрат по короткой стороне
    w, h = im.size
    side = min(w, h)
    left = (w - side) // 2
    top = int((h - side) * 0.42)   # чуть выше центра: сфера сидит в нижней половине
    im = im.crop((left, top, left + side, top + side)).resize((size, size), Image.LANCZOS)

    # 2) круг по контуру сферы: всё, что вне — фон сайта (пол, звёзды, рамка кадра)
    mask = Image.new('L', (size, size), 0)
    d = ImageDraw.Draw(mask)
    # плавное затухание: внутри 88 % радиуса — непрозрачно, к 108 % уходит в ноль
    px = np.arange(size)
    gx, gy = np.meshgrid(px, px)
    dist = np.sqrt((gx - cx * size) ** 2 + (gy - cy * size) ** 2) / (r * size)
    alpha = np.clip((1.08 - dist) / 0.20, 0, 1)
    alpha = alpha ** 1.4
    mask = Image.fromarray((alpha * 255).astype(np.uint8))

    canvas = Image.new('RGB', (size, size), BG)
    canvas.paste(im, (0, 0), mask)

    canvas.save(dst)
    canvas.save(dst.with_suffix('.webp'), quality=88, method=6)
    print(f"сохранено: {dst} и {dst.with_suffix('.webp')}, {size}×{size}")


if __name__ == '__main__':
    if len(sys.argv) < 3:
        raise SystemExit('использование: orb-postprocess.py in.png out.png [размер]')
    size = int(sys.argv[3]) if len(sys.argv) > 3 else 1200
    cx = float(sys.argv[4]) if len(sys.argv) > 4 else 0.50
    cy = float(sys.argv[5]) if len(sys.argv) > 5 else 0.505
    rr = float(sys.argv[6]) if len(sys.argv) > 6 else 0.325
    process(Path(sys.argv[1]), Path(sys.argv[2]), size, cx, cy, rr)
