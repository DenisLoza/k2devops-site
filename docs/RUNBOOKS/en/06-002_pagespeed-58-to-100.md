# 06-002 — PageSpeed 58 → 100: four culprits I hunted down one by one

**Status:** verified · **Time:** ~6 min

## What happened

I opened the site in PageSpeed Insights on a phone — **58 out of 100**. The report shows red: **LCP 13.9 s**. The text on screen was actually visible almost immediately — those 14 seconds are the estimate of the slow-connection simulator (Slow 4G): when the main block has "settled". But Google looks at exactly these numbers.

The site is light, there are almost no images — where from? There turned out to be four culprits, and each one showed up only after the previous one was removed: images, nginx, my own script and 186 KB of someone else's analytics.

## Severity

Medium. The site worked, the data was safe. But on a slow connection Google treated the page as heavy, and the speed scores (Core Web Vitals — the three metrics in the report) affect search ranking. The fixes live in our own files and are reversible.

## What you will need

- SSH access to the server (nginx + WordPress) and `curl`;
- PageSpeed Insights — opens in a browser, nothing to install;
- for images — `cwebp` or Python with Pillow;
- half an hour to an hour.

## Steps

**1. Ask the server what it actually sends.** Two commands show the essentials:

```bash
curl -sI https://k2ops.example/ | head -1
curl -sI -H 'Accept-Encoding: gzip' https://k2ops.example/wp-content/themes/k2ops/assets/k2-site.css | grep -i content-encoding
```

The first line says `HTTP/1.1` instead of `HTTP/2` — the server does not speak the new protocol. Nothing in the second command — styles go out uncompressed. I had both.

Heavy images show up in the report ("Improve image delivery") or via `curl`:

```bash
curl -s https://k2ops.example/ | grep -oE 'src="[^"]+\.(png|jpe?g|webp)"' | sort -u
```

I found an image of **1.85 MB** that takes 200 pixels on screen — and it was downloaded even on a phone where it is not shown at all. I converted it to WebP and resized it:

```bash
cwebp -q 82 -resize 400 400 main-hero-2048.png -o main-hero-400.webp
```

Result: 1.85 MB → **13 KB**, the Orby picture 261 KB → **15 KB**. Plus `loading="lazy"` on the one hidden on phones — now it is not downloaded there at all.

**2. Turn on compression and HTTP/2 in nginx.** Add the types for compression (if not there yet):

```nginx
gzip on;
gzip_types text/css application/javascript image/svg+xml application/json;
```

and `http2` to the 443 line in the site config:

```nginx
listen 443 ssl http2;
```

Check and apply:

```bash
sudo nginx -t && sudo systemctl reload nginx
```

Two pitfalls: `gzip on;` was already in the main config — the duplicate failed `nginx -t` (keep a copy of the config before editing); the line `listen 443 ssl; # managed by Certbot` would not take the replacement because of the trailing comment — put `http2` before the semicolon. After the fix: styles 66 → 16 KB, score **64**.

**3. Your own script can be slow too.** Another metric jumped — TBT (how long the page does not respond while its code is busy): 550 → **1,380 ms**. The report names the culprit in the "Reduce JavaScript execution time" audit — my own `k2.js`: on load it asked the browser for a point on an arc 13,500 times. I replaced the brute force with a formula — 0.6 ms instead of 184. TBT 50, score **89**.

How to look for it yourself: the same audit in the report, or DevTools → Performance — it shows the file and the time.

**4. The invisible culprit: 186 KB of analytics.** Eleven points left; the LCP breakdown says "3.1 s to the first byte", while the server answers in 0.3 s. The reason: for text, **everything** that finished downloading before it counts. On that list was `gtag/js` from the analytics plugin: **186 KB**, more than the whole rest of the site together. How to check your own site:

```bash
curl -s https://k2ops.example/ | grep -oE '<script[^>]+src="[^"]+"'
```

or the Network tab in DevTools, sorted by Size. What I did: left the analytics settings in `<head>`, and the `gtag/js` script itself now loads after the reader's first action or 3.5 s after the page loads:

```html
<script>
(function () {
  var loaded = false;
  function load() {
    if (loaded) return; loaded = true;
    var s = document.createElement('script'); s.async = true;
    s.src = 'https://www.googletagmanager.com/gtag/js?id=G-XXXXXXX';
    document.head.appendChild(s);
  }
  ['scroll','keydown','pointerdown','touchstart'].forEach(function (e) {
    window.addEventListener(e, load, { once: true, passive: true });
  });
  window.addEventListener('load', function () { setTimeout(load, 3500); });
})();
</script>
```

Check: in Network there are no requests to googletagmanager.com before a scroll, after it there is one, and the console is clean. Report: **100**.

## Result

| What I checked (phone) | Before | After |
|---|---|---|
| PageSpeed score | 58 | **100** |
| Main block ready (LCP) | 13.9 s | 1.7 s |
| First paint | 2.2 s | 1.1 s |
| Pauses caused by code (TBT) | 550 ms | 0 ms |
| Page weight | ~2.4 MB | **~150 KB** |

- Four checks worth doing on any site: HTTP/2, `content-encoding: gzip`, image sizes, the weight of third-party scripts.
- The main lesson: fix one thing and measure again — the culprit is new every time. And trust the report: the numbers tell you where to look.
