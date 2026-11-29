#!/usr/bin/env python3
"""Genera index.html, sitemap.xml y robots.txt a partir de src/template.html + content/site.json."""
import json, pathlib, datetime
R = pathlib.Path(__file__).parent
d = json.loads((R/'content/site.json').read_text(encoding='utf-8'))
url = d['config']['siteUrl'].rstrip('/')
data = json.dumps(d, ensure_ascii=False).replace('</', '<\\/')
html = (R/'src/template.html').read_text(encoding='utf-8').replace('__URL__', url).replace('__DATA__', data)
(R/'index.html').write_text(html, encoding='utf-8')
today = datetime.date.today().isoformat()
(R/'sitemap.xml').write_text(f'<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n  <url><loc>{url}/</loc><lastmod>{today}</lastmod><priority>1.0</priority></url>\n  <url><loc>{url}/epk/FICHAJE-EPK.pdf</loc><lastmod>{today}</lastmod></url>\n</urlset>\n')
(R/'robots.txt').write_text(f'User-agent: *\nAllow: /\nDisallow: /beats-admin/\nDisallow: /api/\nSitemap: {url}/sitemap.xml\n')
print('ok', len(html))
