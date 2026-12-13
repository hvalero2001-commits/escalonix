#!/usr/bin/env python3
"""Compila plugin/languages/*.po a .mo (sin depender de gettext). Uso: python3 tools/po2mo.py"""
import ast, glob, struct, sys

def parse(path):
    cat, cur, key = {}, {}, None
    def flush():
        if 'msgid' in cur:
            mid = cur['msgid'] + ('\0' + cur['msgid_plural'] if 'msgid_plural' in cur else '')
            if 'msgstr[0]' in cur:
                strs = [cur[k] for k in sorted(k for k in cur if k.startswith('msgstr['))]
                val = '\0'.join(strs)
            else:
                val = cur.get('msgstr', '')
            if val.replace('\0', '') or mid == '':
                cat[mid] = val
    for line in open(path, encoding='utf-8').read().splitlines() + ['']:
        line = line.strip()
        if not line or line.startswith('#'):
            if not line and cur:
                flush(); cur.clear()
            continue
        if line.startswith('"'):
            cur[key] += ast.literal_eval(line); continue
        key, _, rest = line.partition(' ')
        cur[key] = ast.literal_eval(rest)
    return cat

def write(cat, path):
    keys = sorted(cat); ids = strs = b''; offs = []
    for k in keys:
        kb, vb = k.encode(), cat[k].encode()
        offs.append((len(ids), len(kb), len(strs), len(vb))); ids += kb + b'\0'; strs += vb + b'\0'
    n = len(keys); ko = 28; vo = ko + n * 8; ido = vo + n * 8; so = ido + len(ids)
    data = struct.pack('Iiiiiii', 0x950412de, 0, n, ko, vo, 0, 0)
    data += b''.join(struct.pack('ii', l1, ido + o1) for o1, l1, _, _ in offs)
    data += b''.join(struct.pack('ii', l2, so + o2) for _, _, o2, l2 in offs)
    open(path, 'wb').write(data + ids + strs)

for po in sorted(glob.glob(sys.argv[1] if len(sys.argv) > 1 else 'plugin/languages/*.po')):
    cat = parse(po); write(cat, po[:-3] + '.mo'); print(po[:-3] + '.mo', len(cat) - 1, 'strings')
