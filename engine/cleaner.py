"""
Logo finder and remover. Laravel runs this as:  python cleaner.py job.json

job.json
  {"mode": "auto",   "photos": [{"id": 1, "src": "...", "out": "...", "preview": "...", "before": "..."}]}
  {"mode": "manual", "photos": [... each with "boxes": [{"x":0.7,"y":0.9,"w":0.2,"h":0.05}], "whole": false]}

Prints one JSON object per line, so Laravel can update the page while it works.
Photo status: cleaned | check (a guess the visitor confirms) | none | refused | failed

How the search works: a studio stamps the same logo in the same place on every photo, while
everything else in the pictures changes. Taking the median of the edges across the folder cancels
the pictures and leaves the logo. The logo is then checked against each photo before touching it.
"""
import json
import os
import sys
import threading
import zlib
from concurrent.futures import ThreadPoolExecutor

import cv2
import numpy as np
from PIL import Image, ImageOps

HERE = os.path.dirname(os.path.abspath(__file__))
WORK = 1024            # long edge used while searching
MIN_PHOTOS = 4         # different photos needed before the folder search is trusted
MAX_SAMPLE = 40        # photos used to learn the logo
MAX_COVER = 0.22       # a mark covering more of the frame than this is a proof watermark
Image.MAX_IMAGE_PIXELS = 250_000_000
cv2.setNumThreads(max(1, (os.cpu_count() or 2)))


_out = threading.Lock()


def say(**kw):
    with _out:
        print(json.dumps(kw), flush=True)


# ---------------------------------------------------------------- reading and writing

def open_photo(path):
    im = Image.open(path)
    im.load()
    return im


def to_rgb(im):
    im = ImageOps.exif_transpose(im)
    alpha = im.getchannel("A") if im.mode in ("RGBA", "LA") else None
    return np.asarray(im.convert("RGB")).copy(), alpha


def read_small(path):
    """Quick low resolution read. Returns gray at WORK size and the full (w, h)."""
    im = Image.open(path)
    turn = im.getexif().get(274, 1) in (5, 6, 7, 8)
    w, h = im.size
    if turn:
        w, h = h, w
    if im.format == "JPEG":
        im.draft("RGB", (WORK, WORK))
    rgb, _ = to_rgb(im)
    k = WORK / max(w, h)
    size = (max(8, round(w * k)), max(8, round(h * k)))
    inter = cv2.INTER_AREA if rgb.shape[1] > size[0] else cv2.INTER_LINEAR
    return cv2.resize(rgb, size, interpolation=inter), (w, h)


def save_photo(rgb, alpha, src, out):
    """Same format, color profile and metadata as the original, orientation already applied."""
    im = Image.fromarray(rgb)
    if alpha is not None and src.format != "JPEG":
        im.putalpha(alpha)
    kw = {}
    if src.info.get("icc_profile"):
        kw["icc_profile"] = src.info["icc_profile"]
    exif = src.getexif()
    if len(exif):
        exif[274] = 1
        kw["exif"] = exif.tobytes()
    if src.format == "PNG":
        im.save(out, "PNG", **kw)
    elif src.format == "WEBP":
        im.save(out, "WEBP", quality=95, **kw)
    else:
        im.convert("RGB").save(out, "JPEG", quality=95, subsampling=0, **kw)


def save_preview(rgb, path, icc=None, edge=1400):
    h, w = rgb.shape[:2]
    k = min(1, edge / max(w, h))
    if k < 1:
        rgb = cv2.resize(rgb, (round(w * k), round(h * k)), interpolation=cv2.INTER_AREA)
    kw = {"icc_profile": icc} if icc else {}
    Image.fromarray(rgb).save(path, "JPEG", quality=86, **kw)


# ---------------------------------------------------------------- finding the logo

def grads(rgb):
    g = cv2.cvtColor(rgb, cv2.COLOR_RGB2GRAY).astype(np.float32)
    g = cv2.GaussianBlur(g, (0, 0), 0.8)
    return cv2.Sobel(g, cv2.CV_32F, 1, 0, scale=0.25), cv2.Sobel(g, cv2.CV_32F, 0, 1, scale=0.25)


class Shape:
    """Photos with the same proportions. Only a few dozen pictures are looked at, however long the list is."""

    def __init__(self, size):
        self.size, self.photos, self.sample, self.sigs = size, [], [], []

    def offer(self, p):
        """Use p to learn from, unless it nearly repeats one we have (burst shots, tripod shots).
        Those would make the scene look like a logo."""
        t = cv2.resize(cv2.cvtColor(read_at(p["src"], self.size), cv2.COLOR_RGB2GRAY), (24, 24), interpolation=cv2.INTER_AREA)
        t = t.astype(np.float32).ravel()
        t = (t - t.mean()) / (t.std() + 1e-3) / t.size ** 0.5
        if all(float(t @ s) < 0.86 for s in self.sigs):
            self.sample.append(p["src"])
            self.sigs.append(t)


def read_at(path, size):
    rgb, _ = read_small(path)
    return rgb if (rgb.shape[1], rgb.shape[0]) == size else cv2.resize(rgb, size, interpolation=cv2.INTER_AREA)


def small_size(path):
    """Searching size from the file header alone, without decoding the picture."""
    with Image.open(path) as im:
        w, h = im.size
        if im.getexif().get(274, 1) in (5, 6, 7, 8):
            w, h = h, w
    k = WORK / max(w, h)
    return max(8, round(w * k)), max(8, round(h * k))


def poisson(gx, gy):
    """Rebuild the logo's own brightness from its edges, with zero at the border."""
    h, w = gx.shape
    div = np.zeros((h, w), np.float32)
    div[:, 1:-1] += (gx[:, 2:] - gx[:, :-2]) / 2
    div[1:-1, :] += (gy[2:, :] - gy[:-2, :]) / 2
    odd = np.zeros((2 * h + 2, 2 * w + 2), np.float32)
    odd[1:h + 1, 1:w + 1] = div
    odd[1:h + 1, w + 2:] = -div[:, ::-1]
    odd[h + 2:, 1:w + 1] = -div[::-1, :]
    odd[h + 2:, w + 2:] = div[::-1, ::-1]
    F = np.fft.rfft2(odd)
    ky = 2 * np.cos(2 * np.pi * np.arange(odd.shape[0]) / odd.shape[0]) - 2
    kx = 2 * np.cos(2 * np.pi * np.arange(F.shape[1]) / odd.shape[1]) - 2
    d = ky[:, None] + kx[None, :]
    d[0, 0] = 1
    return np.fft.irfft2(F / d, s=odd.shape)[1:h + 1, 1:w + 1].astype(np.float32)


def ell(n):
    return cv2.getStructuringElement(cv2.MORPH_ELLIPSE, (n, n))


def learn(shape):
    """Find what repeats across photos of one shape. Returns (marks, refused)."""
    sample = shape.sample
    n = len(sample)
    if n < MIN_PHOTOS:
        return [], False
    W, H = shape.size
    GX = np.empty((n, H, W), np.float32)
    GY = np.empty((n, H, W), np.float32)
    for i, path in enumerate(sample):
        GX[i], GY[i] = grads(read_at(path, shape.size))
    mx = np.empty((H, W), np.float32)
    my = np.empty((H, W), np.float32)
    for y in range(0, H, 64):
        mx[y:y + 64] = np.median(GX[:, y:y + 64], axis=0)
        my[y:y + 64] = np.median(GY[:, y:y + 64], axis=0)
    mag = np.hypot(mx, my)
    # do the edges point the same way in most photos?
    ux = np.zeros((H, W), np.float32)
    uy = np.zeros((H, W), np.float32)
    for i in range(n):
        m = np.hypot(GX[i], GY[i]) + 1.0
        ux += GX[i] / m
        uy += GY[i] / m
    agree = np.hypot(ux, uy) / n
    del GX, GY
    floor = float(np.median(mag)) + 6 * float(np.median(np.abs(mag - np.median(mag))))
    hit = ((mag > max(floor, 1.6)) & (agree > max(0.42, 1.7 / n ** 0.5))).astype(np.uint8)
    e = max(3, round(0.006 * max(H, W)))           # frames and scan borders are not logos
    hit[:e] = hit[-e:] = 0
    hit[:, :e] = hit[:, -e:] = 0

    count, lab, st, _ = cv2.connectedComponentsWithStats(hit, connectivity=8)
    small = np.where(st[:, cv2.CC_STAT_AREA] < 6)[0]
    hit[np.isin(lab, small)] = 0
    blob = cv2.morphologyEx(hit, cv2.MORPH_CLOSE, ell(31))
    count, lab, st, _ = cv2.connectedComponentsWithStats(blob, connectivity=8)
    marks, cells = [], np.zeros((4, 4), bool)
    for i in range(1, count):
        x, y, w, h, _ = st[i]
        own = (lab == i) & (hit > 0)
        edge = int(own.sum())
        if edge < 60 or w < 14 or h < 8 or edge / (w * h) < 0.02:
            continue
        ys, xs = np.nonzero(own)
        cells[np.minimum(ys * 4 // H, 3), np.minimum(xs * 4 // W, 3)] = True
        p = 10
        x0, y0, x1, y1 = max(0, x - p), max(0, y - p), min(W, x + w + p), min(H, y + h + p)
        sl = np.s_[y0:y1, x0:x1]
        near = cv2.dilate(own[sl].astype(np.uint8), ell(5)).astype(np.float32)
        body = np.abs(poisson(mx[sl] * near, my[sl] * near))
        top = float(np.percentile(body[own[sl]], 90)) if edge else 0
        mask = ((body > 0.22 * top) | (own[sl])).astype(np.uint8)
        mask = cv2.morphologyEx(mask, cv2.MORPH_CLOSE, ell(3))
        mask = cv2.dilate(mask, ell(5))
        marks.append({"x": x0, "y": y0, "mask": mask * 255,
                      "t": np.dstack([mx[sl] * near, my[sl] * near]), "own": own[sl], "photos": n})
    cover = sum(m["mask"].astype(bool).sum() for m in marks) / (W * H)
    spread = sum((m["mask"].shape[0] - 20) * (m["mask"].shape[1] - 20) for m in marks) / (W * H)
    refused = cover > MAX_COVER or int(cells.sum()) >= 10 or (spread > 0.5 and int(cells.sum()) >= 8)
    return marks, refused


def present(mark, gx, gy):
    """Is this logo really on this photo, at this spot?"""
    x, y = mark["x"], mark["y"]
    h, w = mark["mask"].shape
    gx, gy = gx[y:y + h, x:x + w], gy[y:y + h, x:x + w]
    if gx.shape != (h, w):
        return 0.0
    o = mark["own"]
    a, b = gx[o], gy[o]
    s, t = mark["t"][..., 0][o], mark["t"][..., 1][o]
    # clip, so one strong edge of the scene cannot outvote the logo
    m = np.hypot(a, b) + 1e-3
    cap = np.minimum(m, 12) / m
    a, b = a * cap, b * cap
    return float((a * s + b * t).sum() / (np.sqrt((a * a + b * b).sum() * (s * s + t * t).sum()) + 1e-6))


def look_elsewhere(mark, gx, gy):
    """Same logo, other place or size: portrait shots in a landscape folder, crops, square edits."""
    H, W = gx.shape
    m = np.hypot(gx, gy) + 1e-3
    cap = np.minimum(m, 12) / m
    img = np.dstack([gx * cap, gy * cap])
    best = (0.0, None)
    for s in (0.5, 0.56, 0.6, 0.667, 0.72, 0.75, 0.8, 0.9, 1.0, 1.12, 1.25, 1.33, 1.5, 1.78):
        t = cv2.resize(mark["t"], None, fx=s, fy=s, interpolation=cv2.INTER_AREA if s < 1 else cv2.INTER_LINEAR)
        if t.shape[0] >= H or t.shape[1] >= W or min(t.shape[:2]) < 8:
            continue
        _, v, _, at = cv2.minMaxLoc(cv2.matchTemplate(img, t, cv2.TM_CCORR_NORMED))
        if v > best[0]:
            best = (v, (s, at))
    v, hit = best
    if v < 0.42:
        return None
    s, (x, y) = hit
    mask = cv2.resize(mark["mask"], None, fx=s, fy=s, interpolation=cv2.INTER_LINEAR)
    mask = cv2.dilate((mask > 60).astype(np.uint8) * 255, ell(5))
    return {"x": x, "y": y, "mask": mask}


# ---------------------------------------------------------------- single photos: look for lettering near the edges

_text = None
_once = threading.Lock()


def lettering(rgb):
    """Boxes (0..1) around text close to an edge. Only a suggestion, a sign in the scene looks the same."""
    global _text
    path = os.path.join(HERE, "models", "textdet.onnx")
    if not os.path.exists(path):
        return []
    with _once:
        if _text is None:
            import onnxruntime as ort
            _text = ort.InferenceSession(path, providers=["CPUExecutionProvider"])
    H, W = rgb.shape[:2]
    w, h = max(32, W // 32 * 32), max(32, H // 32 * 32)
    x = cv2.resize(rgb, (w, h)).astype(np.float32) / 255
    x = ((x - (0.485, 0.456, 0.406)) / (0.229, 0.224, 0.225)).transpose(2, 0, 1)[None].astype(np.float32)
    p = _text.run(None, {_text.get_inputs()[0].name: x})[0][0, 0]
    m = cv2.morphologyEx((p > 0.3).astype(np.uint8), cv2.MORPH_CLOSE, np.ones((9, 25), np.uint8))
    n, lab, st, _ = cv2.connectedComponentsWithStats(m)
    out = []
    for i in range(1, n):
        bx, by, bw, bh, area = st[i]
        if area < 60 or p[lab == i].max() < 0.6:
            continue
        g = bh * 0.7 + 4
        x0, y0, x1, y1 = max(0, bx - g), max(0, by - g), min(w, bx + bw + g), min(h, by + bh + g)
        cx, cy = (x0 + x1) / 2 / w, (y0 + y1) / 2 / h
        if min(cx, 1 - cx) > 0.2 and min(cy, 1 - cy) > 0.16:
            continue
        out.append((area, {"x": x0 / w, "y": y0 / h, "w": (x1 - x0) / w, "h": (y1 - y0) / h}))
    out.sort(key=lambda v: -v[0])
    return [{k: round(float(v), 4) for k, v in b.items()} for _, b in out[:3]]


def strokes(rgb, whole):
    """Inside a box the visitor drew, pick out the logo itself. Falls back to the whole box."""
    h, w = rgb.shape[:2]
    full = np.full((h, w), 255, np.uint8)
    if whole or min(h, w) < 8:
        return full
    g = cv2.cvtColor(rgb, cv2.COLOR_RGB2GRAY)
    k = max(5, int(min(h, w) * 0.45)) | 1
    # printed lettering has crisp edges all the way round, petals and highlights do not
    crisp = np.hypot(cv2.Sobel(g, cv2.CV_32F, 1, 0), cv2.Sobel(g, cv2.CV_32F, 0, 1))
    crisp = cv2.dilate(crisp, ell(3))
    rim = lambda v: (v > 0) & (cv2.erode(v, ell(3), borderValue=255) == 0)
    best = None
    for op in (cv2.MORPH_TOPHAT, cv2.MORPH_BLACKHAT):
        d = cv2.morphologyEx(g, op, ell(min(k, 151)))
        t, m = cv2.threshold(d, 0, 255, cv2.THRESH_BINARY + cv2.THRESH_OTSU)
        if t < 10 or not rim(m).any():
            continue
        _, m = cv2.threshold(d, t * 0.75, 255, cv2.THRESH_BINARY)
        edge = float(np.median(crisp[rim(m)]))
        score = edge / (0.15 + float((m > 0).mean()))
        if best is None or score > best[0]:
            best = (score, m, edge)
    if best is None:
        return full
    m, edge = best[1], best[2]
    n, parts, st, _ = cv2.connectedComponentsWithStats(m)
    line = rim(m)
    for i in range(1, n):
        own = line & (parts == i)
        if own.any() and float(np.median(crisp[own])) < 0.35 * edge:
            m[parts == i] = 0
    share = (m > 0).mean()
    if not 0.02 < share < 0.5:
        return full
    # solid parts of an emblem have the lettering's color, so grow into neighbors that match it
    lab = cv2.cvtColor(rgb, cv2.COLOR_RGB2LAB).astype(np.float32)
    ink = np.median(lab[cv2.erode(m, ell(3)) > 0] if (cv2.erode(m, ell(3)) > 0).sum() > 30 else lab[m > 0], axis=0)
    same = (np.linalg.norm(lab - ink, axis=2) < 34).astype(np.uint8)
    n, parts, st, _ = cv2.connectedComponentsWithStats(same)
    for i in np.unique(parts[(m > 0) & (same > 0)]):
        if i and st[i, cv2.CC_STAT_AREA] < 0.2 * h * w:
            m[parts == i] = 255
    # and the photo seen through a ring is repainted with it, or the ring's halo stays
    shapes, _ = cv2.findContours(cv2.morphologyEx(m, cv2.MORPH_CLOSE, ell(5)), cv2.RETR_EXTERNAL, cv2.CHAIN_APPROX_SIMPLE)
    for c in shapes:
        if cv2.contourArea(c) < 0.12 * h * w:
            cv2.drawContours(m, [c], -1, 255, -1)
    if (m > 0).mean() > 0.6:
        return full
    r = max(5, int(min(h, w) * 0.075)) | 1
    return cv2.dilate(m, ell(r))


# ---------------------------------------------------------------- painting the hole

_net = None


def net():
    global _net
    if _net is None:
        _net = False
        for name in ("lama.onnx", "migan.onnx"):
            path = os.path.join(HERE, "models", name)
            if os.path.exists(path):
                import onnxruntime as ort
                _net = (name[:-5], ort.InferenceSession(path, providers=["CPUExecutionProvider"]))
                break
    return _net


def paint512(img, mask):
    kind, s = net()
    if kind == "lama":
        a = img.astype(np.float32).transpose(2, 0, 1)[None] / 255
        b = (mask > 0).astype(np.float32)[None, None]
        o = s.run(None, {"image": a, "mask": b})[0][0].transpose(1, 2, 0)
        return np.clip(o * (255 if o.max() <= 2 else 1), 0, 255).astype(np.uint8)
    a = img.transpose(2, 0, 1)[None]
    b = np.where(mask > 0, 0, 255).astype(np.uint8)[None, None]
    return s.run(None, {"image": a, "mask": b})[0][0].transpose(1, 2, 0)


def windows(mask):
    """Squares that cover the mask, small enough to keep detail in large photos."""
    H, W = mask.shape
    gap = max(9, int(0.035 * max(H, W))) | 1
    k = min(1.0, 1024 / max(H, W))
    sm = cv2.resize(mask, None, fx=k, fy=k, interpolation=cv2.INTER_AREA) > 0
    sm = cv2.morphologyEx(sm.astype(np.uint8), cv2.MORPH_CLOSE, ell(max(3, int(gap * k)) | 1))
    n, _, st, _ = cv2.connectedComponentsWithStats(sm)
    for i in range(1, n):
        x, y, w, h = (st[i][:4] / k).astype(int)
        w, h = w + int(2 / k), h + int(2 / k)
        side = int(np.clip(max(min(w, h) * 3, max(w, h) * 1.35), 384, max(1024, min(w, h) * 3)))
        side = min(side, H, W) if min(H, W) >= 256 else max(H, W)
        step = max(1, int(side * 0.7))
        room = int(side * 0.15)
        xs = range(x - room, max(x - room + 1, x + w - side + room + step), step) if w + 2 * room > side else [x + w // 2 - side // 2]
        ys = range(y - room, max(y - room + 1, y + h - side + room + step), step) if h + 2 * room > side else [y + h // 2 - side // 2]
        for yy in ys:
            for xx in xs:
                yield int(np.clip(xx, 0, max(0, W - side))), int(np.clip(yy, 0, max(0, H - side))), side


def keep_colors(o, img, hole, side):
    """The network now and then invents a vivid blot. Refuse colors that do not occur next to the hole."""
    ring = (cv2.dilate(hole.astype(np.uint8), ell(max(15, side // 12) | 1)) > 0) & ~hole
    if ring.sum() < 200 or not hole.any():
        return o
    # the logo's own soft edge is not a sample of the photo
    safe = ring & (cv2.dilate(hole.astype(np.uint8), ell(5)) == 0)
    ring = safe if safe.sum() > 200 else ring
    a = cv2.cvtColor(o, cv2.COLOR_RGB2LAB).astype(np.int16)
    r = cv2.cvtColor(img, cv2.COLOR_RGB2LAB)[ring]
    bad = np.zeros(hole.shape, bool)
    for c in (1, 2):
        lo, hi = np.percentile(r[:, c], (0.5, 99.5))
        bad |= (a[..., c] < lo - 6) | (a[..., c] > hi + 6)
    bad &= hole
    if not bad.any():
        return o
    bad = (cv2.dilate(bad.astype(np.uint8), ell(max(5, side // 60) | 1)) > 0) & hole
    return cv2.inpaint(o, bad.astype(np.uint8) * 255, 5, cv2.INPAINT_TELEA)


def fill(rgb, mask):
    """Replace masked pixels in place. Pixels outside the mask are not changed."""
    if not mask.any():
        return
    if not net():
        ys, xs = np.nonzero(mask)
        p = 40
        sl = np.s_[max(0, ys.min() - p):ys.max() + p, max(0, xs.min() - p):xs.max() + p]
        rgb[sl] = cv2.inpaint(rgb[sl], mask[sl], 5, cv2.INPAINT_TELEA)
        return
    left = mask.copy()
    for x, y, side in windows(mask):
        sl = np.s_[y:y + side, x:x + side]
        m = left[sl]
        if not m.any():
            continue
        h, w = m.shape
        img = rgb[sl]
        a = cv2.resize(img, (512, 512), interpolation=cv2.INTER_AREA if side > 512 else cv2.INTER_CUBIC)
        b = cv2.resize(m, (512, 512), interpolation=cv2.INTER_LINEAR)
        o = cv2.resize(paint512(a, (b > 0).astype(np.uint8) * 255), (w, h), interpolation=cv2.INTER_CUBIC)
        # leave the part of the hole at a cut window edge for the next window
        done = m > 0
        r = int(side * 0.06)
        H, W = mask.shape
        if x > 0: done[:, :r] = False
        if y > 0: done[:r] = False
        if x + side < W: done[:, -r:] = False
        if y + side < H: done[-r:] = False
        o = keep_colors(o, img, m > 0, side)
        # match the grain around the hole, so the patch does not look smoother than the photo
        ring = (cv2.dilate(m, ell(max(9, side // 40) | 1)) > 0) & (mask[sl] == 0)
        if ring.sum() > 200:
            hi = lambda v: v.astype(np.float32) - cv2.GaussianBlur(v, (0, 0), 1.2)
            want = np.median(np.abs(hi(img)[ring])) * 1.48
            have = np.median(np.abs(hi(o)[done])) * 1.48 if done.any() else want
            miss = float(np.sqrt(max(0.0, want ** 2 - have ** 2)))
            if 0.4 < miss:
                grain = np.random.default_rng(1).normal(0, min(miss, 6), (h, w, 1))
                o = np.clip(o + grain, 0, 255).astype(np.uint8)
        soft = cv2.GaussianBlur(done.astype(np.float32), (0, 0), max(0.8, side / 700))
        soft = np.where(done, np.maximum(soft, 0.0) ** 0.5, 0)[..., None]
        rgb[sl] = np.where(done[..., None], img * (1 - soft) + o * soft, img).round().astype(np.uint8)
        # the hole's rim keeps a trace of the logo unless it is fully replaced, so only feather the last pixel
        core = cv2.erode(done.astype(np.uint8), ell(3)) > 0
        rgb[sl][core] = o[core]
        m[done] = 0
    if left.any():
        ys, xs = np.nonzero(left)
        p = 40
        sl = np.s_[max(0, ys.min() - p):ys.max() + p, max(0, xs.min() - p):xs.max() + p]
        rgb[sl] = cv2.inpaint(rgb[sl], left[sl], 5, cv2.INPAINT_TELEA)


# ---------------------------------------------------------------- jobs

def finish(p, small_mask=None, boxes=None, whole=False):
    src = open_photo(p["src"])
    rgb, alpha = to_rgb(src)
    H, W = rgb.shape[:2]
    icc = src.info.get("icc_profile")
    if p.get("before") and not os.path.exists(p["before"]):
        save_preview(rgb, p["before"], icc)
    mask = np.zeros((H, W), np.uint8)
    if small_mask is not None:
        big = cv2.resize(small_mask, (W, H), interpolation=cv2.INTER_LINEAR)
        mask = np.where(big > 90, 255, 0).astype(np.uint8)
    for b in boxes or []:
        x0, y0 = int(max(0, b["x"]) * W), int(max(0, b["y"]) * H)
        x1, y1 = int(min(1, b["x"] + b["w"]) * W), int(min(1, b["y"] + b["h"]) * H)
        if x1 > x0 and y1 > y0:
            mask[y0:y1, x0:x1] |= strokes(rgb[y0:y1, x0:x1], whole)
    fill(rgb, mask)
    save_photo(rgb, alpha, src, p["out"])
    save_preview(rgb, p["preview"], icc)
    if p.get("thumb"):
        save_preview(rgb, p["thumb"], icc, 480)


def before_only(p):
    src = open_photo(p["src"])
    rgb, _ = to_rgb(src)
    save_preview(rgb, p["before"], src.info.get("icc_profile"))
    if p.get("thumb"):
        save_preview(rgb, p["thumb"], src.info.get("icc_profile"), 480)


def boxes_of(marks, W, H):
    return [{"x": round(m["x"] / W, 4), "y": round(m["y"] / H, 4),
             "w": round(m["mask"].shape[1] / W, 4), "h": round(m["mask"].shape[0] / H, 4)} for m in marks]


def result(p):
    """Checksum and size of the finished file, so the ZIP can be streamed later without reading it twice."""
    crc = 0
    with open(p["out"], "rb") as f:
        while block := f.read(1 << 20):
            crc = zlib.crc32(block, crc)
    return {"crc": f"{crc:08x}", "bytes": os.path.getsize(p["out"])}


def each(photos, work):
    """Run work(photo) on several photos at once and report progress."""
    net()
    done, total = 0, len(photos)
    busy = max(1, min(4, (os.cpu_count() or 2) // 2))
    with ThreadPoolExecutor(busy) as pool:
        for a in range(0, total, busy * 4):
            for _ in pool.map(work, photos[a:a + busy * 4]):
                done += 1
                say(type="step", step="removing", done=done, total=total)


def auto(photos):
    todo = [p for p in photos if not p.get("skip")]
    shapes = {}
    for i, p in enumerate(photos):
        try:
            w, h = small_size(p["src"])
            key = next((k for k in shapes if abs(k[0] - w) <= 4 and abs(k[1] - h) <= 4), (w, h))
            s = shapes.setdefault(key, Shape(key))
            if len(s.sample) < MAX_SAMPLE:
                s.offer(p)
            p["shape"] = key
            if not p.get("skip"):
                s.photos.append(p)
        except Exception as e:
            if not p.get("skip"):
                say(type="photo", id=p["id"], status="failed", note="This file could not be read as a photo.", error=str(e)[:200])
        if i % 10 == 9 or i + 1 == len(photos):
            say(type="step", step="reading", done=i + 1, total=len(photos))
    say(type="step", step="searching", done=0, total=len(todo))

    learned, refused = {}, set()
    for key, s in shapes.items():
        learned[key], no = learn(s)
        if no:
            refused.add(key)
    every = [m for k, ms in learned.items() if k not in refused for m in ms]
    # a crop or a portrait shot from a folder of proofs is still a proof
    if refused and not every:
        refused = set(shapes)

    def work(p):
        key = p["shape"]
        W, H = key
        try:
            if key in refused:
                before_only(p)
                say(type="photo", id=p["id"], status="refused",
                    note="The mark covers most of the photo. That is how unpaid proofs and stock photos are marked, so it was left alone.")
                return
            rgb = read_at(p["src"], key)
            gx, gy = grads(rgb)
            found = [m for m in learned[key] if present(m, gx, gy) > 0.3]
            if not found:
                found = [hit for m in every if (hit := look_elsewhere(m, gx, gy))]
            if found:
                small = np.zeros((H, W), np.uint8)
                for m in found:
                    h, w = m["mask"].shape
                    h, w = min(h, H - m["y"]), min(w, W - m["x"])
                    small[m["y"]:m["y"] + h, m["x"]:m["x"] + w] |= m["mask"][:h, :w]
                finish(p, small_mask=small)
                say(type="photo", id=p["id"], status="cleaned", boxes=boxes_of(found, W, H), **result(p))
                return
            before_only(p)
            guess = lettering(rgb)
            say(type="photo", id=p["id"], **({"status": "check", "boxes": guess} if guess else {"status": "none"}))
        except Exception as e:
            say(type="photo", id=p["id"], status="failed", note="This photo could not be processed.", error=str(e)[:200])

    each([p for s in shapes.values() for p in s.photos], work)


def manual(photos):
    def work(p):
        try:
            if sum(b["w"] * b["h"] for b in p["boxes"]) > MAX_COVER:
                say(type="photo", id=p["id"], status="refused", note="The marked area is too large to repaint convincingly.")
                return
            finish(p, boxes=p["boxes"], whole=p.get("whole", False))
            say(type="photo", id=p["id"], status="cleaned", boxes=p["boxes"], **result(p))
        except Exception as e:
            say(type="photo", id=p["id"], status="failed", note="This photo could not be processed.", error=str(e)[:200])

    each(photos, work)


if __name__ == "__main__":
    if sys.argv[1:] == ["--check"]:
        say(type="check", python=sys.version.split()[0], opencv=cv2.__version__, model=(net() or ("none",))[0])
        sys.exit()
    with open(sys.argv[1], encoding="utf-8") as f:
        job = json.load(f)
    (manual if job["mode"] == "manual" else auto)(job["photos"])
    say(type="done")
