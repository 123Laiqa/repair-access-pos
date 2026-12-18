"""Tiny Blade subset renderer, used only to make preview PNGs.
Supports: {{-- --}}, {{ expr }}, {!! expr !!}, @if(expr) @elseif(expr) @else @endif,
@foreach($arr as $x) @endforeach, $loop->first/last/index. Expressions: $var, $var['key'],
!empty(...), !, &&, ||, $loop->last."""
import html, re

class W(dict):
    def __missing__(self, k):
        return None

def wrap(v):
    if isinstance(v, dict):
        return W({k: wrap(x) for k, x in v.items()})
    if isinstance(v, list):
        return [wrap(x) for x in v]
    return v

def _match_paren(s, i):
    # s[i] == '('
    depth = 0
    q = None
    while i < len(s):
        c = s[i]
        if q:
            if c == q:
                q = None
        elif c in "'\"":
            q = c
        elif c == '(':
            depth += 1
        elif c == ')':
            depth -= 1
            if depth == 0:
                return i
        i += 1
    raise ValueError('unbalanced')

DIRECTIVES = ('@foreach', '@endforeach', '@elseif', '@endif', '@else', '@if')

def tokenize(s):
    toks = []
    i = 0
    buf = []
    n = len(s)
    while i < n:
        if s.startswith('{{--', i):
            j = s.index('--}}', i)
            i = j + 4
            continue
        if s.startswith('{!!', i):
            j = s.index('!!}', i)
            toks.append(('text', ''.join(buf))); buf = []
            toks.append(('raw', s[i+3:j].strip()))
            i = j + 3
            continue
        if s.startswith('{{', i):
            j = s.index('}}', i)
            toks.append(('text', ''.join(buf))); buf = []
            toks.append(('echo', s[i+2:j].strip()))
            i = j + 2
            continue
        if s[i] == '@':
            hit = None
            for d in DIRECTIVES:
                if s.startswith(d, i) and not (i + len(d) < n and (s[i+len(d)].isalnum() or s[i+len(d)] == '_')):
                    hit = d
                    break
            if hit:
                toks.append(('text', ''.join(buf))); buf = []
                k = i + len(hit)
                if hit in ('@if', '@elseif', '@foreach'):
                    while s[k] == ' ':
                        k += 1
                    e = _match_paren(s, k)
                    toks.append((hit[1:], s[k+1:e]))
                    i = e + 1
                else:
                    toks.append((hit[1:], None))
                    i = k
                continue
        buf.append(s[i])
        i += 1
    toks.append(('text', ''.join(buf)))
    return toks

def parse(toks, pos=0, stop=()):
    nodes = []
    while pos < len(toks):
        t, v = toks[pos]
        if t in stop:
            return nodes, pos
        if t in ('text', 'echo', 'raw'):
            nodes.append((t, v)); pos += 1
        elif t == 'if':
            branches = []
            cond = v
            pos += 1
            while True:
                body, pos = parse(toks, pos, ('elseif', 'else', 'endif'))
                branches.append((cond, body))
                t2, v2 = toks[pos]
                pos += 1
                if t2 == 'endif':
                    break
                cond = v2 if t2 == 'elseif' else 'True'
            nodes.append(('if', branches))
        elif t == 'foreach':
            body, pos = parse(toks, pos + 1, ('endforeach',))
            pos += 1
            nodes.append(('foreach', (v, body)))
        else:
            raise ValueError('unexpected ' + t)
    return nodes, pos

def pyexpr(e):
    e = re.sub(r'!empty\(', ' _ne(', e)
    e = re.sub(r'\bempty\(', ' not _ne(', e)
    e = e.replace('&&', ' and ').replace('||', ' or ')
    e = re.sub(r'!(?!=)', ' not ', e)
    e = re.sub(r'\$loop->(\w+)', r"V('loop')['\1']", e)
    e = re.sub(r'\$(\w+)', r"V('\1')", e)
    return e

def ev(e, ctx):
    def V(n):
        return ctx.get(n)
    def _ne(x):
        return bool(x)
    return eval(pyexpr(e), {'__builtins__': {}}, {'V': V, '_ne': _ne, 'True': True})

def run(nodes, ctx, out):
    for t, v in nodes:
        if t == 'text':
            out.append(v)
        elif t == 'echo':
            x = ev(v, ctx)
            out.append('' if x is None else html.escape(str(x), quote=True))
        elif t == 'raw':
            x = ev(v, ctx)
            out.append('' if x is None else str(x))
        elif t == 'if':
            for cond, body in v:
                if ev(cond, ctx):
                    run(body, ctx, out)
                    break
        elif t == 'foreach':
            spec, body = v
            m = re.match(r'\s*(.+?)\s+as\s+\$(\w+)\s*$', spec)
            arr = ev(m.group(1), ctx) or []
            for idx, item in enumerate(arr):
                c = dict(ctx)
                c[m.group(2)] = item
                c['loop'] = W(first=idx == 0, last=idx == len(arr) - 1, index=idx, iteration=idx + 1)
                run(body, c, out)

def render(src, ctx):
    nodes, _ = parse(tokenize(src))
    out = []
    run(nodes, wrap(ctx), out)
    return ''.join(out)
