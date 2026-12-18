import os
from multiprocessing import Pool
import build, designs, templates, sheets
OUT = build.OUT + '/tests'
os.makedirs(OUT, exist_ok=True)
A = build.ASSETS
TI = [t['key'] for t in templates.T].index('ready_for_collection')

def logo(name):
    w, h = build.fit_logo(f'{A}/{name}.png')
    return dict(shop_logo_url=f'file://{A}/{name}.png', logo_width=w, logo_height=h)

LONG_CONTACT = dict(
    shop_address='Unit 14B, Riverside Business Park, Westgate Road, Burnley, Lancashire BB11 1AA, United Kingdom',
    shop_phones=[dict(label='Shop', number='01282 000 000', tel='+441282000000'),
                 dict(label='Mobile', number='07700 900 000', tel='+447700900000'),
                 dict(label='WhatsApp', number='07700 900 111', tel='+447700900111')],
    shop_email='customer.services.repairs@phoneandtabletrepaircentre-example.co.uk',
    shop_website='www.phoneandtabletrepaircentre-example.co.uk',
    footer_note='The Phone and Tablet Repair Centre Ltd. Company no. 00000000. VAT no. GB 000 0000 00.')
SCEN = [
    ('Wide logo (name hidden)', dict(**logo('logo-wide'), show_shop_name_with_logo=False, shop_name='FixZone Mobile')),
    ('Tall logo + long name', dict(**logo('logo-tall'), show_shop_name_with_logo=True, shop_name='Tech Rescue Phone and Laptop Repairs')),
    ('No logo, very long name', dict(shop_logo_url='', shop_name='The Phone and Tablet Repair Centre of Burnley and Pendle', shop_tagline='Phones, tablets, laptops and consoles fixed while you wait')),
    ('Long address, 3 phones', LONG_CONTACT),
]
COLOURS = [('Navy', '#0F3D6E'), ('Teal', '#0F766E'), ('Red', '#DC2626'), ('Orange', '#F97316'), ('Yellow', '#FACC15'), ('Black', '#111111')]

def jobs():
    j = []
    for di, d in enumerate(designs.DESIGNS):
        for si, (lab, ex) in enumerate(SCEN):
            j.append((di, TI, ex, f'{OUT}/{d.name.lower()}-swap-{si+1}.png'))
        for ci, (lab, hx) in enumerate(COLOURS):
            j.append((di, TI, build.brand_vars(hx), f'{OUT}/{d.name.lower()}-colour-{lab.lower()}.png'))
    return j

if __name__ == '__main__':
    with Pool(4) as p:
        for path, size in p.imap_unordered(build.job, jobs()):
            pass
    for d in designs.DESIGNS:
        n = d.name.lower()
        sheets.sheet([(lab, f'{OUT}/{n}-swap-{i+1}.png') for i, (lab, _) in enumerate(SCEN)], 4,
                     f'{d.name}: logo and contact swaps (Ready for collection)', f'{OUT}/sheet-{n}-logo-contact.png', tw=380, cap=2000)
        sheets.sheet([(f'{lab} {hx}', f'{OUT}/{n}-colour-{lab.lower()}.png') for lab, hx in COLOURS], 6,
                     f'{d.name}: colour option (Ready for collection)', f'{OUT}/sheet-{n}-colours.png', tw=320, cap=2000)
