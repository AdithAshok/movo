"""Generate the MOVO "Route M" brand kit from one geometry definition.

Run:  python brand/build.py      (needs Pillow + Microsoft Edge for the PNG/ICO raster step)
Outputs SVGs into brand/, rasters into brand/png/, and web icons into backend/public/.
Concept and colours: docs/analysis.md section 12.
"""
import shutil
import struct
import subprocess
import sys
import tempfile
from pathlib import Path

from PIL import Image

BRAND = Path(__file__).resolve().parent
PUBLIC = BRAND.parent / "backend" / "public"
EDGE = r"C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe"

MIDNIGHT, INK_DARK = "#0B1230", "#E7EAF0"
TEAL, TEAL_DARK = "#0D9488", "#2DD4BF"

# --- geometry (24-unit grid) -------------------------------------------------
# One continuous route drawn as an M: start node (filled) bottom-left, end node (ring) bottom-right.
ROUTE = "M4 18.5V4.5L12 12.5L20 4.5V15.5"   # ends where the ring's inner edge begins
START = (4, 18.5, 3)                         # cx, cy, r
RING = (20, 18.5, 2.25, 1.5)                 # cx, cy, r, stroke


def mark(ink, node, stroke=3, ring=True):
    sx, sy, sr = START
    rx, ry, rr, rw = RING
    route = ROUTE if ring else "M4 18.5V4.5L12 12.5L20 4.5V18.5"
    parts = [f'<path d="{route}" fill="none" stroke="{ink}" stroke-width="{stroke}" '
             f'stroke-linecap="round" stroke-linejoin="round"/>',
             f'<circle cx="{sx}" cy="{sy}" r="{sr}" fill="{node}"/>']
    if ring:
        parts.append(f'<circle cx="{rx}" cy="{ry}" r="{rr}" fill="none" stroke="{node}" stroke-width="{rw}"/>')
    return "".join(parts)


def wordmark(ink):
    # Monoline letters on the same 14-unit cap height as the mark (y 4.5..18.5), stroke 2.5.
    s = f'fill="none" stroke="{ink}" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"'
    return (f'<path d="M32.25 18.5V4.5L39.25 11.5L46.25 4.5V18.5" {s}/>'
            f'<circle cx="59.25" cy="11.5" r="7" {s}/>'
            f'<path d="M72.25 4.5L78.75 18.5L85.25 4.5" {s}/>'
            f'<circle cx="98.25" cy="11.5" r="7" {s}/>')


def svg(view_box, body, title="MOVO", size=None):
    dims = f' width="{size[0]}" height="{size[1]}"' if size else ""
    return (f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="{view_box}"{dims} role="img" aria-label="{title}">'
            f'<title>{title}</title>{body}</svg>\n')


def tile(size, inner, radius_ratio=0.22):
    """Midnight rounded-square app tile with the mark centred in ~62% of it."""
    r = size * radius_ratio
    scale = size * 0.62 / 24
    off = (size - 24 * scale) / 2
    return (f'<rect width="{size}" height="{size}" rx="{r:.2f}" fill="{MIDNIGHT}"/>'
            f'<g transform="translate({off:.2f} {off:.2f}) scale({scale:.4f})">{inner}</g>')


def build_svgs():
    files = {
        # icon-only
        "movo-mark.svg": svg("0 0 24 24", mark(MIDNIGHT, TEAL)),
        "movo-mark-dark.svg": svg("0 0 24 24", mark(INK_DARK, TEAL_DARK)),
        "movo-mark-mono.svg": svg("0 0 24 24", mark("currentColor", "currentColor")),
        # horizontal (icon + wordmark)
        "movo-logo-horizontal.svg": svg("0 0 108 24", mark(MIDNIGHT, TEAL) + wordmark(MIDNIGHT)),
        "movo-logo-horizontal-dark.svg": svg("0 0 108 24", mark(INK_DARK, TEAL_DARK) + wordmark(INK_DARK)),
        "movo-logo-horizontal-mono.svg": svg("0 0 108 24", mark("currentColor", "currentColor") + wordmark("currentColor")),
        # primary (stacked)
        "movo-logo-primary.svg": svg("0 0 80 90", f'<g transform="translate(10 0) scale(2.5)">{mark(MIDNIGHT, TEAL)}</g>'
                                     f'<g transform="translate(-29.5 66)">{wordmark(MIDNIGHT)}</g>'),
        "movo-logo-primary-dark.svg": svg("0 0 80 90", f'<g transform="translate(10 0) scale(2.5)">{mark(INK_DARK, TEAL_DARK)}</g>'
                                          f'<g transform="translate(-29.5 66)">{wordmark(INK_DARK)}</g>'),
        # app icon + favicon (small sizes: heavier stroke, no ring)
        "movo-app-icon.svg": svg("0 0 512 512", tile(512, mark("#FFFFFF", TEAL_DARK)), size=(512, 512)),
        "favicon.svg": svg("0 0 512 512", tile(512, mark("#FFFFFF", TEAL_DARK, stroke=4, ring=False)), size=(512, 512)),
        # Android adaptive icon layers (108dp canvas, content inside the 66dp safe circle)
        "android/ic_launcher_foreground.svg": svg("0 0 108 108", f'<g transform="translate(30 30) scale(2)">{mark("#FFFFFF", TEAL_DARK)}</g>'),
        "android/ic_launcher_background.svg": svg("0 0 108 108", f'<rect width="108" height="108" fill="{MIDNIGHT}"/>'),
        "android/ic_launcher_monochrome.svg": svg("0 0 108 108", f'<g transform="translate(30 30) scale(2)">{mark("#FFFFFF", "#FFFFFF")}</g>'),
    }
    for name, content in files.items():
        path = BRAND / name
        path.parent.mkdir(parents=True, exist_ok=True)
        path.write_text(content, encoding="utf-8")
    return files


def render(svg_path: Path, out: Path, size: int):
    """Rasterise an SVG with headless Edge (transparent background)."""
    with tempfile.TemporaryDirectory() as tmp:
        subprocess.run([EDGE, "--headless=new", "--disable-gpu", "--hide-scrollbars",
                        "--default-background-color=00000000", f"--user-data-dir={tmp}",
                        f"--window-size={size},{size}", f"--screenshot={out}", svg_path.as_uri()],
                       check=True, capture_output=True, timeout=60)


def ico(pngs, out: Path):
    """ICO container holding PNG images (supported by all current browsers)."""
    data = [p.read_bytes() for p in pngs]
    sizes = [Image.open(p).size[0] for p in pngs]
    header = struct.pack("<HHH", 0, 1, len(data))
    offset = 6 + 16 * len(data)
    entries = b""
    for size, blob in zip(sizes, data):
        entries += struct.pack("<BBBBHHII", size % 256, size % 256, 0, 0, 1, 32, len(blob), offset)
        offset += len(blob)
    out.write_bytes(header + entries + b"".join(data))


def build_rasters():
    png = BRAND / "png"
    png.mkdir(exist_ok=True)
    big_icon, big_fav = png / "app-icon-512.png", png / "favicon-512.png"
    render(BRAND / "movo-app-icon.svg", big_icon, 512)
    render(BRAND / "favicon.svg", big_fav, 512)
    for size in (192, 180):
        Image.open(big_icon).resize((size, size), Image.LANCZOS).save(png / f"app-icon-{size}.png")
    for size in (32, 16):
        Image.open(big_fav).resize((size, size), Image.LANCZOS).save(png / f"favicon-{size}.png")
    ico([png / "favicon-16.png", png / "favicon-32.png"], png / "favicon.ico")

    shutil.copy(BRAND / "favicon.svg", PUBLIC / "favicon.svg")
    shutil.copy(png / "favicon.ico", PUBLIC / "favicon.ico")
    shutil.copy(png / "app-icon-180.png", PUBLIC / "apple-touch-icon.png")


if __name__ == "__main__":
    build_svgs()
    if "--svg-only" not in sys.argv:
        build_rasters()
    print("brand kit written to", BRAND)
