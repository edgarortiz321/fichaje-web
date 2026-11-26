#!/usr/bin/env python3
"""Prepara las fotos de Instagram para la web y adapta el color de acento a su estilo.

Uso: copia las fotos (JPG/PNG) en assets/img/galeria/. La primera en orden alfabético
será la portada (renómbrala 00-portada.jpg si quieres elegirla). Luego:
    python3 tools/fotos.py && python3 build.py
Hace: redimensiona a 1600px (WebP optimizado), crea og.jpg 1200x630, registra la galería
en content/site.json y calcula el color de acento a partir de los tonos de las fotos.
"""
import json, pathlib, colorsys
from PIL import Image, ImageOps
R = pathlib.Path(__file__).resolve().parent.parent
src = sorted(p for p in (R/'assets/img/galeria').iterdir() if p.suffix.lower() in ('.jpg','.jpeg','.png','.webp') and not p.stem.endswith('-web'))
if not src: raise SystemExit('No hay fotos en assets/img/galeria/')
out, swatches = [], []
for p in src:
    im = ImageOps.exif_transpose(Image.open(p)).convert('RGB'); im.thumbnail((1600,1600))
    dst = p.with_name(p.stem+'-web.webp'); im.save(dst,'WEBP',quality=82,method=6)
    out.append({"src": f"assets/img/galeria/{dst.name}", "alt": "FICHAJE", "caption": ""})
    for c,(r,g,b) in im.resize((64,64)).getcolors(4096) or []:
        h,l,s = colorsys.rgb_to_hls(r/255,g/255,b/255)
        if 0.25<l<0.75 and s>0.2: swatches.append((c*s,(h,l,s)))
d = json.loads((R/'content/site.json').read_text(encoding='utf-8'))
old = {g['src']:g for g in d.get('gallery',[])}
d['gallery'] = [old.get(g['src'],g) for g in out]
d['config']['heroImage'] = d['config']['heroImage'] or out[0]['src']
d['config']['fichaImage'] = d['config'].get('fichaImage') or out[min(1,len(out)-1)]['src']
cover = ImageOps.exif_transpose(Image.open(src[0])).convert('RGB')
ImageOps.fit(cover,(1200,630)).save(R/'assets/img/og.jpg',quality=85)
if swatches:
    # tono dominante con más peso, llevado a un acento legible sobre negro
    bins = {}
    for w,(h,l,s) in swatches: bins[round(h*24)] = bins.get(round(h*24),0)+w
    h = max(bins,key=bins.get)/24
    r,g,b = colorsys.hls_to_rgb(h,0.63,0.45)
    d['config']['accent'] = '#%02x%02x%02x'%(int(r*255),int(g*255),int(b*255))
(R/'content/site.json').write_text(json.dumps(d,ensure_ascii=False,indent=2),encoding='utf-8')
print(f"{len(out)} fotos listas · acento {d['config']['accent']}")
