#!/usr/bin/env python3
"""Generate the Android launcher/adaptive/splash assets from the repo's PWA icons.

Kept in the repo so the icons stay traceable to public/icons/*.png rather than binary blobs
of unknown origin. Run from mobile/: python tools/generate-assets.py
"""

from __future__ import annotations

import sys
from pathlib import Path

from PIL import Image, ImageDraw

MOBILE = Path(__file__).resolve().parent.parent
REPO = MOBILE.parent
ICONS = REPO / "public" / "icons"
RES = MOBILE / "android" / "app" / "src" / "main" / "res"

DENSITIES = {
    "mdpi": 1.0,
    "hdpi": 1.5,
    "xhdpi": 2.0,
    "xxhdpi": 3.0,
    "xxxhdpi": 4.0,
}

SPLASH_BG = (247, 247, 248, 255)
ICON_BG = (37, 99, 235, 255)  # #2563eb, matches manifest theme_color and the icon blue


def load(name: str) -> Image.Image:
    return Image.open(ICONS / name).convert("RGBA")


def rounded_mask(size: int, radius_ratio: float = 0.22) -> Image.Image:
    mask = Image.new("L", (size, size), 0)
    draw = ImageDraw.Draw(mask)
    draw.rounded_rectangle((0, 0, size - 1, size - 1), radius=int(size * radius_ratio), fill=255)
    return mask


def circular_mask(size: int) -> Image.Image:
    mask = Image.new("L", (size, size), 0)
    draw = ImageDraw.Draw(mask)
    draw.ellipse((0, 0, size - 1, size - 1), fill=255)
    return mask


def glyph_foreground(source: Image.Image) -> Image.Image:
    """Extract the white glyph as a transparent-background image for the adaptive foreground."""
    src = source.convert("RGB")
    bg_r = ICON_BG[0]  # background red channel; the glyph is pure white
    out = Image.new("RGBA", src.size, (255, 255, 255, 0))
    src_px = src.load()
    out_px = out.load()
    for y in range(src.height):
        for x in range(src.width):
            r, g, b = src_px[x, y]
            # Whiteness relative to the blue background's red channel.
            alpha = (r - bg_r) / (255 - bg_r)
            alpha = max(0.0, min(1.0, alpha))
            if alpha > 0.02:
                out_px[x, y] = (255, 255, 255, int(alpha * 255))
    return out


def paste_rounded(base: Image.Image, icon: Image.Image, size: int, xy: tuple[int, int]) -> None:
    resized = icon.resize((size, size), Image.LANCZOS)
    base.paste(resized, xy, rounded_mask(size))


def main() -> int:
    icon_512 = load("icon-512.png")
    maskable_512 = load("icon-maskable-512.png")
    foreground = glyph_foreground(maskable_512)

    for density, scale in DENSITIES.items():
        folder = RES / f"mipmap-{density}"
        folder.mkdir(parents=True, exist_ok=True)

        legacy = int(round(48 * scale))
        icon_512.resize((legacy, legacy), Image.LANCZOS).save(folder / "ic_launcher.png")

        round_img = icon_512.resize((legacy, legacy), Image.LANCZOS)
        round_out = Image.new("RGBA", (legacy, legacy), (0, 0, 0, 0))
        round_out.paste(round_img, (0, 0), circular_mask(legacy))
        round_out.save(folder / "ic_launcher_round.png")

        fg_size = int(round(108 * scale))
        foreground.resize((fg_size, fg_size), Image.LANCZOS).save(
            folder / "ic_launcher_foreground.png"
        )

    # Legacy splash drawables (pre-Android 12 and the launch theme background).
    splash_sizes = {
        "mdpi": ((320, 480), (480, 320)),
        "hdpi": ((480, 800), (800, 480)),
        "xhdpi": ((800, 1280), (1280, 800)),
        "xxhdpi": ((1280, 1920), (1920, 1280)),
        "xxxhdpi": ((1920, 2560), (2560, 1920)),
    }
    for density, (port, land) in splash_sizes.items():
        for orientation, size in (("port", port), ("land", land)):
            folder = RES / f"drawable-{orientation}-{density}"
            folder.mkdir(parents=True, exist_ok=True)
            img = Image.new("RGBA", size, SPLASH_BG)
            icon_size = int(min(size) * 0.32)
            paste_rounded(
                img,
                icon_512,
                icon_size,
                ((size[0] - icon_size) // 2, (size[1] - icon_size) // 2),
            )
            img.save(folder / "splash.png")

    default = Image.new("RGBA", (1080, 1920), SPLASH_BG)
    icon_size = int(1080 * 0.32)
    paste_rounded(default, icon_512, icon_size, ((1080 - icon_size) // 2, (1920 - icon_size) // 2))
    default.save(RES / "drawable" / "splash.png")

    print("Generated launcher, adaptive foreground and splash assets.")
    return 0


if __name__ == "__main__":
    sys.exit(main())
