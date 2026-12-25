"""Shared Blender studio for the signature designs' own pictures (pip install bpy). Every object is modelled here from
simple shapes: no stock photos, no real product, no maker's logo. Run render.py to rebuild the pictures."""
import bpy, math, os
from mathutils import Vector

def srgb(h):
    h = h.lstrip('#'); c = [int(h[i:i+2], 16)/255 for i in (0, 2, 4)]
    return tuple((x/12.92 if x <= .04045 else ((x+.055)/1.055)**2.4) for x in c) + (1,)

def reset(w=900, h=900, samples=64, transparent=True):
    bpy.ops.wm.read_factory_settings(use_empty=True)
    s = bpy.context.scene
    s.render.engine = 'CYCLES'; s.cycles.device = 'CPU'; s.cycles.samples = samples
    s.cycles.use_denoising = True; s.cycles.max_bounces = 6
    s.render.resolution_x, s.render.resolution_y = w, h
    s.render.film_transparent = transparent
    s.view_settings.view_transform = 'Standard'; s.view_settings.look = 'None'
    s.render.image_settings.file_format = 'PNG'; s.render.image_settings.color_mode = 'RGBA'
    world = bpy.data.worlds.new('w'); s.world = world; world.use_nodes = True
    bg = world.node_tree.nodes.get('Background') or world.node_tree.nodes.new('ShaderNodeBackground')
    out = world.node_tree.nodes.get('World Output') or world.node_tree.nodes.new('ShaderNodeOutputWorld')
    world.node_tree.links.new(bg.outputs[0], out.inputs[0])
    bg.inputs[0].default_value = (1, 1, 1, 1); bg.inputs[1].default_value = .55
    return s

def mat(name, colour, rough=.4, metal=0., coat=0., emit=0., trans=0., alpha=1., sss=0.):
    m = bpy.data.materials.new(name); m.use_nodes = True
    b = next(n for n in m.node_tree.nodes if n.type == 'BSDF_PRINCIPLED')
    b.inputs['Base Color'].default_value = srgb(colour); b.inputs['Roughness'].default_value = rough
    b.inputs['Metallic'].default_value = metal; b.inputs['Coat Weight'].default_value = coat
    b.inputs['Coat Roughness'].default_value = .05
    if emit: b.inputs['Emission Color'].default_value = srgb(colour); b.inputs['Emission Strength'].default_value = emit
    if trans: b.inputs['Transmission Weight'].default_value = trans
    b.inputs['Alpha'].default_value = alpha
    if sss: b.inputs['Subsurface Weight'].default_value = sss
    return m

def gradient(name, stops, angle=0., waves=True):
    """A soft wallpaper: colour ramp across the object, bent by a wave."""
    m = bpy.data.materials.new(name); m.use_nodes = True; t = m.node_tree; n = t.nodes
    b = next(x for x in n if x.type == 'BSDF_PRINCIPLED')
    co = n.new('ShaderNodeTexCoord'); mp = n.new('ShaderNodeMapping'); mp.inputs['Rotation'].default_value[2] = angle
    t.links.new(co.outputs['Generated'], mp.inputs[0]); src = mp.outputs[0]
    if waves:
        ns = n.new('ShaderNodeTexNoise'); ns.inputs['Scale'].default_value = 1.5; ns.inputs['Detail'].default_value = 0
        mx = n.new('ShaderNodeMixRGB'); mx.blend_type = 'ADD'; mx.inputs[0].default_value = .75
        t.links.new(src, ns.inputs['Vector']); t.links.new(src, mx.inputs[1]); t.links.new(ns.outputs['Color'], mx.inputs[2]); src = mx.outputs[0]
    sp = n.new('ShaderNodeSeparateXYZ'); t.links.new(src, sp.inputs[0])
    mr = n.new('ShaderNodeMapRange'); mr.inputs['From Min'].default_value = .25 if waves else 0; mr.inputs['From Max'].default_value = 1.5 if waves else 1
    t.links.new(sp.outputs[1], mr.inputs[0])
    r = n.new('ShaderNodeValToRGB'); e = r.color_ramp.elements
    e[0].position, e[0].color = stops[0][0], srgb(stops[0][1]); e[1].position, e[1].color = stops[-1][0], srgb(stops[-1][1])
    for p, c in stops[1:-1]:
        x = e.new(p); x.color = srgb(c)
    t.links.new(mr.outputs[0], r.inputs[0]); b.inputs['Base Color'].default_value = (.01, .01, .012, 1); t.links.new(r.outputs[0], b.inputs['Emission Color'])
    b.inputs['Emission Strength'].default_value = .9; b.inputs['Roughness'].default_value = .12
    return m

def put(o, m=None, parent=None, smooth=True):
    if m: o.data.materials.clear(); o.data.materials.append(m)
    if parent: o.parent = parent
    if smooth and hasattr(o.data, 'polygons'):
        for p in o.data.polygons: p.use_smooth = True
    return o

def empty(name='e', loc=(0, 0, 0)):
    o = bpy.data.objects.new(name, None); bpy.context.collection.objects.link(o); o.location = loc; return o

def slab(w, h, d, r, loc=(0, 0, 0), m=None, parent=None, bevel=.02, holes=()):
    """Rounded plate, w x h, thickness d (z), corner radius r. holes: (x, y, w, h, r)."""
    cu = bpy.data.curves.new('slab', 'CURVE'); cu.dimensions = '2D'; cu.fill_mode = 'BOTH'
    def loop(cx, cy, w, h, r):
        r = min(r, w/2-1e-4, h/2-1e-4); pts = []
        for (sx, sy, a0) in ((1, 1, 0), (-1, 1, 90), (-1, -1, 180), (1, -1, 270)):
            for i in range(13):
                a = math.radians(a0 + 90*i/12); pts.append((cx+sx*(w/2-r)+r*math.cos(a), cy+sy*(h/2-r)+r*math.sin(a)))
        s = cu.splines.new('POLY'); s.points.add(len(pts)-1); s.use_cyclic_u = True
        for p, (x, y) in zip(s.points, pts): p.co = (x, y, 0, 1)
    b = min(bevel, d/2-1e-4)
    loop(0, 0, w-2*b, h-2*b, max(r-b, .001))
    for x, y, hw, hh, hr in holes: loop(x, y, hw+2*b, hh+2*b, hr+b)
    cu.extrude = d/2-b; cu.bevel_depth = b; cu.bevel_resolution = 4
    o = bpy.data.objects.new('slab', cu); bpy.context.collection.objects.link(o); o.location = loc
    cu.materials.append(m) if m else None
    if parent: o.parent = parent
    return o

def cyl(r, d, loc=(0, 0, 0), m=None, parent=None, rot=(0, 0, 0), bevel=.01, verts=96):
    bpy.ops.mesh.primitive_cylinder_add(radius=r, depth=d, location=loc, rotation=rot, vertices=verts); o = bpy.context.object
    if bevel:
        b = o.modifiers.new('b', 'BEVEL'); b.width = bevel; b.segments = 4; b.limit_method = 'ANGLE'
    put(o, m, parent); return o

def torus(R, r, loc=(0, 0, 0), m=None, parent=None, rot=(0, 0, 0)):
    bpy.ops.mesh.primitive_torus_add(major_radius=R, minor_radius=r, location=loc, rotation=rot, major_segments=128, minor_segments=32)
    return put(bpy.context.object, m, parent)

def ball(r, loc=(0, 0, 0), m=None, parent=None, scale=(1, 1, 1)):
    bpy.ops.mesh.primitive_uv_sphere_add(radius=r, location=loc, segments=64, ring_count=32); o = bpy.context.object; o.scale = scale
    return put(o, m, parent)

def tube(points, r, m=None, parent=None, cyclic=False, order=4):
    cu = bpy.data.curves.new('tube', 'CURVE'); cu.dimensions = '3D'; cu.bevel_depth = r; cu.bevel_resolution = 8; cu.resolution_u = 24; cu.use_fill_caps = True
    s = cu.splines.new('NURBS'); s.points.add(len(points)-1); s.order_u = order; s.use_endpoint_u = True; s.use_cyclic_u = cyclic
    for p, c in zip(s.points, points): p.co = (*c, 1)
    o = bpy.data.objects.new('tube', cu); bpy.context.collection.objects.link(o)
    if m: cu.materials.append(m)
    if parent: o.parent = parent
    return o

def area(loc, size, power, target=(0, 0, 0), colour='#ffffff', sy=None):
    l = bpy.data.lights.new('a', 'AREA'); l.energy = power; l.size = size; l.color = srgb(colour)[:3]
    if sy: l.shape = 'RECTANGLE'; l.size_y = sy
    o = bpy.data.objects.new('a', l); bpy.context.collection.objects.link(o); o.location = loc
    o.rotation_euler = (Vector(target)-Vector(loc)).to_track_quat('-Z', 'Y').to_euler(); return o

def camera(loc, target=(0, 0, 0), lens=70, ortho=None):
    c = bpy.data.cameras.new('c'); o = bpy.data.objects.new('c', c); bpy.context.collection.objects.link(o); o.location = loc
    o.rotation_euler = (Vector(target)-Vector(loc)).to_track_quat('-Z', 'Y').to_euler(); c.lens = lens
    if ortho: c.type = 'ORTHO'; c.ortho_scale = ortho
    bpy.context.scene.camera = o; return o

def shadow_floor(z=0, size=30):
    bpy.ops.mesh.primitive_plane_add(size=size, location=(0, 0, z)); bpy.context.object.is_shadow_catcher = True

def shoot(path):
    os.makedirs(os.path.dirname(path), exist_ok=True)
    bpy.context.scene.render.filepath = path; bpy.ops.render.render(write_still=True)

W, H, D = 1.5, 3.1, .17       # our own phone: camera pill across the top left, no maker's mark

def phone(body='#3d4148', wall=None, parent=None, back=True, front=True, rough=.32):
    p = parent or empty('phone')
    frame = mat('frame', body, .22, .85); shell = mat('shell', body, rough, 0, .5)
    black = mat('blk', '#08090b', .12, 0, 1); ring = mat('ring', body, .18, .9); lens = mat('lens', '#05060a', .03, 0, 1); blue = mat('irid', '#23365c', .05, .4, 1)
    slab(W, H, D, .27, m=frame, parent=p, bevel=.05)
    if back:
        slab(W-.07, H-.07, .03, .24, (0, 0, -D/2), shell, p, .012)
        slab(.94, .42, .09, .21, (-.18, H/2-.4, -D/2-.03), ring, p, .03)
        for x in (-.43, .02):
            cyl(.155, .07, (x, H/2-.4, -D/2-.075), ring, p); cyl(.125, .075, (x, H/2-.4, -D/2-.08), lens, p); cyl(.05, .078, (x, H/2-.4, -D/2-.081), blue, p)
        cyl(.04, .02, (.2, H/2-.4, -D/2-.08), mat('fl', '#fff3d6', .3, 0, 0, .6), p)
    if front:
        slab(W-.05, H-.05, .02, .25, (0, 0, D/2), black, p, .008)
        slab(W-.13, H-.13, .012, .21, (0, 0, D/2+.008), wall or gradient('wall', [(0, '#1c2a52'), (.4, '#5a63c8'), (.7, '#f28f7c'), (1, '#ffd9a0')], .3), p, .004)
        cyl(.045, .012, (0, H/2-.2, D/2+.014), black, p, bevel=0)
    for y, l in ((.75, .2), (.35, .42)): slab(.03, l, .06, .015, (W/2+.005, y, 0), ring, p, .01)
    slab(.24, .04, .05, .02, (0, -H/2-.0, 0), black, p, .01)
    return p
