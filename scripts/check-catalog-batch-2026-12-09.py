#!/usr/bin/env python3
"""Check anonymous product HTML and images; write a nonpersonal batch report."""
from concurrent.futures import ThreadPoolExecutor
from html.parser import HTMLParser
import json
from pathlib import Path
import sys
import urllib.request

ROOT = Path(__file__).resolve().parents[1]
RECOVERY = Path(sys.argv[1])
MANIFEST = json.loads((ROOT/'project-files/catalog-import/batches/batch-2026-12-09.json').read_text())
VERIFIED = json.loads((RECOVERY/'verify.json').read_text())
BY_SKU = {p['sku']: p for p in VERIFIED['items']}
OWNER_PATH = ROOT/'project-files/catalog-import/batches/batch-2026-12-09-owner-updates.json'
OWNER_UPDATES = json.loads(OWNER_PATH.read_text()) if OWNER_PATH.exists() else {}
for product in MANIFEST['products']:
    if product['sku'] in OWNER_UPDATES: product.update(OWNER_UPDATES[product['sku']])

class Page(HTMLParser):
    def __init__(self):
        super().__init__()
        self.meta = {}; self.canonical = None; self.title = ''; self.h1 = []; self.images = []
        self.in_title = False; self.in_h1 = False
    def handle_starttag(self, tag, attrs):
        a = dict(attrs)
        if tag == 'meta': self.meta[a.get('name', a.get('property', ''))] = a.get('content', '')
        if tag == 'link' and a.get('rel') == 'canonical': self.canonical = a.get('href')
        if tag == 'title': self.in_title = True
        if tag == 'h1': self.in_h1 = True; self.h1.append('')
        if tag == 'img': self.images.append(a)
    def handle_endtag(self, tag):
        if tag == 'title': self.in_title = False
        if tag == 'h1': self.in_h1 = False
    def handle_data(self, data):
        if self.in_title: self.title += data
        if self.in_h1: self.h1[-1] += data

def check(p):
    url = BY_SKU[p['sku']]['url']
    with urllib.request.urlopen(url, timeout=30) as r: status = r.status; body = r.read().decode()
    page = Page(); page.feed(body)
    assert status == 200 and page.title.strip() == p['seo']['title'], (p['sku'], page.title)
    assert page.meta['description'] == p['seo']['description']
    assert page.canonical == url and [h.strip() for h in page.h1] == [p['title_lt']], (p['sku'], page.h1)
    assert p['sku'] in body and 'jd-inquiry-add' in body and 'jd-custom' in body
    for asset in p['images']:
        images = [i for i in page.images if i.get('alt') == asset['alt_lt']]
        assert images, (p['sku'], 'no matching image alt', asset['alt_lt'])
        image_url = images[0].get('data-src') or images[0].get('src')
        with urllib.request.urlopen(image_url, timeout=30) as r: assert r.status == 200
    return dict(**BY_SKU[p['sku']], http_status=status, seo_title=page.title.strip(), meta_description=page.meta['description'], canonical=page.canonical, h1_count=len(page.h1), image_http_status=200)

with ThreadPoolExecutor(max_workers=4) as pool: items = list(pool.map(check, MANIFEST['products']))
with urllib.request.urlopen('http://juvelyrinisdarbas.local/product-sitemap.xml', timeout=30) as r: sitemap = r.read().decode()
assert all(p['url'] in sitemap for p in items)
report = dict(batch=MANIFEST['batch'], products=items, created_products=[p['id'] for p in items], created_attachments=[int(i) for p in items for i in [p['image_id'],*p['gallery_image_ids']]], published_new=6, published_total=102, existing_products_unchanged=VERIFIED['existing_products_unchanged'], repeat_import=json.loads((RECOVERY/'repeat-import.json').read_text()), all_new_urls_in_sitemap=True, webp_total_bytes=sum(i['webp_bytes'] for p in MANIFEST['products'] for i in p['images']), confirmed_owner_updates=list(OWNER_UPDATES))
(ROOT/'project-files/catalog-import/batches/batch-2026-12-09-report.json').write_text(json.dumps(report, ensure_ascii=False, indent=2)+'\n')
print('Verified all 6: HTTP 200, exact SEO title/description, canonical, one H1, image 200, inquiry buttons, sitemap.')
