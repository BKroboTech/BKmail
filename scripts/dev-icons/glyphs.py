# TrueType glif yollarını SVG path'e çevirir (basit glifler, quadratic).
import struct, sys, json
def load(path):
    data = open(path,'rb').read()
    num = struct.unpack('>H', data[4:6])[0]
    tables = {}
    for i in range(num):
        tag, cs, off, ln = struct.unpack('>4sIII', data[12+16*i:28+16*i])
        tables[tag.decode()] = (off, ln)
    return data, tables
def parse(path):
    data, T = load(path)
    ho = T['head'][0]
    upem = struct.unpack('>H', data[ho+18:ho+20])[0]
    locfmt = struct.unpack('>h', data[ho+50:ho+52])[0]
    mo = T['maxp'][0]; ng = struct.unpack('>H', data[mo+4:mo+6])[0]
    hh = T['hhea'][0]; nhm = struct.unpack('>H', data[hh+34:hh+36])[0]
    hm = T['hmtx'][0]
    adv = [struct.unpack('>H', data[hm+4*i:hm+4*i+2])[0] for i in range(nhm)]
    lo = T['loca'][0]
    if locfmt == 0: loca = [struct.unpack('>H', data[lo+2*i:lo+2*i+2])[0]*2 for i in range(ng+1)]
    else: loca = [struct.unpack('>I', data[lo+4*i:lo+4*i+4])[0] for i in range(ng+1)]
    # cmap format 4
    co = T['cmap'][0]; n = struct.unpack('>H', data[co+2:co+4])[0]
    cmap = {}
    for i in range(n):
        pid, eid, off = struct.unpack('>HHI', data[co+4+8*i:co+12+8*i])
        so = co+off; fmt = struct.unpack('>H', data[so:so+2])[0]
        if fmt == 4 and not cmap:
            segx2 = struct.unpack('>H', data[so+6:so+8])[0]; seg = segx2//2
            ends = struct.unpack('>%dH'%seg, data[so+14:so+14+segx2])
            starts = struct.unpack('>%dH'%seg, data[so+16+segx2:so+16+2*segx2])
            deltas = struct.unpack('>%dh'%seg, data[so+16+2*segx2:so+16+3*segx2])
            ro = so+16+3*segx2
            ranges = struct.unpack('>%dH'%seg, data[ro:ro+segx2])
            for s in range(seg):
                for c in range(starts[s], ends[s]+1):
                    if c == 0xFFFF: continue
                    if ranges[s] == 0: g = (c + deltas[s]) & 0xFFFF
                    else:
                        a = ro + 2*s + ranges[s] + 2*(c-starts[s])
                        g = struct.unpack('>H', data[a:a+2])[0]
                        if g: g = (g + deltas[s]) & 0xFFFF
                    cmap[c] = g
    go = T['glyf'][0]
    def glyph(gid):
        start, end = loca[gid], loca[gid+1]
        if start == end: return []
        p = go+start
        nc = struct.unpack('>h', data[p:p+2])[0]
        assert nc >= 0, 'composite glyph not supported'
        p += 10
        endpts = struct.unpack('>%dH'%nc, data[p:p+2*nc]); p += 2*nc
        il = struct.unpack('>H', data[p:p+2])[0]; p += 2+il
        npts = endpts[-1]+1
        flags = []
        while len(flags) < npts:
            f = data[p]; p += 1; flags.append(f)
            if f & 8:
                r = data[p]; p += 1; flags.extend([f]*r)
        xs=[]; x=0
        for f in flags:
            if f & 2:
                d = data[p]; p += 1; x += d if f & 16 else -d
            elif not f & 16:
                x += struct.unpack('>h', data[p:p+2])[0]; p += 2
            xs.append(x)
        ys=[]; y=0
        for f in flags:
            if f & 4:
                d = data[p]; p += 1; y += d if f & 32 else -d
            elif not f & 32:
                y += struct.unpack('>h', data[p:p+2])[0]; p += 2
            ys.append(y)
        contours=[]; s=0
        for e in endpts:
            contours.append([(xs[i], ys[i], bool(flags[i] & 1)) for i in range(s, e+1)]); s = e+1
        return contours
    return upem, cmap, adv, glyph
def path_for(text, fontpath, x0, baseline, size):
    upem, cmap, adv, glyph = parse(fontpath)
    sc = size/upem; out=[]; x = x0
    def P(px, py): return '%s %s' % (round(x+px*sc, 2), round(baseline-py*sc, 2))
    for ch in text:
        gid = cmap[ord(ch)]
        for c in glyph(gid):
            # başlangıç noktası: ilk on-curve, yoksa iki off arası orta
            n = len(c)
            si = next((i for i,pt in enumerate(c) if pt[2]), None)
            if si is None:
                a,b = c[0], c[1]; start = ((a[0]+b[0])/2,(a[1]+b[1])/2); pts = c; idx0 = 0
            else:
                start = c[si][:2]; pts = c[si+1:]+c[:si+1]
            d = ['M'+P(*start)]; ctrl=None
            for (px,py,on) in pts:
                if on:
                    if ctrl: d.append('Q'+P(*ctrl)+' '+P(px,py)); ctrl=None
                    else: d.append('L'+P(px,py))
                else:
                    if ctrl:
                        mx,my=(ctrl[0]+px)/2,(ctrl[1]+py)/2
                        d.append('Q'+P(*ctrl)+' '+P(mx,my))
                    ctrl=(px,py)
            if ctrl: d.append('Q'+P(*ctrl)+' '+P(*start))
            d.append('Z'); out.append(''.join(d))
        x += adv[gid if gid < len(adv) else -1]*sc
    return ''.join(out), x - x0
if __name__ == '__main__':
    font, text, size = sys.argv[1], sys.argv[2], float(sys.argv[3])
    upem, cmap, adv, glyph = parse(font)
    w = sum(adv[cmap[ord(c)]] for c in text)*size/upem
    print(json.dumps({'width': w}))
