#!/usr/bin/env python3
"""social-cover-gen.py — обложка к посту TG-канала K2Ops (1280x720, 16:9) через локальный ComfyUI.

Модель: Flux 2 Klein 9B DIST (GGUF BF16), 4 шага, euler, cfg 1.0.
Текст на картинку НЕ генерируется — только фон/объект; заголовок накладывается оверлеем.

Запуск:
  python3 tools/social-cover-gen.py --variant 1 --seed 7201 --out ../../social/posts/2026-12-20-first-post/cover-v1.png
  python3 tools/social-cover-gen.py --all --outdir ../../social/posts/2026-12-20-first-post
"""
import argparse
import json
import time
import urllib.parse
import urllib.request
from pathlib import Path

BASE_URL = "http://172.30.240.1:8188"

# Только цветовое оформление (фирменная палитра), БЕЗ бренд-персонажа и логотипов.
# Сюжет - по теме конкретного поста. Здесь - пост 06-001 «Проверка восстановления:
# развернул базу WordPress из снимка»: живая БД -> янтарный снимок (снимок в стекле) ->
# поток частиц восстанавливает вторую копию -> тонкая линия проверки связывает обе.
STYLE = (
    "Premium minimalist 3D tech illustration, cinematic studio lighting. "
    "Color scheme ONLY: deep charcoal graphite background (#0F1114), matte dark graphite surfaces, "
    "warm brass-gold accent light (#C9A227). "
)

NO_TEXT = (
    " No text, no letters, no numbers, no typography, no logos, no watermark, no people, "
    "no faces, no clutter, no screens, no UI."
)

PROMPT = STYLE + (
    "A calm dark scene telling the story of a database snapshot being restored and verified: "
    "three objects in a row on a smooth dark graphite floor. On the left: a complete matte-black "
    "database cylinder made of five stacked discs with thin brass-gold seams, standing on the floor, "
    "calm. In the center: a translucent amber glass cube standing on the floor, containing a frozen "
    "miniature stack of the same discs, with tiny frost sparkles inside the glass. A thin glowing "
    "brass-gold line runs from the base of the left cylinder along the floor and curves up into the "
    "glass cube, like a source link from the live database to the snapshot. On the right: a second, "
    "identical database cylinder, rebuilding: its lower discs are solid and dark, the upper disc is "
    "made of glowing brass-gold particles. The restoration flow starts at the top of the glass cube: "
    "a bright golden point glows exactly on the top edge of the cube, and from it a thin glowing "
    "brass-gold arc sweeps up and to the right, ending exactly above the right cylinder. Along this "
    "arc a dense stream of fine glowing brass-gold particles travels away from the cube, left to "
    "right, and pours down into the top of the right cylinder, filling it. The direction is clearly "
    "from the snapshot cube to the new database; the air above the arc is empty. Soft volumetric "
    "glow, shallow depth of field, balanced symmetrical composition, empty dark space at the top."
) + NO_TEXT

# Пять сидов на один и тот же промпт: модель даёт вариации одной темы.
SEEDS = [9101, 9202, 9303, 9404, 9505]

VARIANTS = {
    1: {
        "name": "restore-from-snapshot",
        "prompt": PROMPT,
    },
}

NEGATIVE = "text, letters, numbers, typography, watermark, logo, signature, people, faces, clutter, blurry, low quality"


def api(path, payload=None, timeout=600):
    data = json.dumps(payload).encode() if payload is not None else None
    headers = {"Content-Type": "application/json"} if data else {}
    req = urllib.request.Request(BASE_URL + path, data=data, headers=headers)
    with urllib.request.urlopen(req, timeout=timeout) as r:
        body = r.read()
    return json.loads(body) if body else {}


def free_vram():
    try:
        api("/free", {"unload_models": True, "free_memory": True}, timeout=120)
    except Exception as e:  # noqa: BLE001
        print("free skip:", e)


def build_wf(prompt: str, negative: str, width: int, height: int, steps: int, seed: int, prefix: str):
    return {
        "1": {"class_type": "LoaderGGUF", "inputs": {"gguf_name": "flux-2-klein-9b-BF16.gguf"}},
        "2": {"class_type": "GPUCLIPLoaderGGUF",
              "inputs": {"clip_name": "flux2-klein-9b-uncensored-text-encoder-q8_0.gguf",
                         "type": "flux2", "device": "cuda:0"}},
        "3": {"class_type": "VAELoader", "inputs": {"vae_name": "flux2-vae.safetensors"}},
        "7": {"class_type": "CLIPTextEncode", "inputs": {"text": prompt, "clip": ["2", 0]}},
        "9": {"class_type": "CLIPTextEncode", "inputs": {"text": negative, "clip": ["2", 0]}},
        "10": {"class_type": "CFGGuider",
               "inputs": {"model": ["1", 0], "positive": ["7", 0], "negative": ["9", 0], "cfg": 1.0}},
        "11": {"class_type": "KSamplerSelect", "inputs": {"sampler_name": "euler"}},
        "12": {"class_type": "Flux2Scheduler", "inputs": {"steps": steps, "width": width, "height": height}},
        "13": {"class_type": "RandomNoise", "inputs": {"noise_seed": seed}},
        "14": {"class_type": "EmptyFlux2LatentImage", "inputs": {"width": width, "height": height, "batch_size": 1}},
        "15": {"class_type": "SamplerCustomAdvanced",
               "inputs": {"noise": ["13", 0], "guider": ["10", 0], "sampler": ["11", 0],
                          "sigmas": ["12", 0], "latent_image": ["14", 0]}},
        "16": {"class_type": "VAEDecode", "inputs": {"samples": ["15", 0], "vae": ["3", 0]}},
        "17": {"class_type": "SaveImage", "inputs": {"images": ["16", 0], "filename_prefix": prefix}},
    }


def run_wf(wf, out: Path, timeout_s: int = 900) -> float:
    try:
        pid = api("/prompt", {"prompt": wf, "client_id": "k2-cover"})["prompt_id"]
    except urllib.error.HTTPError as e:
        raise SystemExit("ComfyUI отклонил граф: " + e.read().decode()[:800])
    t0 = time.time()
    while time.time() - t0 < timeout_s:
        hist = api(f"/history/{pid}")
        if pid in hist:
            status = hist[pid].get("status", {})
            if status.get("status_str") == "error":
                raise SystemExit("ошибка генерации: " + json.dumps(status, ensure_ascii=False)[:500])
            images = [i for o in hist[pid].get("outputs", {}).values() for i in o.get("images", [])]
            if images:
                img = images[-1]
                q = urllib.parse.urlencode({"filename": img["filename"],
                                            "subfolder": img.get("subfolder", ""),
                                            "type": img.get("type", "output")})
                out.parent.mkdir(parents=True, exist_ok=True)
                out.write_bytes(urllib.request.urlopen(f"{BASE_URL}/view?{q}", timeout=180).read())
                dt = round(time.time() - t0, 1)
                print(f"готово: {out} ({dt} с)")
                return dt
        time.sleep(2)
    raise SystemExit("таймаут генерации")


def top_margin(path):
    """Верхняя граница объектов на кадре: первая строка, где есть пиксель ярче фона.
    Правило: объекты начинаются не выше ~24% высоты (иначе текст-оверлей заденет рисунок)."""
    from PIL import Image
    im = Image.open(path).convert("RGB"); W, H = im.size; px = im.load()
    for y in range(0, H, 2):
        for x in range(0, W, 4):
            r, g, b = px[x, y]
            if r + g + b > 170:
                return y
    return H


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--variant", type=int, choices=sorted(VARIANTS))
    ap.add_argument("--all", action="store_true")
    ap.add_argument("--seed", type=int, default=7201)
    ap.add_argument("--steps", type=int, default=4)
    ap.add_argument("--width", type=int, default=1280)
    ap.add_argument("--height", type=int, default=720)
    ap.add_argument("--out")
    ap.add_argument("--outdir")
    ap.add_argument("--no-free", action="store_true")
    ap.add_argument("--prompt-file", help="файл с полным промптом (если тема новая); по умолчанию — встроенный PROMPT")
    ap.add_argument("--seeds", help="список сидов через запятую, напр. 10101,10202,10303,10404,10505")
    ap.add_argument("--prefix", default="k2ops/social/post")
    args = ap.parse_args()

    if not args.all and not args.variant:
        raise SystemExit("укажи --variant N или --all")
    if args.all and not args.outdir:
        raise SystemExit("для --all нужен --outdir")
    if not args.all and not args.out:
        raise SystemExit("для --variant нужен --out")

    if not args.no_free:
        free_vram()

    _prompt = Path(args.prompt_file).read_text(encoding="utf-8").strip() if args.prompt_file else None
    _seeds = [int(s.strip()) for s in args.seeds.split(",") if s.strip()] if args.seeds else SEEDS

    if args.all:
        base_prompt = _prompt or VARIANTS[1]["prompt"]
        for i, seed in enumerate(_seeds, start=1):
            out = Path(args.outdir) / f"cover-v{i}.png"
            wf = build_wf(base_prompt, NEGATIVE, args.width, args.height, args.steps, seed,
                          f"{args.prefix}-v{i}")
            print(f"вариант {i} seed={seed} {args.width}x{args.height} steps={args.steps}")
            run_wf(wf, out)
            _tm = top_margin(out); _pct = round(100 * _tm / args.height)
            print(f"   верх пустой до y={_tm} ({_pct}%)" + ("  ⚠ текст может задеть рисунок" if _pct < 24 else ""))
    else:
        spec = VARIANTS[args.variant]
        base_prompt = _prompt or spec["prompt"]
        wf = build_wf(base_prompt, NEGATIVE, args.width, args.height, args.steps, args.seed,
                      f"{args.prefix}-v{args.variant}")
        print(f"вариант {args.variant} ({spec['name']}) seed={args.seed} {args.width}x{args.height} steps={args.steps}")
        run_wf(wf, Path(args.out))


if __name__ == "__main__":
    main()
