#!/usr/bin/env python3
"""orb-gen.py — генерация сферы Orby через ComfyUI API (воспроизводимо).

Зачем: рендеры теряются при очистке output и не должны держаться "на памяти".
Здесь зафиксированы модель, сид и промпт, поэтому картинку можно пересобрать
в любой момент без угадывания.

Режимы:
  --mode dist      DIST 9B (flux-2-klein-9b-BF16.gguf), 4 шага, euler, CFG 1.
                   ReferenceLatent от иконки — правильный наклон кольца.
  --mode nobg      Qwen-Image 2.1: удаление фона, RGBA-выход.

Примеры:
  python3 tools/orb-gen.py --mode dist --seed 7101 --out site/brand/orb/base/icon-1.png
  python3 tools/orb-gen.py --mode nobg --src site/brand/orb/base/icon-1.png \
      --out site/brand/orb/base/icon-1-alpha.png
"""
import argparse
import json
import time
import urllib.parse
import urllib.request
import uuid
from pathlib import Path

BASE_URL = "http://172.30.240.1:8188"

SPHERE_PROMPT = (
    "Match the ring orientation of <image1> exactly: the gold ring around the sphere is tilted so that its "
    "LEFT side is UP and its RIGHT side is DOWN. Photorealistic 3D render of the same kind of object: one glossy "
    "black metal sphere with fine vertical brushed grooves, perfectly centered in the square frame with equal "
    "empty margins on all sides. Soft key light from the upper left, cool rim light, dark charcoal background, "
    "high contrast, sharp reflections. Single ring only, no double rings, no text, no panel."
)


def api(path, payload=None, timeout=600):
    data = json.dumps(payload).encode() if payload is not None else None
    headers = {"Content-Type": "application/json"} if data else {}
    req = urllib.request.Request(BASE_URL + path, data=data, headers=headers)
    with urllib.request.urlopen(req, timeout=timeout) as r:
        body = r.read()
    return json.loads(body) if body else {}


def free_vram():
    """Освободить видеопамять: на 24 ГБ две модели вместе не живут."""
    try:
        api("/free", {"unload_models": True, "free_memory": True}, timeout=120)
        print("VRAM освобождена")
    except Exception as e:  # не критично, просто продолжаем
        print("свободная память не подтверждена:", e)


def upload(path: Path) -> str:
    boundary = uuid.uuid4().hex
    body = (f"--{boundary}\r\nContent-Disposition: form-data; name=\"image\"; "
            f"filename=\"{path.name}\"\r\nContent-Type: image/png\r\n\r\n").encode()
    body += path.read_bytes() + b"\r\n"
    body += (f"--{boundary}\r\nContent-Disposition: form-data; name=\"overwrite\"\r\n\r\n"
             f"true\r\n--{boundary}--\r\n").encode()
    req = urllib.request.Request(
        BASE_URL + "/upload/image", data=body,
        headers={"Content-Type": f"multipart/form-data; boundary={boundary}"})
    with urllib.request.urlopen(req, timeout=120) as r:
        return json.loads(r.read())["name"]


def run_wf(wf, out: Path, timeout_s=600) -> None:
    try:
        pid = api("/prompt", {"prompt": wf, "client_id": "k2"})["prompt_id"]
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
                query = urllib.parse.urlencode({
                    "filename": img["filename"],
                    "subfolder": img.get("subfolder", ""),
                    "type": img.get("type", "output")})
                out.parent.mkdir(parents=True, exist_ok=True)
                out.write_bytes(urllib.request.urlopen(f"{BASE_URL}/view?{query}", timeout=120).read())
                print(f"готово: {out} ({round(time.time() - t0, 1)} с)")
                return
        time.sleep(2)
    raise SystemExit("таймаут генерации")


def mode_dist(seed: int, icon: Path, out: Path, steps: int = 4) -> None:
    icon_name = upload(icon)
    wf = {
        "1": {"class_type": "LoaderGGUF",
              "inputs": {"gguf_name": "flux-2-klein-9b-BF16.gguf"}},
        "2": {"class_type": "GPUCLIPLoaderGGUF",
              "inputs": {"clip_name": "flux2-klein-9b-uncensored-text-encoder-q8_0.gguf",
                         "type": "flux2", "device": "cuda:0"}},
        "3": {"class_type": "VAELoader", "inputs": {"vae_name": "flux2-vae.safetensors"}},
        "4": {"class_type": "LoadImage", "inputs": {"image": icon_name, "upload": "image"}},
        "5": {"class_type": "ImageScale",
              "inputs": {"image": ["4", 0], "upscale_method": "lanczos",
                         "width": 1024, "height": 1024, "crop": "disabled"}},
        "6": {"class_type": "VAEEncode", "inputs": {"pixels": ["5", 0], "vae": ["3", 0]}},
        "7": {"class_type": "CLIPTextEncode", "inputs": {"text": SPHERE_PROMPT, "clip": ["2", 0]}},
        "8": {"class_type": "ReferenceLatent", "inputs": {"conditioning": ["7", 0], "latent": ["6", 0]}},
        "9": {"class_type": "CLIPTextEncode", "inputs": {"text": "", "clip": ["2", 0]}},
        "10": {"class_type": "CFGGuider",
               "inputs": {"model": ["1", 0], "positive": ["8", 0], "negative": ["9", 0], "cfg": 1.0}},
        "11": {"class_type": "KSamplerSelect", "inputs": {"sampler_name": "euler"}},
        "12": {"class_type": "Flux2Scheduler",
               "inputs": {"steps": steps, "width": 1024, "height": 1024}},
        "13": {"class_type": "RandomNoise", "inputs": {"noise_seed": seed}},
        "14": {"class_type": "EmptyFlux2LatentImage",
               "inputs": {"width": 1024, "height": 1024, "batch_size": 1}},
        "15": {"class_type": "SamplerCustomAdvanced",
               "inputs": {"noise": ["13", 0], "guider": ["10", 0], "sampler": ["11", 0],
                          "sigmas": ["12", 0], "latent_image": ["14", 0]}},
        "16": {"class_type": "VAEDecode", "inputs": {"samples": ["15", 0], "vae": ["3", 0]}},
        "17": {"class_type": "SaveImage",
               "inputs": {"images": ["16", 0], "filename_prefix": "k2ops/orb"}},
    }
    run_wf(wf, out)


def mode_nobg(src: Path, out: Path, seed: int = 777001) -> None:
    name = upload(src)
    prompt = ("This is an RGBA format image with transparency. The same object centered exactly in the frame "
              "with equal empty margins, keeping its original shape, texture and lighting. "
              "The image has an alpha channel and a transparent background.")
    wf = {
        "1": {"class_type": "UNETLoader",
              "inputs": {"unet_name": "qwen_image_2.1_bf16.safetensors", "weight_dtype": "default"}},
        "2": {"class_type": "CLIPLoader",
              "inputs": {"clip_name": "qwen3vl_8b_bf16.safetensors", "type": "qwen_image", "device": "default"}},
        "3": {"class_type": "VAELoader", "inputs": {"vae_name": "qwen_image_2.1_vae_bf16.safetensors"}},
        "4": {"class_type": "LoadImage", "inputs": {"image": name, "upload": "image"}},
        "5": {"class_type": "QwenImage21Cache",
              "inputs": {"model": ["1", 0], "device": "auto", "dtype": "default"}},
        "6": {"class_type": "TextEncodeQwenImage21",
              "inputs": {"clip": ["2", 0], "prompt": prompt, "negative_prompt": "",
                         "resolution": 1024, "vae": ["3", 0], "images.image_1": ["4", 0]}},
        "7": {"class_type": "KSampler",
              "inputs": {"model": ["5", 0], "seed": seed, "steps": 25, "cfg": 1.0,
                         "sampler_name": "euler", "scheduler": "simple",
                         "positive": ["6", 0], "negative": ["6", 1],
                         "latent_image": ["6", 2], "denoise": 1.0}},
        "8": {"class_type": "VAEDecode", "inputs": {"samples": ["7", 0], "vae": ["3", 0]}},
        "9": {"class_type": "SaveImage", "inputs": {"images": ["8", 0], "filename_prefix": "k2ops/alpha"}},
    }
    run_wf(wf, out)


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--mode", choices=["dist", "nobg"], required=True)
    ap.add_argument("--seed", type=int, default=7101)
    ap.add_argument("--steps", type=int, default=4)
    ap.add_argument("--icon", default="site/brand/site-icon-512.png", help="референс формы для dist")
    ap.add_argument("--src", help="исходник для nobg")
    ap.add_argument("--out", required=True)
    ap.add_argument("--no-free", action="store_true", help="не выгружать модели перед запуском")
    args = ap.parse_args()

    if not args.no_free:
        free_vram()
    if args.mode == "dist":
        mode_dist(args.seed, Path(args.icon), Path(args.out), args.steps)
    else:
        if not args.src:
            raise SystemExit("для --mode nobg нужен --src")
        mode_nobg(Path(args.src), Path(args.out), args.seed)


if __name__ == "__main__":
    main()
