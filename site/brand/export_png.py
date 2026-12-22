# -*- coding: utf-8 -*-
"""PNG-экспорт бренд-кита K2Ops: знак ORB-1 и логотипы.

Запуск:  python export_png.py
Создаёт рядом:
  site-icon-512.png    — главная иконка сайта (знак ORB-1 на плашке), 512×512
  orb-mark-512.png     — прозрачный знак ORB-1, 512×512
  k2ops-logo-dark.png  — логотип для тёмного фона (прозрачный фон)
  k2ops-logo-light.png — логотип для светлого фона (прозрачный фон)
Шрифты: Consolas Bold (текст логотипа); в SVG-исходниках — стек JetBrains Mono → Consolas.
"""
from pathlib import Path

from PIL import Image, ImageChops, ImageDraw, ImageFont, ImageOps

OUT = Path(__file__).parent

# Палитра «тёмный метал + золото» (BRAND-GUIDE §2)
BLACK = (11, 12, 14, 255)          # #0B0C0E
PLATE_TOP = (49, 56, 65, 255)      # #313841
PLATE_BOT = (15, 18, 22, 255)      # #0F1216
BODY_LIGHT = (89, 98, 108, 255)    # #59626C
BODY_DARK = (18, 21, 26, 255)      # #12151A
GOLD = (201, 162, 39, 255)         # #C9A227
GOLD_HI = (232, 199, 102, 255)     # #E8C766
GOLD_DK = (140, 111, 31, 255)      # #8C6F1F
AMBER = (255, 176, 0, 255)         # #FFB000
AMBER_HI = (255, 225, 160, 230)
TEXT_LIGHT = (232, 230, 224, 255)  # #E8E6E0
TEXT_DARK = (20, 22, 26, 255)      # #14161A
MUTED_LIGHT = (154, 160, 168, 255)  # #9AA0A8
MUTED_DARK = (90, 95, 102, 255)    # #5A5F66

FONT_BOLD = r"C:\Windows\Fonts\consolab.ttf"
FONT_REG = r"C:\Windows\Fonts\consola.ttf"

for _font in (FONT_BOLD, FONT_REG):
    if not Path(_font).exists():
        raise SystemExit(f"Шрифт не найден: {_font} — установи Consolas или поправь путь в export_png.py")


def _lerp(a, b, t):
    return tuple(int(round(a[i] + (b[i] - a[i]) * t)) for i in range(3)) + (255,)


def _vertical_gradient(size, c1, c2):
    w, h = size
    img = Image.new("RGBA", size)
    d = ImageDraw.Draw(img)
    for y in range(h):
        d.line([(0, y), (w, y)], fill=_lerp(c1, c2, y / max(1, h - 1)))
    return img


def render_orb(px=512, plate=True, ss=2):
    """Знак ORB-1: сфера (графит-металлик, светлый верх) в латунном кольце (кольцо ОКРУГАЕТ сферу)."""
    W = px * ss
    k = W / 64.0
    img = Image.new("RGBA", (W, W), (0, 0, 0, 0))

    if plate:
        grad = _vertical_gradient((W, W), PLATE_TOP, PLATE_BOT)
        mask = Image.new("L", (W, W), 0)
        ImageDraw.Draw(mask).rounded_rectangle(
            [3 * k, 3 * k, 61 * k, 61 * k], radius=14 * k, fill=255)
        img.paste(grad, (0, 0), mask)

    cx = 32 * k
    cy = 32 * k          # центр сферы
    rcy = 33 * k         # центр кольца
    r = 15.5 * k

    sph_mask = Image.new("L", (W, W), 0)
    ImageDraw.Draw(sph_mask).ellipse([cx - r, cy - r, cx + r, cy + r], fill=255)

    # 1. кольцо: дальняя половина (полный эллипс позади сферы)
    back = Image.new("RGBA", (W, W), (0, 0, 0, 0))
    db = ImageDraw.Draw(back)
    db.ellipse([cx - 25 * k, rcy - 7.6 * k, cx + 25 * k, rcy + 7.6 * k],
               outline=GOLD, width=max(2, round(2.4 * k)))
    db.ellipse([cx - 24.1 * k, rcy - 6.9 * k, cx + 24.1 * k, rcy + 6.9 * k],
               outline=GOLD_HI, width=max(1, round(0.7 * k)))
    back = back.rotate(-16, center=(cx, rcy), resample=Image.BICUBIC)
    img.alpha_composite(back)

    # 2. сфера: базовый тон
    sphere = Image.new("RGBA", (W, W), (0, 0, 0, 0))
    ImageDraw.Draw(sphere).ellipse([cx - r, cy - r, cx + r, cy + r], fill=(42, 48, 56, 255))

    # светлое пятно сверху-слева
    lw = int(2.6 * r)
    lg = ImageOps.invert(Image.radial_gradient("L").resize((lw, lw)))
    light = Image.new("RGBA", (lw, lw), (140, 152, 164, 195))
    light.putalpha(ImageChops.multiply(light.getchannel("A"), lg))
    sphere.alpha_composite(light, (int(cx - 0.45 * r - lw / 2), int(cy - 0.45 * r - lw / 2)))

    # тёмное пятно снизу-справа
    dw = int(2.4 * r)
    dg = ImageOps.invert(Image.radial_gradient("L").resize((dw, dw)))
    dark = Image.new("RGBA", (dw, dw), (8, 11, 15, 215))
    dark.putalpha(ImageChops.multiply(dark.getchannel("A"), dg))
    sphere.alpha_composite(dark, (int(cx + 0.35 * r - dw / 2), int(cy + 0.35 * r - dw / 2)))

    sphere.putalpha(ImageChops.multiply(sphere.getchannel("A"), sph_mask))
    img.alpha_composite(sphere)

    # латунный кант сферы
    dd = ImageDraw.Draw(img)
    dd.ellipse([cx - 15.1 * k, cy - 15.1 * k, cx + 15.1 * k, cy + 15.1 * k],
               outline=(201, 162, 39, 150), width=max(1, round(0.7 * k)))

    # 3. сенсорная полоса
    band = Image.new("RGBA", (W, W), (0, 0, 0, 0))
    db = ImageDraw.Draw(band)
    db.ellipse([cx - 17 * k, cy - 3.2 * k, cx + 17 * k, cy + 3.2 * k], fill=(255, 176, 0, 70))
    db.ellipse([cx - 16.5 * k, cy - 2.2 * k, cx + 16.5 * k, cy + 2.2 * k], fill=AMBER)
    db.ellipse([cx - 15.5 * k, cy - 0.75 * k, cx + 15.5 * k, cy + 0.75 * k], fill=AMBER_HI)
    band.putalpha(ImageChops.multiply(band.getchannel("A"), sph_mask))
    img.alpha_composite(band)

    # 4. кольцо: ближняя дуга (перед сферой, снизу)
    front = Image.new("RGBA", (W, W), (0, 0, 0, 0))
    dr = ImageDraw.Draw(front)
    dr.arc([cx - 25 * k, rcy - 7.6 * k, cx + 25 * k, rcy + 7.6 * k],
           0, 180, fill=GOLD, width=max(2, round(2.4 * k)))
    dr.arc([cx - 24.1 * k, rcy - 6.9 * k, cx + 24.1 * k, rcy + 6.9 * k],
           0, 180, fill=GOLD_HI, width=max(1, round(0.7 * k)))
    front = front.rotate(-16, center=(cx, rcy), resample=Image.BICUBIC)
    img.alpha_composite(front)

    # блик
    hr = 1.4 * k
    dd.ellipse([25.5 * k - hr, 23 * k - hr, 25.5 * k + hr, 23 * k + hr],
               fill=(232, 230, 224, 130))

    if plate:
        dd.rounded_rectangle([3 * k, 3 * k, 61 * k, 61 * k], radius=14 * k,
                             outline=(201, 162, 39, 235), width=max(1, round(1.2 * k)))

    return img.resize((px, px), Image.LANCZOS)


def make_logo(dark=True):
    name = "k2ops-logo-dark.png" if dark else "k2ops-logo-light.png"
    main = TEXT_LIGHT if dark else TEXT_DARK
    ops = GOLD if dark else GOLD_DK
    muted = MUTED_LIGHT if dark else MUTED_DARK
    cursor = AMBER if dark else GOLD

    f_main = ImageFont.truetype(FONT_BOLD, 120)
    f_tag = ImageFont.truetype(FONT_REG, 26)
    probe = ImageDraw.Draw(Image.new("RGBA", (8, 8)))

    w_main = probe.textlength("K2Ops", font=f_main)
    tag = "PROTOCOL OPS · DEV BLOG"
    w_tag = sum(probe.textlength(ch, font=f_tag) + 10 for ch in tag) - 10

    sym = 176
    pad, gap, cur_w, cur_gap = 28, 44, 52, 26
    W = int(max(pad + sym + gap + w_main + cur_gap + cur_w, pad + sym + gap + w_tag) + pad)
    H = 300

    img = Image.new("RGBA", (W, H), (0, 0, 0, 0))
    img.alpha_composite(render_orb(sym, plate=True), (pad, (H - sym) // 2))

    d = ImageDraw.Draw(img)
    asc, desc = f_main.getmetrics()
    tag_asc, tag_desc = f_tag.getmetrics()
    block = (asc + desc) + 10 + (tag_asc + tag_desc)
    x = pad + sym + gap
    y_text = (H - block) / 2
    d.text((x, y_text), "K2", font=f_main, fill=main)
    d.text((x + probe.textlength("K2", font=f_main), y_text), "Ops", font=f_main, fill=ops)

    cur_h = 92
    cy0 = y_text + (asc - cur_h) / 2
    d.rounded_rectangle([x + w_main + cur_gap, cy0, x + w_main + cur_gap + cur_w, cy0 + cur_h],
                        radius=6, fill=cursor)

    x = pad + sym + gap
    y_tag = y_text + (asc + desc) + 10
    for ch in tag:
        d.text((x, y_tag), ch, font=f_tag, fill=muted)
        x += probe.textlength(ch, font=f_tag) + 10

    img.save(OUT / name)
    print("OK", name, img.size)


def make_site_icon():
    render_orb(512, plate=True).save(OUT / "site-icon-512.png")
    print("OK site-icon-512.png (512, 512)")


def make_mark():
    render_orb(512, plate=False).save(OUT / "orb-mark-512.png")
    print("OK orb-mark-512.png (512, 512)")


if __name__ == "__main__":
    make_site_icon()
    make_mark()
    make_logo(dark=True)
    make_logo(dark=False)
