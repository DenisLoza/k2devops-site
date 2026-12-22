#!/usr/bin/env python3
"""render-orb.py — растровый рендер ORB-1 (сфера + кольцо) без GPU и внешних сервисов.

Зачем: картинки на сайте должны быть растровыми. Blender/ComfyUI здесь нет,
поэтому сцена считается вручную: сфера, лента кольца, пол, три источника света,
одно отражение, ACES-тонмаппинг, затем панель со знаком дорисовывается PIL.

Запуск:  <venv>/bin/python tools/render-orb.py [размер] [знак]
Пример:  python tools/render-orb.py 700 ?
Выход:   site/brand/orb/render/orby-<знак>.png (1400×1400)
"""
import sys
from pathlib import Path

import numpy as np
from PIL import Image, ImageDraw, ImageFont, ImageFilter

SIZE = int(sys.argv[1]) if len(sys.argv) > 1 else 640
GLYPH = sys.argv[2] if len(sys.argv) > 2 else '?'
SS = 2

ROOT = Path(__file__).resolve().parent.parent
OUT_DIR = ROOT / 'site' / 'brand' / 'orb' / 'render'
OUT_DIR.mkdir(parents=True, exist_ok=True)

GLYPH_FILES = {'?': 'orby-question', '✓': 'orby-success', '!': 'orby-error', '◎': 'orby-control'}
GLYPH_COLORS = {'?': (255, 210, 94), '✓': (143, 211, 176), '!': (224, 133, 128), '◎': (232, 199, 102)}

# ─────────────────────────── камера и сцена ─────────────────────────────────
CAM = np.array([0.0, 0.80, 6.9])
TARGET = np.array([0.0, -0.02, 0.0])
FOV = np.deg2rad(25.0)

SPH_C = np.array([0.0, 0.0, 0.0])
SPH_R = 1.12

RING_IN, RING_OUT = 1.30, 1.44        # тонкая лента
RING_RC = (RING_IN + RING_OUT) * 0.5
RING_TILT = np.deg2rad(-14.0)
RING_YAW = np.deg2rad(6.0)
RING_N = np.array([
    np.sin(RING_YAW) * np.cos(RING_TILT),
    np.sin(RING_TILT),
    np.cos(RING_YAW) * np.cos(RING_TILT),
])
RING_N /= np.linalg.norm(RING_N)

FLOOR_Y = -1.62

LIGHTS = [
    (np.array([-3.4, 4.2, 3.6]), np.array([1.00, 0.97, 0.92]), 2.6),
    (np.array([3.8, 1.4, 2.6]),  np.array([0.50, 0.68, 1.00]), 0.9),
    (np.array([1.2, 2.6, -4.2]), np.array([1.00, 0.84, 0.58]), 1.5),
]

SPH_ALB = np.array([0.085, 0.095, 0.11])
RING_ALB = np.array([0.82, 0.60, 0.16])
FLOOR_ALB = np.array([0.035, 0.038, 0.045])
EXPOSURE = 1.0


def normalize(v):
    n = np.linalg.norm(v, axis=-1, keepdims=True)
    return v / np.clip(n, 1e-9, None)


def env(d):
    """Окружение для отражений: тёмный пол, холодный верх, золотой отсвет снизу."""
    up = np.clip(d[:, 1], -1, 1)
    t = (up + 1) * 0.5
    top = np.array([0.085, 0.115, 0.165])
    bot = np.array([0.010, 0.011, 0.014])
    col = bot[None, :] * (1 - t)[:, None] + top[None, :] * t[:, None]
    low = np.clip(-up, 0, 1) ** 2
    return col + np.array([0.30, 0.20, 0.05])[None, :] * low[:, None] * 0.5


def hit_sphere(o, d):
    oc = o - SPH_C
    b = (d * oc).sum(-1)
    c = (oc * oc).sum(-1) - SPH_R ** 2
    disc = b * b - c
    t = np.full(len(d), np.inf)
    ok = disc > 0
    if not ok.any():
        return t
    sq = np.sqrt(disc[ok])
    t1 = -b[ok] - sq
    t2 = -b[ok] + sq
    tt = np.where(t1 > 1e-4, t1, t2)
    tt = np.where(tt > 1e-4, tt, np.inf)
    t[ok] = tt
    return t


def hit_ring(o, d):
    den = d @ RING_N
    t = np.full(len(d), np.inf)
    ok = np.abs(den) > 1e-7
    if not ok.any():
        return t
    tt = -(o @ RING_N)[ok] / den[ok]
    p = o[ok] + d[ok] * tt[:, None]
    rad = np.linalg.norm(p, axis=1)
    good = (tt > 1e-4) & (rad >= RING_IN) & (rad <= RING_OUT)
    idx = np.where(ok)[0][good]
    t[idx] = tt[good]
    return t


def hit_floor(o, d):
    t = np.full(len(d), np.inf)
    ok = np.abs(d[:, 1]) > 1e-7
    if not ok.any():
        return t
    tt = (FLOOR_Y - o[ok, 1]) / d[ok, 1]
    good = tt > 1e-4
    idx = np.where(ok)[0][good]
    t[idx] = tt[good]
    return t


def shadowed(p, ldir):
    """Заслоняет ли что-то источник: сфера или кольцо."""
    o = p + ldir * 2e-3
    ts = hit_sphere(o, ldir)
    tr = hit_ring(o, ldir)
    return np.isfinite(np.minimum(ts, tr))


def shade(p, n, v, alb, spec_pow, refl_w, gold=False):
    col = np.zeros((len(p), 3))
    ndv = np.clip((n * v).sum(-1), 0, 1)
    fres = 0.04 + 0.96 * (1 - ndv) ** 5
    for lp, lc, li in LIGHTS:
        ldir = normalize(lp[None, :] - p)
        ndl = np.clip((n * ldir).sum(-1), 0, 1)
        h = normalize(ldir + v)
        ndh = np.clip((n * h).sum(-1), 0, 1)
        dist2 = ((lp[None, :] - p) ** 2).sum(-1)
        atten = li / (1.0 + 0.25 * dist2)
        sh = np.where(shadowed(p, ldir), 0.10, 1.0)
        col += (lc[None, :] * (atten * sh)[:, None]) * (
            alb[None, :] * ndl[:, None] + (ndh ** spec_pow)[:, None] * (0.85 if gold else 0.45)
        )
    rdir = normalize(v - 2 * (n * v).sum(-1, keepdims=True) * n)
    refl = env(rdir)
    if gold:
        refl = refl * np.array([1.7, 1.25, 0.42]) + np.array([0.055, 0.035, 0.005])
    col += refl * (refl_w * (0.30 + 0.70 * fres))[:, None]
    return col


def camera_rays(size, ox, oy):
    """Лучи для подпикселя (ox, oy) в [0,1)."""
    xs = ((np.arange(size) + ox) / size) * 2 - 1
    ys = 1 - ((np.arange(size) + oy) / size) * 2
    X, Y = np.meshgrid(xs, ys)
    tan = np.tan(FOV / 2)
    dirs = np.stack([X * tan, Y * tan, np.ones_like(X)], -1).reshape(-1, 3)
    fwd = normalize(TARGET - CAM)
    right = normalize(np.cross(fwd, np.array([0.0, 1.0, 0.0])))
    up = np.cross(right, fwd)
    dw = normalize(dirs[:, 0:1] * right + dirs[:, 1:2] * up + dirs[:, 2:3] * fwd)
    o = np.broadcast_to(CAM, dw.shape).copy()
    return o, dw


def trace(o, d):
    ts, tr, tf = hit_sphere(o, d), hit_ring(o, d), hit_floor(o, d)
    t_all = np.stack([ts, tr, tf])
    who = np.argmin(t_all, axis=0)
    tmin = t_all.min(axis=0)
    img = env(d) * 0.30
    any_hit = np.isfinite(tmin)

    p = o + d * np.where(any_hit, tmin, 0.0)[:, None]
    v = -d

    m0 = any_hit & (who == 0)
    if m0.any():
        n = normalize(p[m0] - SPH_C)
        col = shade(p[m0], n, v[m0], SPH_ALB, 240, 1.0)
        # честный отскок: что реально видит сфера в отражении
        rd = normalize(v[m0] - 2 * (n * v[m0]).sum(-1, keepdims=True) * n)
        o2 = p[m0] + rd * 3e-3
        tr2 = hit_ring(o2, rd)
        tf2 = hit_floor(o2, rd)
        ndv = np.clip((n * v[m0]).sum(-1), 0, 1)
        fres = 0.04 + 0.96 * (1 - ndv) ** 5
        refl_col = np.zeros_like(col)
        mr = np.isfinite(tr2)
        mf = np.isfinite(tf2) & ~mr
        refl_col[mr] = np.array([1.00, 0.78, 0.28]) * 0.55      # кольцо в отражении
        refl_col[mf] = np.array([0.06, 0.07, 0.09]) * 0.55      # пол
        col += refl_col * (0.35 + 0.65 * fres)[:, None]
        img[m0] = col

    m1 = any_hit & (who == 1)
    if m1.any():
        n = np.repeat(RING_N[None, :], m1.sum(), 0)
        rad = normalize(p[m1])
        # скос к краям: лента получает «толщину»
        edge = np.clip((np.linalg.norm(p[m1], axis=1) - RING_RC) / ((RING_OUT - RING_IN) / 2), -1, 1)
        n = normalize(n + rad * (edge * 0.55)[:, None])
        flip = (n * v[m1]).sum(-1) < 0
        n[flip] *= -1
        img[m1] = shade(p[m1], n, v[m1], RING_ALB, 320, 1.45, gold=True)

    m2 = any_hit & (who == 2)
    if m2.any():
        n = np.tile(np.array([0.0, 1.0, 0.0]), (m2.sum(), 1))
        col = shade(p[m2], n, v[m2], FLOOR_ALB, 60, 0.5)
        img[m2] = col

    return img


def render():
    acc = np.zeros((SIZE * SIZE, 3))
    n_pass = 0
    for iy in range(SS):
        for ix in range(SS):
            o, d = camera_rays(SIZE, (ix + 0.5) / SS, (iy + 0.5) / SS)
            acc += trace(o, d)
            n_pass += 1
    img = acc / n_pass

    x = np.clip(img * EXPOSURE, 0, None)
    a, b, c, d_, e = 2.51, 0.03, 2.43, 0.59, 0.14
    x = np.clip((x * (a * x + b)) / (x * (c * x + d_) + e), 0, 1)
    x = np.power(x, 1 / 2.2)
    return (x.reshape(SIZE, SIZE, 3) * 255).astype(np.uint8)


def add_panel(img: Image.Image, glyph: str) -> Image.Image:
    W, H = img.size
    panel = Image.new('RGBA', (W, H), (0, 0, 0, 0))
    d = ImageDraw.Draw(panel)
    size = int(W * 0.27)
    x0, y0 = int(W * 0.615), int(H * 0.11)
    box = [x0, y0, x0 + size, y0 + size]
    color = GLYPH_COLORS.get(glyph, (255, 210, 94))
    d.rounded_rectangle(box, radius=int(size * 0.11), fill=color + (22,),
                        outline=color + (225,), width=max(2, W // 380))
    inset = size * 0.055
    d.rounded_rectangle([box[0] + inset, box[1] + inset, box[2] - inset, box[3] - inset],
                        radius=int(size * 0.08), outline=color + (110,), width=max(1, W // 900))
    for i in range(3):
        yy = box[1] + size * (0.24 + 0.26 * i)
        d.line([(box[0] + size * 0.09, yy), (box[2] - size * 0.09, yy)], fill=color + (55,), width=1)
    font = None
    for path in ('/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
                 '/usr/share/fonts/truetype/dejavu/DejaVuSansMono-Bold.ttf'):
        if Path(path).exists():
            font = ImageFont.truetype(path, int(size * 0.6))
            break
    if font:
        d.text((box[0] + size / 2, box[1] + size * 0.52), glyph, font=font,
               fill=color + (255,), anchor='mm')
    glow = panel.filter(ImageFilter.GaussianBlur(W // 230))
    out = Image.alpha_composite(img.convert('RGBA'), glow)
    return Image.alpha_composite(out, panel)


def main():
    arr = render()
    img = Image.fromarray(arr).filter(ImageFilter.GaussianBlur(0.5))
    img = add_panel(img, GLYPH)
    big = img.resize((1400, 1400), Image.LANCZOS)
    dst = OUT_DIR / f"{GLYPH_FILES.get(GLYPH, 'orby')}.png"
    big.save(dst)
    print('сохранено:', dst, big.size)


if __name__ == '__main__':
    main()
