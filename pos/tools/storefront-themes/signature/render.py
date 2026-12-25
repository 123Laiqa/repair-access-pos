"""Rebuilds every picture used by the signature designs: python3 render.py [set ...]   (needs: pip install bpy pillow)"""
import sys, os
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from studio import *
from PIL import Image
ROOT = os.path.abspath(os.path.join(os.path.dirname(os.path.abspath(__file__)), '../../../resources/storefront-themes'))
TMP = os.environ.get('RENDER_TMP', '/tmp/signature-renders')
R = math.radians

def save(theme, name, width, crop=True, q=82):
    im = Image.open(f'{TMP}/{theme}-{name}.png')
    if crop: im = im.crop(im.getchannel('A').point(lambda a: 255 if a > 6 else 0).getbbox())
    if im.width > width: im = im.resize((width, round(im.height*width/im.width)), Image.LANCZOS)
    d = f'{ROOT}/{theme}/1.0.0/images'; os.makedirs(d, exist_ok=True)
    im.save(f'{d}/{name}.webp', quality=q, method=6); print(theme, name, im.size, os.path.getsize(f'{d}/{name}.webp')//1024, 'KB', flush=True)

def out(theme, name): return f'{TMP}/{theme}-{name}.png'

def lathe(profile, m, seg=160):
    vs, fs, n = [], [], len(profile)
    for i in range(seg):
        a = 2*math.pi*i/seg; vs += [(r*math.cos(a), r*math.sin(a), z) for r, z in profile]
    for i in range(seg):
        for j in range(n-1): fs.append((i*n+j, ((i+1) % seg)*n+j, ((i+1) % seg)*n+j+1, i*n+j+1))
    me = bpy.data.meshes.new('l'); me.from_pydata(vs, [], fs); me.update(); o = bpy.data.objects.new('l', me); bpy.context.collection.objects.link(o)
    return put(o, m)

# ---------- objects, each about 3 units tall, facing the camera at -y ----------
def case(c, lining, parent=None):
    p = empty(); p.parent = parent; m = mat('case', c, .55, 0, .15); l = mat('lin', lining, .8)
    slab(1.7, 3.3, .1, .36, (0, 0, 0), m, p, .04, holes=[(-.2, 1.2, 1.0, .5, .24)])
    slab(1.7, 3.3, .34, .36, (0, 0, .16), m, p, .045, holes=[(0, 0, 1.5, 3.1, .27)])
    slab(1.48, 3.08, .02, .26, (0, 0, .062), l, p, .005, holes=[(-.2, 1.2, 1.0, .5, .24)])
    torus(.5, .035, (0, -.35, -.06), mat('ring', lining, .5), p); return p

def make(kind, c1, c2, dark='#17181c', wall=None):
    g = empty('g'); a, b = mat('a', c1, .38, 0, .35), mat('b', c2, .4, 0, .3); k = mat('k', dark, .45); metal = mat('metal', '#d8d4cc', .22, 1); brass = mat('brass', '#d9b56a', .25, 1)
    if kind == 'cases':
        for i, (c, l) in enumerate(((c2, c1), (dark, c2), (c1, c2))):
            q = case(c, l, g); q.rotation_euler = (R(90), R(-16+16*i), R(180)); q.location = (.75-.75*i, .5-.5*i, .05*i)
    elif kind == 'case':
        q = case(c1, c2, g); q.rotation_euler = (R(90), 0, R(155)); q2 = case(c2, c1, g); q2.rotation_euler = (R(90), 0, R(-25)); q2.location = (1.2, .8, 0)
    elif kind == 'glass':
        for i in range(3):
            m = mat('gl', '#dff4ff', .04, 0, 1, 0, 0, .34); e = mat('edge', '#8fd3ef', .1, 0, 1, .12)
            q = empty(); q.parent = g; slab(1.55, 3.1, .035, .26, (0, 0, 0), m, q, .01); slab(1.56, 3.11, .05, .27, (0, 0, 0), e, q, .012, holes=[(0, 0, 1.5, 3.05, .24)])
            q.rotation_euler = (R(90), 0, R(-28)); q.location = (-.75+.75*i, .5-.5*i, 0)
        slab(.6, .6, .012, .16, (.42, -1.05, .02), b, q, .004)
    elif kind == 'charger':
        q = empty(); q.parent = g; slab(1.7, 1.9, 1.1, .32, (0, 0, 0), a, q, .12); slab(1.72, .5, .03, .14, (0, -.45, -.56), b, q, .01)
        slab(.42, .16, .06, .08, (0, .35, -.55), k, q, .01)
        for x, y, w, h in ((0, .5, .2, .13), (-.42, -.35, .13, .2), (.42, -.35, .13, .2)): slab(w, h, 1.0 if y > 0 else .85, .03, (x, y, 1.0 if y > 0 else .92), brass, q, .015)
        q.rotation_euler = (R(78), R(4), R(140)); q.scale = (1.15,)*3
        tube([(-.25, -.75, .25), (-.7, -1.5, .1), (-1.6, -1.3, -.7), (-1.2, -.9, -1.55), (.4, -1.2, -1.6), (1.6, -1.0, -1.35), (1.9, -.8, -.5)], .075, b, g)
        cyl(.13, .5, (1.93, -.78, -.25), a, g, (0, R(4), 0)); slab(.17, .06, .3, .03, (1.95, -.78, .12), metal, g, .01)
    elif kind == 'headphones':
        pts = [(1.28*math.cos(t), 0, .35+1.45*math.sin(t)) for t in [math.pi*i/12 for i in range(13)]]
        tube(pts, .15, a, g); tube([(x*.88, 0, .35+(z-.35)*.88) for x, _, z in pts[2:-2]], .13, b, g)
        for s in (-1, 1):
            cyl(.07, .7, (1.3*s, 0, .2), metal, g)
            cyl(.66, .34, (1.36*s, 0, -.6), a, g, (0, R(90), 0), .1); cyl(.6, .32, (1.12*s, 0, -.6), k, g, (0, R(90), 0), .13); cyl(.4, .37, (1.37*s, 0, -.6), b, g, (0, R(90), 0), .02)
        g.rotation_euler = (R(4), 0, R(34)); g.scale = (1.08,)*3
    elif kind == 'cable':
        pts = []
        for i in range(74):
            t = i/8*math.pi/1.0*.95; r = 1.02+.0045*i; pts.append((r*math.cos(t), -.3+.02*(i % 17)*.6, r*math.sin(t)))
        tube([(-.2, -.6, 2.0), (.5, -.6, 1.7), (1.1, -.5, .9)]+pts[2:]+[(-1.2, .3, -1.0), (-.5, .1, -1.9), (.5, 0, -1.9)], .085, a, g)
        for (x, y, z, r) in ((-.42, -.6, 2.03, -90), (.72, 0, -1.9, 90)):
            q = empty(); q.parent = g; q.location = (x, y, z); q.rotation_euler = (0, R(r), 0); slab(.34, .2, .5, .09, (0, 0, 0), b, q, .03); slab(.24, .09, .3, .04, (0, 0, .36), metal, q, .01)
        slab(.5, .34, .6, .1, (1.18, -.1, 0), b, g, .04)
    elif kind == 'power':
        q = empty(); q.parent = g; slab(1.55, 3.0, .5, .3, (0, 0, 0), a, q, .1); slab(1.56, .7, .51, .3, (0, -.9, 0), b, q, .1)
        for i in range(4): cyl(.055, .03, (-.4+.2*i, 1.1, -.255), mat('led', '#ffffff', .3, 0, 0, 1.4 if i < 3 else .1), q, bevel=0)
        q.rotation_euler = (R(90), R(12), R(150))
    elif kind == 'earbuds':
        q = empty(); q.parent = g; slab(2.3, 1.5, .95, .62, (0, -.7, 0), a, q, .28); o = slab(2.315, .965, .035, .3, (0, -.45, 0), k, q, .005); o.rotation_euler = (R(90), 0, 0); q.rotation_euler = (R(90), 0, R(12))
        for s in (-1, 1):
            ball(.36, (.62*s, -.25, 1.2), b, g, (1, .85, 1)); tube([(.62*s, -.2, 1.15), (.66*s, -.2, .8), (.68*s, -.2, .3)], .13, b, g); ball(.2, (.42*s, -.5, 1.28), k, g)
    elif kind == 'watch':
        slab(1.0, 4.2, .1, .3, (0, 0, .1), b, g, .04); slab(1.6, 1.85, .42, .46, (0, 0, 0), mat('wb', c1, .2, .8), g, .12); slab(1.42, 1.66, .04, .38, (0, 0, -.22), mat('wk', '#08090b', .1, 0, 1), g, .01)
        for r, c in ((.5, c1), (.36, c2)):
            o = torus(r, .05, (0, 0, -.25), mat('dial'+c, c, .4, 0, 0, .9), g)
        cyl(.12, .1, (-.85, .3, 0), metal, g, (0, R(90), 0)); g.rotation_euler = (R(90), R(8), R(152)); g.scale = (.82,)*3
    elif kind in ('tablet', 'laptop'):
        w = wall or gradient('w', [(0, c1), (.55, c2), (1, '#ffffff')], .4)
        if kind == 'tablet':
            q = empty(); q.parent = g; slab(2.5, 3.3, .12, .2, (0, 0, 0), mat('tb', '#c9ccd1', .25, .9), q, .04); slab(2.46, 3.26, .02, .18, (0, 0, .065), mat('tk', '#08090b', .1, 0, 1), q, .005); slab(2.24, 3.04, .01, .1, (0, 0, .08), w, q, .003)
            q.rotation_euler = (R(90), 0, R(-26))
        else:
            sh = mat('ls', '#c9ccd1', .28, .9); q = empty(); q.parent = g; q.location = (0, 1.0, -.95)
            slab(4, 2.6, .07, .16, (0, 1.3, 0), sh, q, .03); slab(3.96, 2.56, .02, .14, (0, 1.3, .04), mat('lk', '#08090b', .1, 0, 1), q, .005); slab(3.76, 2.3, .01, .06, (0, 1.32, .055), w, q, .003); q.rotation_euler = (R(76), 0, 0)
            slab(4, 2.7, .12, .16, (0, -.4, -1.0), sh, g, .04); slab(3.5, 1.15, .02, .06, (0, .1, -.94), k, g, .005); slab(1.2, .8, .012, .06, (0, -1.15, -.94), mat('tp', '#b9bcc2', .3, .8), g, .003)
            for r in range(4):
                for c in range(12): slab(.24, .22, .03, .04, (-1.54+.28*c, .5-.27*r, -.92), mat('key%d' % c, '#2a2c31', .5), g, .008)
            g.rotation_euler = (0, 0, R(-24)); g.scale = (.86,)*3
    elif kind == 'phone':
        q = phone(c1, wall or gradient('w', [(0, c1), (.5, c2), (1, '#ffffff')], .3)); q.parent = g; q.rotation_euler = (R(90), 0, R(155)); q.location = (-.78, .3, 0)
        q = phone(c1, wall or gradient('w2', [(0, c1), (.5, c2), (1, '#ffffff')], .3)); q.parent = g; q.rotation_euler = (R(90), 0, R(-24)); q.location = (.62, -.3, 0)
    elif kind == 'game':
        slab(1.5, .8, .5, .3, (0, .1, 0), a, g, .18)
        for s in (-1, 1):
            tube([(.75*s, .35, 0), (1.15*s, .1, 0), (1.35*s, -.9, .05)], .42, a, g); cyl(.24, .3, (.42*s, -.22, -.25), k, g, bevel=.06)
        for x, y in ((0, .16), (0, -.16), (.16, 0), (-.16, 0)): cyl(.085, .1, (-(1.0+x), .28+y, -.4), b, g, bevel=.03)
        slab(.42, .13, .1, .04, (1.0, .28, -.4), k, g, .02); slab(.13, .42, .1, .04, (1.0, .28, -.4), k, g, .02); g.rotation_euler = (R(100), 0, R(170)); g.scale = (1.15,)*3
    return g

def lights(k=1.):
    area((-4.5, -5, 5), 3.5, 420*k); area((5, -3, 1.5), 1.6, 200*k, sy=5); area((1, 5, 4), 3, 260*k); area((0, -6, -4), 4, 60*k)

def objects(theme, kinds, width=420, k=1., world=.45):
    for name, (kind, c1, c2) in kinds.items():
        s = reset(620, 620, 48); s.world.node_tree.nodes['Background'].inputs[1].default_value = world
        make(kind, c1, c2); lights(k); camera((0, -11, 1.6), (0, 0, 0), 78); shoot(out(theme, name)); save(theme, name, width)

# ---------- one set per design ----------
def set_menu():
    s = reset(1100, 900, 72); s.world.node_tree.nodes['Background'].inputs[1].default_value = .5
    glaze = mat('glaze', '#f7f5ef', .12, 0, 1); red = mat('band', '#c2281a', .2, 0, 1)
    lathe([(0, .02), (1.75, .02), (1.95, .06), (2.2, .2), (2.75, .34), (2.8, .33), (2.78, .29), (2.2, .12), (1.9, -.02), (0, -.02)], glaze)
    lathe([(2.56, .3), (2.62, .315), (2.66, .325), (2.66, .322)], red); lathe([(2.44, .272), (2.47, .28), (2.48, .281)], red)
    p = phone('#23262b', gradient('wall', [(0, '#c2281a'), (.45, '#f0803c'), (.8, '#ffd27a'), (1, '#fff2cf')], .5)); p.location = (0, 0, .2); p.rotation_euler = (0, 0, R(-24)); p.scale = (1.08,)*3
    steel = mat('steel', '#cfd2d4', .2, 1); h = empty(); h.location = (3.45, 0, .16)          # screwdriver, where the knife goes
    cyl(.2, 1.7, (0, -1.25, 0), mat('hd', '#c2281a', .3, 0, .6), h, (R(90), 0, 0), .08); cyl(.21, .3, (0, -.75, 0), mat('hd2', '#23262b', .5), h, (R(90), 0, 0), .04)
    cyl(.22, .16, (0, -2.12, 0), steel, h, (R(90), 0, 0), .05); cyl(.065, 2.2, (0, .65, 0), steel, h, (R(90), 0, 0), .01); cyl(.045, .3, (0, 1.85, 0), steel, h, (R(90), 0, 0), .03)
    t = empty(); t.location = (-3.45, 0, .1)                                                       # tweezers, where the fork goes
    for sgn in (-1, 1): tube([(0, -2.0, .05), (.14*sgn, -1.6, .05), (.27*sgn, -.3, .05), (.17*sgn, 1.1, .05), (.045*sgn, 1.95, .05)], .06, steel, t, order=3)
    slab(.22, .55, .16, .08, (0, -1.9, .05), steel, t, .03)
    shadow_floor(0, 40); area((-5, 6, 8), 3, 900); area((5, -2, 6), 4, 200)
    camera((0, -.001, 20), (0, 0, 0), ortho=8.3); shoot(out('set-menu', 'plate')); save('set-menu', 'plate', 1000, q=80)

def aisle_five():
    objects('aisle-five', {'cases': ('cases', '#ff4d2e', '#ffd21f'), 'glass': ('glass', '#ffffff', '#ff4d2e'), 'charger': ('charger', '#fff7ea', '#2546ff'),
        'headphones': ('headphones', '#ffd21f', '#ff4d2e'), 'cable': ('cable', '#ff5fa8', '#fff7ea'), 'power': ('power', '#19b36b', '#ffd21f'), 'phone': ('phone', '#2546ff', '#ff5fa8'),
        'tablet': ('tablet', '#ff4d2e', '#ffd21f'), 'laptop': ('laptop', '#2546ff', '#19b36b'), 'watch': ('watch', '#ff5fa8', '#ffd21f'), 'earbuds': ('earbuds', '#fff7ea', '#2546ff'), 'game': ('game', '#8a5bff', '#ffd21f')})

PHONES = {'black': ('#26282d', '#8b93a5'), 'white': ('#eceae4', '#b8c4d4'), 'silver': ('#b9bec5', '#5f7fa8'), 'gold': ('#dcb478', '#8a4b2a'), 'blue': ('#2f62c9', '#8fd0ff'),
          'green': ('#2f7d5b', '#d6e98a'), 'red': ('#cf3528', '#ffb08a'), 'purple': ('#7d62c4', '#ffb3d9')}

def showroom():
    for name, (c1, c2) in PHONES.items():
        s = reset(760, 860, 56); s.world.node_tree.nodes['Background'].inputs[1].default_value = .42
        g = make('phone', c1, c2); g.rotation_euler = (0, R(9), 0); lights(.95); camera((0, -11, .9), (0, 0, 0), 92); shoot(out('showroom', name)); save('showroom', name, 620, q=84)
    objects('showroom', {'case': ('case', '#d8d3c8', '#8c7f6c'), 'glass': ('glass', '#ffffff', '#b9bec5'), 'charger': ('charger', '#f1efe9', '#b9bec5'), 'headphones': ('headphones', '#33353a', '#a8a29a'),
        'cable': ('cable', '#e9e6df', '#b9bec5'), 'power': ('power', '#3b3e44', '#8b8f96'), 'tablet': ('tablet', '#3d5a80', '#ee9b7a'), 'laptop': ('laptop', '#3b3354', '#e58f6f'), 'watch': ('watch', '#c9ccd1', '#55585e'),
        'earbuds': ('earbuds', '#f1efe9', '#f1efe9')}, 340)

COPPER = '#d98a5c'
def teardown():
    def layer(i):
        gfr = mat('frame', '#b98a6c', .24, .95); dark = mat('dark', '#0c0d0f', .35, 0, .3); cop = mat('cop', COPPER, .22, 1); steel = mat('st', '#c6c9cc', .25, 1); gold = mat('au', '#e2b869', .25, 1)
        if i == 'screen':
            slab(W-.05, H-.05, .035, .25, m=mat('blk', '#060708', .08, 0, 1), bevel=.012)
            slab(W-.13, H-.13, .012, .21, (0, 0, .02), gradient('wall', [(0, '#0a3b33'), (.35, '#1d8a6c'), (.65, '#f1a06c'), (1, '#ffe7c4')], .3), bevel=.004); cyl(.045, .012, (0, H/2-.2, .028), dark, bevel=0)
        if i == 'battery':
            slab(.72, 1.75, .11, .06, (-.3, -.1, 0), mat('bat', '#1b1d20', .5, 0, .2), bevel=.03); slab(.5, .5, .006, .02, (-.3, .28, .057), mat('lab', '#e9e4da', .6), bevel=.002)
            for k in range(4): slab(.36, .028, .004, .01, (-.3, .43-.09*k, .062), dark, bevel=.001)
            slab(.66, .1, .012, .02, (-.3, -.86, .056), cop, bevel=.004); slab(.09, .42, .02, .03, (.13, .62, .03), cop, bevel=.006); slab(.2, .12, .05, .03, (.2, .86, .03), gold, bevel=.01)
        if i == 'board':
            pcb = mat('pcb', '#1f7a56', .4, 0, .4)
            slab(1.3, .62, .05, .06, (0, 1.05, 0), pcb, bevel=.01); slab(.46, 1.55, .05, .05, (.42, .1, 0), pcb, bevel=.01)
            for x, y, w, h in ((.42, .5, .34, .34), (.42, .05, .3, .22), (.42, -.35, .34, .3), (.5, 1.05, .22, .3)): slab(w, h, .07, .025, (x, y, .05), dark if w != .3 else steel, bevel=.01)
            for k in range(18): slab(.05, .03, .035, .006, (.26+.065*(k % 6), .24+.05*(k//6), .04), gold if k % 3 else steel, bevel=.004)
            slab(.95, .46, .1, .1, (-.18, 1.12, .06), steel, bevel=.03)
            for x in (-.43, .06): cyl(.18, .12, (x, 1.12, .14), dark, bevel=.03); cyl(.12, .13, (x, 1.12, .145), mat('ln', '#16305a', .04, .4, 1), bevel=.01); torus(.18, .014, (x, 1.12, .2), cop)
        if i == 'port':
            slab(1.3, .36, .05, .06, (0, -1.28, 0), mat('fx', '#a85f36', .4, .3, .5), bevel=.012); slab(.42, .2, .15, .08, (0, -1.36, .03), steel, bevel=.02); slab(.3, .06, .16, .03, (0, -1.43, .03), dark, bevel=.01)
            slab(.34, .26, .13, .06, (.44, -1.25, .05), dark, bevel=.03); slab(.3, .2, .1, .04, (-.45, -1.25, .05), steel, bevel=.02); tube([(-.1, -1.1, .02), (-.1, -.7, .05), (.1, -.4, .03), (.1, -.05, .02)], .035, cop); slab(.2, .12, .05, .02, (.1, 0, .02), gold, bevel=.01)
            for x in (-.6, .6): cyl(.03, .07, (x, -1.42, .03), steel, bevel=.005)
        if i == 'frame':
            slab(W, H, .16, .27, m=gfr, bevel=.045, holes=[(0, 0, W-.13, H-.13, .21)]); slab(W-.1, H-.1, .02, .22, (0, 0, -.05), mat('mid', '#5b5048', .4, .8), bevel=.005, holes=[(-.18, 1.12, .95, .46, .12), (-.3, -.1, .6, 1.5, .06)])
        if i == 'back':
            slab(W-.07, H-.07, .04, .24, m=mat('gl', '#8f4f2f', .15, .1, 1), bevel=.014, holes=[(-.18, 1.12, .9, .4, .2)])
            for k in range(7): torus(.58-.055*k, .021, (0, -.2, .035), cop)
            slab(.07, .7, .014, .02, (.42, .48, .03), cop, bevel=.004); torus(.64, .012, (0, -.2, .03), gold); slab(.94, .44, .05, .21, (-.18, 1.12, -.02), gfr, bevel=.015, holes=[(-.25, 0, .3, .3, .149), (.24, 0, .3, .3, .149)])
    for name in ('screen', 'battery', 'board', 'port', 'frame', 'back'):
        s = reset(1120, 760, 64); s.world.node_tree.nodes['Background'].inputs[1].default_value = .3; layer(name)
        for o in [o for o in bpy.context.scene.objects if not o.parent]:
            pass
        piv = empty(); [setattr(o, 'parent', piv) for o in list(bpy.context.scene.objects) if o is not piv and o.parent is None]; piv.rotation_euler = (0, 0, R(-52))
        area((-4, -3, 6), 2.5, 330, colour='#fff1e2'); area((5, 4, 4), 2, 260, colour='#d9fff0', sy=4); area((0, -6, 2), 3, 120)
        camera((0, -10, 7.6), (0, 0, 0), ortho=3.45); shoot(out('teardown', name)); save('teardown', name, 900, crop=False, q=80)
    objects('teardown', {'phone': ('phone', '#b98a6c', '#1d8a6c'), 'tablet': ('tablet', '#12493d', '#f1a06c'), 'laptop': ('laptop', '#12493d', '#f1a06c'), 'watch': ('watch', '#b98a6c', '#1d8a6c'), 'case': ('case', '#2b5548', COPPER),
        'glass': ('glass', '#ffffff', COPPER), 'charger': ('charger', '#efe9dd', COPPER), 'headphones': ('headphones', '#24463b', COPPER), 'cable': ('cable', COPPER, '#efe9dd'), 'power': ('power', '#24463b', COPPER), 'earbuds': ('earbuds', '#efe9dd', COPPER)}, 340, .9, .32)

if __name__ == '__main__':
    jobs = {'set-menu': set_menu, 'aisle-five': aisle_five, 'showroom': showroom, 'teardown': teardown}
    for j in sys.argv[1:] or jobs: jobs[j]()
