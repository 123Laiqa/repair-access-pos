import os, sys
from PIL import Image, ImageDraw, ImageFont
import designs, templates
OUT = os.environ.get('EMAIL_DESIGN_OUT', os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
F = ImageFont.truetype('/usr/share/fonts/opentype/inter/Inter-SemiBold.otf', 20)
FT = ImageFont.truetype('/usr/share/fonts/opentype/inter/Inter-Bold.otf', 44)

def sheet(cells, cols, title, path, tw=320, cap=760):
    """cells: list of (label, png_path)."""
    thumbs = []
    for label, p in cells:
        im = Image.open(p).convert('RGB')
        s = tw / im.width
        im = im.resize((tw, round(im.height * s)), Image.LANCZOS)
        if im.height > cap:
            im = im.crop((0, 0, tw, cap))
            d = ImageDraw.Draw(im)
            for i in range(40):  # fade to show it continues
                a = i / 40
                d.line([(0, cap - 40 + i), (tw, cap - 40 + i)], fill=tuple(int(255 * a + c * (1 - a)) for c in (230, 230, 230)))
        thumbs.append((label, im))
    gap, lab = 28, 44
    rows = [thumbs[i:i + cols] for i in range(0, len(thumbs), cols)]
    rh = [max(t[1].height for t in r) + lab for r in rows]
    W = cols * tw + (cols + 1) * gap
    H = 110 + sum(rh) + gap * (len(rows) + 1)
    sh = Image.new('RGB', (W, H), (255, 255, 255))
    d = ImageDraw.Draw(sh)
    d.text((gap, 34), title, font=FT, fill=(17, 24, 39))
    y = 110 + gap
    for r, h in zip(rows, rh):
        x = gap
        for label, im in r:
            while d.textlength(label, font=F) > tw and len(label) > 4:
                label = label[:-2].rstrip() + '…' if not label.endswith('…') else label[:-2].rstrip() + '…'
            d.text((x, y), label, font=F, fill=(55, 65, 81))
            sh.paste(im, (x, y + lab))
            d.rectangle((x - 1, y + lab - 1, x + im.width, y + lab + im.height), outline=(209, 213, 219))
            x += tw + gap
        y += h + gap
    sh.save(path, optimize=True)
    print(path, sh.size)

if __name__ == '__main__':
    for d in designs.DESIGNS:
        n = d.name.lower()
        cells = [(f'{i}. {t["name"]}', f'{OUT}/{n}/{t["key"]}.png') for i, t in enumerate(templates.T, 1)]
        sheet(cells, 6, f'{d.name} design: all 30 Repair Access POS emails', f'{OUT}/contact-sheet-{n}.png')
