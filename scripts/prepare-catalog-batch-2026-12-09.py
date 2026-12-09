#!/usr/bin/env python3
"""Prepare six models and seven imagegen edits. Does not write WordPress."""
from pathlib import Path
import hashlib
import html
import json
import shutil
import uuid
from PIL import Image

ROOT = Path(__file__).resolve().parents[1]
BATCH = 'batch-2026-12-09'
PHOTOS = ROOT/'project-files/catalog-photos'/BATCH
ROWS = [
 ('8920','auskarai','Švelnus švytėjimas','Apvalūs auskarai su kreminės spalvos centru',
  'Apvalų kreminės spalvos centrą supa lygus šilto atspalvio apvadas. Dalį jo paviršiaus puošia netaisyklinga reljefinė tekstūra, suteikianti auskarams subtilaus kontrasto.',
  'apvalūs auskarai', 'Apvalūs auskarai „Švelnus švytėjimas“ su kreminės spalvos centru ir faktūriniu apvadu. Peržiūrėkite modelį ir pateikite užklausą Vilniuje.'),
 ('1359','pakabukai','Žaliasis kryželis','Dekoratyvus kryželio formos pakabukas su žaliais akcentais',
  'Kryželio formą išryškina išplatėjantys galai ir smulkus ažūrinis ornamentas. Keturis žalius akcentus jungia šviesus centrinis akcentas, o šiltesnis kraštų atspalvis kontrastuoja su šviesesne priekine dalimi.',
  'pakabukas kryželis','Pakabukas „Žaliasis kryželis“ su ažūriniu ornamentu ir žaliais akcentais. Apžiūrėkite abu to paties modelio vaizdus ir kreipkitės Vilniuje.'),
 ('1291','suzadetuviu-ziedai','Šviesos tiltas','Atviras dviejų linijų siluetas su skaidriu akcentu',
  'Dvi plačios, švelniai lenktos linijos sudaro atvirą žiedo viršaus kompoziciją. Tarp jų įkomponuotas nedidelis apvalus skaidrus akcentas, o kampuoti perėjimai į lankelį pabrėžia aiškią formą.',
  'sužadėtuvių žiedas su skaidriu akcentu','Sužadėtuvių žiedas „Šviesos tiltas“ su atviru dviejų linijų siluetu ir skaidriu akcentu. Aptarkite norimą dydį ir individualų užsakymą Vilniuje.'),
 ('1837','ziedai','Mėlynas žvilgsnis','Mėlynas apvalus akcentas ir du maži šviesūs akcentai',
  'Asimetrišką šviesesnę viršutinę dalį puošia apvalus mėlynas akcentas ir greta išdėstyti du mažesni šviesūs akcentai. Platesnis šilto atspalvio lankelis ir kampuoti šonai suteikia modeliui geometrinio aiškumo.',
  'žiedas su mėlynu akcentu','Žiedas „Mėlynas žvilgsnis“ su mėlynu centru, dviem šviesiais akcentais ir kampuotais šonais. Peržiūrėkite modelį ir kreipkitės į juvelyrą Vilniuje.'),
 ('8924','ziedai','Mažos pėdutės','Dviejų mažų pėdučių motyvas',
  'Žiedo viršų sudaro dvi viena į kitą pasuktos mažų pėdučių formos. Lygus paviršius, suapvalinti kontūrai ir tarp motyvų paliktas tarpelis išlaiko lengvą, atpažįstamą kompoziciją.',
  'žiedas su pėdutėmis','Žiedas „Mažos pėdutės“ su dviejų pėdučių motyvu ir lygiu šilto atspalvio lankeliu. Aptarkite norimą dydį bei individualų užsakymą Vilniuje.'),
 ('8932','ziedai','Kreminė šviesa','Apvalus kreminės spalvos centras reljefiniame įrėminime',
  'Apvalus išgaubtas kreminės spalvos centras iškyla virš suapvalinto įrėminimo. Netaisyklinga jo paviršiaus faktūra dera su lygiu šilto atspalvio lankeliu ir pabrėžia švelnią centrinę formą.',
  'žiedas su apvaliu šviesiu centru','Žiedas „Kreminė šviesa“ su apvaliu kreminės spalvos centru ir reljefiniu įrėminimu. Peržiūrėkite dizainą ir pateikite užklausą juvelyrui Vilniuje.'),
]
PREFIX = {'auskarai':'Auskarai','pakabukai':'Pakabukas','suzadetuviu-ziedai':'Sužadėtuvių žiedas','ziedai':'Žiedas'}
TRANS = str.maketrans('ąčęėįšųūž','aceeisuuz')
sha = lambda p: hashlib.sha256(p.read_bytes()).hexdigest()
manifest = json.loads((PHOTOS/'manifest.json').read_text())
generated = json.loads((PHOTOS/'generation-results.json').read_text())
sources = {i['number']:i for i in manifest['items']}
prior = json.loads((ROOT/'project-files/catalog-import/products.json').read_text())['products']
for path in ('new-batch-22.json','batch-2026-12-03.json'):
    prior += json.loads((ROOT/'project-files/catalog-import/batches'/path).read_text())['products']

for number, item in sources.items():
    assert sha(Path(item['source_path'])) == item['source_sha256'], number
    output = PHOTOS/'edited'/f'SAM_{number}-edited-v1.png'
    output.parent.mkdir(exist_ok=True)
    raw = Path(generated[number]['path'])
    if output.exists():
        assert item.get('output_sha256') == sha(output), f'Unknown derivative: {output}'
    else:
        with Image.open(raw) as image:
            assert image.size in ((1122,1402),(1120,1400)), image.size
            image = image.crop((1,1,1121,1401)) if image.size == (1122,1402) else image.copy()
            image.convert('RGB').save(output)
    webp = PHOTOS/'webp'/f'SAM_{number}-edited-v1.webp';webp.parent.mkdir(exist_ok=True)
    with Image.open(output) as image:
        assert image.size == (1120,1400)
        image.convert('RGB').save(webp,'WEBP',quality=92,method=6)
    item.update(output=str(output.relative_to(PHOTOS)),output_sha256=sha(output),webp=str(webp.relative_to(PHOTOS)),webp_sha256=sha(webp),output_size=[1120,1400],webp_bytes=webp.stat().st_size)

products, cards, used = [], [], []
for index,(number,category,name,summary,detail,focus,metadesc) in enumerate(ROWS,97):
    sku = f'JD-{index:04d}';title = f'{PREFIX[category]} „{name}“'
    slug = (PREFIX[category]+' '+name).lower().translate(TRANS).replace(' ','-')+'-'+sku.lower()
    is_ring = category in ('ziedai','suzadetuviu-ziedai')
    desc = f'<p>{title}. {detail}</p>'
    desc += '<p>Medžiagą, tikslius matmenis, kainą ir galimybę pagaminti pasirinktą modelį patikslinsime atsakydami į jūsų užklausą. Nuotrauka pristato modelio išvaizdą.</p>'
    desc += '<p>'+('Nurodykite pageidaujamą žiedo dydį' if is_ring else 'Aprašykite pageidaujamus matmenis')+' ir jums svarbius pakeitimus. Individualaus gaminio detales aptarsite su juvelyru Vilniuje.</p>'
    desc += '<p><a href="/paslaugos/individuali-gamyba/">Daugiau apie individualią papuošalų gamybą</a>.</p>'
    uid = lambda suffix: str(uuid.uuid5(uuid.NAMESPACE_URL,f'juvelyrinisdarbas/{BATCH}/SAM_{number}{suffix}'))
    images = []
    for pos,num in enumerate([number,'1372'] if number == '1359' else [number]):
        used.append(num);item=sources[num];webp=PHOTOS/item['webp']
        dest=ROOT/'project-files/catalog-import/webp'/category/(slug+('-galerija' if pos else '')+'.webp')
        dest.parent.mkdir(exist_ok=True)
        if dest.exists():assert sha(dest)==sha(webp),f'Conflicting WebP: {dest}'
        else:shutil.copyfile(webp,dest)
        images.append(dict(id=uid('/asset/SAM_'+num),source=item['source_path'],source_sha256=item['source_sha256'],webp=str(dest.relative_to(ROOT)),webp_sha256=sha(dest),alt_lt=title+' – '+summary.lower()+(' (kitas vaizdas)' if pos else ''),width=1120,height=1400,quality=92,webp_bytes=dest.stat().st_size))
        cards.append(f'<article><h2>{sku} · {html.escape(title)} · SAM_{num}</h2><div><img src="review-originals/SAM_{num}.jpg" alt="Исходник {num}"><img src="{item["webp"]}" alt="Результат {num}"></div></article>')
    products.append(dict(id=uid(''),sku=sku,type='simple',status='draft',title_lt=title,slug=slug,short_description_lt=summary+'. Dėl dydžio ir individualaus užsakymo kviečiame pateikti užklausą.',description_lt=desc,category=category,source_folder=sources[number]['folder'],is_ring=is_ring,is_pair=False,regular_price=None,price_is_example=False,availability='unconfirmed',confirmed_specs={k:None for k in ('material','fineness','gold_color','weight_g','ring_size_mm','stone_type','stone_weight_ct','stone_color','stone_clarity','certificate')},custom_request_enabled=True,review_status='owner_authorized_local_publication',review_notes=[],seo=dict(title=title+' | Juvelyrinis darbas',description=metadesc,focus=focus),images=images))
assert len(products)==6 and len(used)==7 and set(used)==set(sources)
for key in ('sku','id','title_lt','slug'):
    assert len({p[key] for p in products})==6
    assert not {p[key] for p in products}&{p[key] for p in prior}
assert not {i['source_sha256'] for p in products for i in p['images']}&{i.get('source_sha256') for p in prior for i in p['images']}
assert all(115<=len(p['seo']['description'])<=165 for p in products)
target=ROOT/'project-files/catalog-import/batches'/f'{BATCH}.json'
data=dict(batch=BATCH,local_publication_authorized=True,products=products)
encoded=json.dumps(data,ensure_ascii=False,indent=2)+'\n'
if target.exists():assert target.read_text()==encoded,'Manifest changed; review explicitly.'
else:target.write_text(encoded)
(PHOTOS/'manifest.json').write_text(json.dumps(manifest,ensure_ascii=False,indent=2)+'\n')
(PHOTOS/'index.html').write_text('<!doctype html><html lang="ru"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Новая партия — 7 фото, 6 товаров</title><style>body{font:16px/1.5 system-ui;background:#f7f6f3;margin:24px}main{max-width:1400px;margin:auto}article{background:white;padding:20px;margin-bottom:24px}article div{display:grid;grid-template-columns:1fr 1fr;gap:16px}img{width:100%;aspect-ratio:4/5;object-fit:contain;background:#eee}h2{font-size:20px}@media(max-width:600px){body{margin:8px}article{padding:10px}h2{font-size:16px}}</style><main><h1>7 фотографий · 6 товаров</h1><p>SAM_1359 и SAM_1372 — один товар, два ракурса.</p>'+''.join(cards)+'</main></html>')
print(f'Prepared 6 products JD-0097–JD-0102, 7 WebP, {sum(i["webp_bytes"] for p in products for i in p["images"]):,} bytes.')
