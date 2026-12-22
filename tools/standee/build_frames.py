#!/usr/bin/env python3
"""Сборка кадров стендалки из нарисованных видов.

Исходники — пять обязательных PNG с прозрачным фоном и ногами у нижнего края:
`<pack>_01_front.png`, `<pack>_02_front34.png`, `<pack>_03_side.png`,
`<pack>_04_back34.png`, `<pack>_05_back.png` (алиас `02_front-left`).
Три дополнительных кадра (`06_front34Mirror`, `07_sideMirror`,
`08_back34Mirror`) нужны только для асимметричной экипировки: без них эти
секторы рисуются зеркалом базового кадра.

Скрипт нормализует масштаб по линии шеи, сажает ступни на общий якорь,
добавляет контур и складывает кадры в ассеты фронта.

    python3 tools/standee/build_frames.py \\
        --pack dragonborn \\
        --src var/standee-src/dragonborn \\
        --out draft-front_1.2ds/src/assets/standee/dragonborn

Почему шея, а не габарит: рога в разных видах торчат по-разному, и по габариту
тело прыгает на 5–6% при повороте. Шея — самая узкая строка между головой и
плечами, она есть на всех видах.
"""
from __future__ import annotations

import argparse
import json
import os
import sys

from PIL import Image, ImageFilter

VIEWS = [
    ('front', ['01_front']),
    ('front34', ['02_front34', '02_front-left']),
    ('side', ['03_side']),
    ('back34', ['04_back34']),
    ('back', ['05_back']),
]

MIRROR_VIEWS = [
    ('front34Mirror', ['06_front34Mirror']),
    ('sideMirror', ['07_sideMirror']),
    ('back34Mirror', ['08_back34Mirror']),
]

NECK_H = 144           # высота от шеи до ступней в файле (= 72 px на экране, 2x)
OUTLINE = 1            # px контура в файле (= 0.5 px на экране)
OUTLINE_RGBA = (26, 8, 12, 255)
CANVAS_W, CANVAS_H = 208, 200
ANCHOR = (104, 192)
ALPHA_T = 64


def alpha_mask(im: Image.Image) -> Image.Image:
    return im.split()[3].point(lambda v: 255 if v > ALPHA_T else 0)


def row_widths(im: Image.Image) -> list[int]:
    px = im.load()
    width, height = im.size
    return [sum(1 for x in range(width) if px[x, y][3] > ALPHA_T) for y in range(height)]


def neck_row(widths: list[int]) -> int:
    """Самый узкий ряд между головой и плечами."""
    low, high = int(len(widths) * 0.10), int(len(widths) * 0.50)
    band = widths[low:high]
    best = min(range(len(band)), key=lambda index: band[index])
    narrowest = band[best]
    same = [index for index, width in enumerate(band) if width <= narrowest + 1]

    return low + (same[0] + same[-1]) // 2


def feet_row(widths: list[int]) -> int:
    for y in range(len(widths) - 1, -1, -1):
        if widths[y] > 0:
            return y

    return len(widths) - 1


def feet_center(im: Image.Image, y_bottom: int, band: int = 14) -> float:
    px = im.load()
    xs = [
        x
        for y in range(max(0, y_bottom - band), y_bottom + 1)
        for x in range(im.width)
        if px[x, y][3] > ALPHA_T
    ]

    return (min(xs) + max(xs)) / 2.0


def find_source(src: str, pack: str, suffixes: list[str]) -> str | None:
    for suffix in suffixes:
        path = os.path.join(src, f'{pack}_{suffix}.png')
        if os.path.exists(path):
            return path

    return None


def prep(path: str) -> tuple[Image.Image, dict]:
    src_image = Image.open(path).convert('RGBA')
    box = alpha_mask(src_image).getbbox()
    if box is None:
        raise SystemExit(f'пустой кадр: {path}')
    src_image = src_image.crop(box)
    widths = row_widths(src_image)
    neck = neck_row(widths)
    feet = feet_row(widths)
    factor = NECK_H / max(1, feet - neck)

    width = max(1, round(src_image.width * factor))
    image = src_image.resize((width, round(src_image.height * factor)), Image.LANCZOS)

    ax = (feet_center(src_image, feet) - box[0]) * factor
    ay = (feet - box[1]) * factor

    alpha = image.split()[3]
    edge = Image.new('RGBA', image.size, OUTLINE_RGBA)
    edge.putalpha(alpha.filter(ImageFilter.MaxFilter(OUTLINE * 2 + 1)))
    frame = Image.new('RGBA', image.size, (0, 0, 0, 0))
    frame.alpha_composite(edge)
    frame.alpha_composite(image)

    canvas = Image.new('RGBA', (CANVAS_W, CANVAS_H), (0, 0, 0, 0))
    canvas.alpha_composite(frame, (round(ANCHOR[0] - ax), round(ANCHOR[1] - ay)))

    return canvas, {'neck': neck, 'feet': feet, 'scale': round(factor, 5)}


def main() -> int:
    parser = argparse.ArgumentParser(description='Сборка кадров стендалки')
    parser.add_argument('--pack', required=True, help='код набора, он же префикс файлов')
    parser.add_argument('--src', required=True, help='папка с исходными PNG')
    parser.add_argument('--out', required=True, help='папка ассетов фронта')
    args = parser.parse_args()

    os.makedirs(args.out, exist_ok=True)
    report: dict[str, dict] = {}
    required = {view for view, _ in VIEWS}
    for view, suffixes in VIEWS + MIRROR_VIEWS:
        path = find_source(args.src, args.pack, suffixes)
        if path is None:
            if view in required:
                print(f'нет исходника вида {view} ({suffixes})', file=sys.stderr)

                return 1
            print(f'нет опционального кадра {view}: сектор останется зеркальным', file=sys.stderr)
            continue
        frame, info = prep(path)
        frame.save(os.path.join(args.out, f'{args.pack}_{view}.png'))
        report[view] = {'source': os.path.basename(path), **info}
        print(f'{view}: {info}')

    with open(os.path.join(args.src, 'frames.json'), 'w', encoding='utf-8') as handle:
        json.dump(
            {
                'pack': args.pack,
                'neckHeight': NECK_H,
                'canvas': [CANVAS_W, CANVAS_H],
                'anchor': list(ANCHOR),
                'outline': OUTLINE,
                'views': report,
            },
            handle,
            ensure_ascii=False,
            indent=2,
        )
    print(f'готово: {args.out}')

    return 0


if __name__ == '__main__':
    raise SystemExit(main())
