#!/usr/bin/env python3
"""social-cover-overlay.py — накладывает текст на обложку поста (1280x720).

Шрифты — сайта (Inter, JetBrains Mono), сконвертированы из woff2 в /tmp/fonts.
ВАЖНО: woff2-сабсеты сайта раздельные — кириллица и латиница в разных файлах,
поэтому текст рисуется ПОСИМВОЛЬНО: кириллица -> *-cyr.ttf, латиница/цифры -> *-lat.ttf,
символы (→ ✓) -> DejaVuSans (в Inter/JetBrains-сабсетах их нет).

Запуск:
  python3 social-cover-overlay.py --base cover-v5.png --out cover-v5-text.png
"""
import argparse
from PIL import Image, ImageDraw, ImageFont

FONTS = {
    "inter_cyr": "/tmp/fonts/inter-cyr.ttf",
    "inter_lat": "/tmp/fonts/inter-lat.ttf",
    "mono_cyr": "/tmp/fonts/jb-cyr.ttf",
    "mono_lat": "/tmp/fonts/jb-lat.ttf",
    "fallback": "/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf",
}
GOLD = (201, 162, 39)        # #C9A227
WHITE = (242, 243, 245)
MUTED = (167, 173, 182)
DIM = (120, 126, 136)
SPECIAL = set("→←↑↓✓✔•—–")

# Раскладка под пост (координаты в пикселях 1280x720) — по коду материала (--code).
TEXTS = {
    "06-001": {
        "ru": {
            "tag": "K2DEVOPS · БОРТОВОЙ ЖУРНАЛ · 06-001",
            "title": "Проверка восстановления",
            "sub": "база WordPress из снимка → копия → сверка",
            "labels": [
                (280, 652, "ЖИВАЯ БАЗА"),
                (648, 652, "СНИМОК"),
                (987, 652, "ВОССТАНОВЛЕННАЯ КОПИЯ"),
            ],
        },
        "en": {
            "tag": "K2DEVOPS · JOURNAL · 06-001",
            "title": "Restore check",
            "sub": "WordPress database rebuilt from a snapshot → copy → compare",
            "labels": [
                (280, 652, "LIVE DATABASE"),
                (648, 652, "SNAPSHOT"),
                (987, 652, "RESTORED COPY"),
            ],
        },
    },
    "00-001": {
        "ru": {
            "tag": "K2DEVOPS · АТЛАС · 00-001",
            "title": "Первый вход на VPS",
            "sub": "обновить систему → свой пользователь → ключ → файрвол",
            "labels": [
                (275, 652, "СЕРВЕР ОТКРЫТ"),
                (640, 652, "КЛЮЧ ВМЕСТО ПАРОЛЯ"),
                (995, 652, "ФАЙРВОЛ"),
            ],
        },
        "en": {
            "tag": "K2DEVOPS · ATLAS · 00-001",
            "title": "First login to a VPS",
            "sub": "update → your own user → key instead of password → firewall",
            "labels": [
                (275, 652, "SERVER WIDE OPEN"),
                (640, 652, "KEY INSTEAD OF PASSWORD"),
                (995, 652, "FIREWALL"),
            ],
        },
    },
}
SITE = "denisloza.com"

# Лого в правом верхнем углу: ГЛАВНЫЙ ГЕРОЙ (орб в лыжных очках) + слово K2Ops
LOGO_MARK = "/mnt/d/hermes/workspace/projects/devops/site/brand/orb/hero/main-hero-2048.png"
LOGO_W = WHITE
LOGO_G = GOLD
LOGO_CURSOR = (255, 176, 0)   # #FFB000 — оранжевый курсор из логотипа сайта


def paste_logo(im, right=56, top=40, mark_h=56, size=30):
    """Лого K2Ops: [орб] K2Ops▮ — прижат к правому верхнему углу."""
    W = im.size[0]
    mark = Image.open(LOGO_MARK).convert("RGBA")
    mark = mark.crop(mark.getbbox())
    sc = mark_h / mark.height
    mark = mark.resize((round(mark.width * sc), mark_h), Image.LANCZOS)

    f = ImageFont.truetype(FONTS["mono_lat"], size)
    try:
        f.set_variation_by_name("Bold")
    except Exception:  # noqa: BLE001
        pass
    d = ImageDraw.Draw(im)
    w_k2 = sum(d.textlength(c, font=f) for c in "K2")
    w_ops = sum(d.textlength(c, font=f) for c in "DevOps")
    gap, gap2, cur_w = 12, 8, 6
    total = mark.width + gap + w_k2 + w_ops + gap2 + cur_w
    x = W - right - total

    im.alpha_composite(mark, (int(x), top))
    bb = f.getbbox("K2Ops")
    th = bb[3] - bb[1]
    ty = top + (mark_h - th) // 2 - bb[1]
    tx = x + mark.width + gap
    dd = ImageDraw.Draw(im)
    for ch in "K2":
        dd.text((tx, ty), ch, font=f, fill=LOGO_W)
        tx += dd.textlength(ch, font=f)
    for ch in "DevOps":
        dd.text((tx, ty), ch, font=f, fill=LOGO_G)
        tx += dd.textlength(ch, font=f)
    dd.rectangle([tx + gap2, ty + bb[1] + 3, tx + gap2 + cur_w, ty + bb[3] - 3], fill=LOGO_CURSOR)

_cache = {}


def get_font(kind, size, weight=None):
    key = (kind, size, weight)
    if key in _cache:
        return _cache[key]
    base = "mono" if kind == "mono" else "inter"
    f = ImageFont.truetype(FONTS[f"{base}_cyr"], size)
    if weight:
        try:
            f.set_variation_by_name(weight)
        except Exception:  # noqa: BLE001
            pass
    f_lat = ImageFont.truetype(FONTS[f"{base}_lat"], size)
    if weight:
        try:
            f_lat.set_variation_by_name(weight)
        except Exception:  # noqa: BLE001
            pass
    f_fb = ImageFont.truetype(FONTS["fallback"], size)
    _cache[key] = (f, f_lat, f_fb)
    return _cache[key]


def pick_font(ch, fonts):
    if ch in SPECIAL:
        return fonts[2]
    o = ord(ch)
    if 0x0400 <= o <= 0x04FF:
        return fonts[0]
    return fonts[1]


def text_len(d, text, fonts, spacing):
    x = 0.0
    for ch in text:
        x += d.textlength(ch, font=pick_font(ch, fonts)) + spacing
    return x


def draw(im, xy, text, fonts, fill, anchor="la", spacing=0, shadow=True):
    d = ImageDraw.Draw(im)
    total = text_len(d, text, fonts, spacing)
    x, y = xy
    if anchor.startswith("m"):
        x -= total / 2
    elif anchor.startswith("r"):
        x -= total
    for ch in text:
        fnt = pick_font(ch, fonts)
        if shadow:
            d.text((x + 1, y + 1), ch, font=fnt, fill=(0, 0, 0))
        d.text((x, y), ch, font=fnt, fill=fill)
        x += d.textlength(ch, font=fnt) + spacing


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--base", required=True)
    ap.add_argument("--out", required=True)
    ap.add_argument("--lang", default="ru", choices=["ru", "en"])
    ap.add_argument("--code", default="06-001", choices=sorted(TEXTS))
    args = ap.parse_args()
    POST = TEXTS[args.code][args.lang]

    im = Image.open(args.base).convert("RGBA")
    W, H = im.size

    # мягкий градиент в левом верхнем углу (и по X, и по Y)
    grad = Image.new("RGBA", (W, H), (0, 0, 0, 0))
    gd = ImageDraw.Draw(grad)
    for x in range(0, 700, 2):
        for y in range(0, 210, 2):
            a = int(115 * max(0, 1 - x / 700) * max(0, 1 - y / 210))
            if a:
                gd.rectangle([x, y, x + 1, y + 1], fill=(10, 11, 13, a))
    im = Image.alpha_composite(im, grad)

    sh = 0  # раскладка текста единая для всех постов; верх резервируется в промпте
    draw(im, (64, 44 + sh), POST["tag"], get_font("mono", 17), GOLD, spacing=1.5)
    draw(im, (62, 74 + sh), POST["title"], get_font("inter", 46, "SemiBold"), WHITE)
    draw(im, (64, 134 + sh), POST["sub"], get_font("inter", 22, "Regular"), MUTED)

    for cx, y, text in POST["labels"]:
        draw(im, (cx, y), text, get_font("mono", 19), GOLD, anchor="ma", spacing=1.2)

    draw(im, (W - 56, H - 36), SITE, get_font("mono", 17), DIM, anchor="ra")
    paste_logo(im)

    im.convert("RGB").save(args.out, optimize=True)
    print("saved", args.out, im.size)


if __name__ == "__main__":
    main()
