#!/usr/bin/env python3
"""Build the approved eleven-model batch from imagegen outputs; no WP writes."""
import hashlib
import html
import json
from pathlib import Path
import shutil
import uuid
from PIL import Image

ROOT = Path(__file__).resolve().parents[1]
BATCH = 'batch-2026-12-03'
PHOTOS = ROOT / 'project-files/catalog-photos' / BATCH
ROWS = [
 ('1869', 'auskarai', 'Trys apskritimai', 'Skirtingo dydžio ploni apskriti auskarai', 'Nuotraukoje pateiktos trys skirtingo dydžio apskritų auskarų poros. Plonas apvalus profilis ir lygus paviršius išlaiko lengvą, aiškų siluetą.', 'auskarai lankeliai', 'Auskarai lankeliai „Trys apskritimai“ – trijų dydžių modelio pavyzdžiai. Peržiūrėkite nuotrauką ir pateikite užklausą juvelyrui Vilniuje.'),
 ('1861', 'suzadetuviu-ziedai', 'Šviesos lapas', 'Smailėjantis šviesus motyvas su mažu skaidriu akcentu', 'Šilto atspalvio lankelį papildo šviesesnis, į lapą panašus motyvas. Nedidelis apvalus skaidrus akcentas įkomponuotas jo centre, o lenktos linijos pereina į žiedo šonus.', 'sužadėtuvių žiedas su šviesiu akcentu', 'Sužadėtuvių žiedas „Šviesos lapas“ su smailėjančiu šviesiu motyvu ir skaidriu akcentu. Aptarkite norimą dydį ir individualų užsakymą Vilniuje.'),
 ('1867', 'vestuviniai-ziedai', 'Rami pradžia', 'Lygių suapvalintų žiedų pora', 'Abiejų žiedų išorė lygi, švelniai išgaubta ir be papildomo rašto. Suapvalintas profilis bei šilti atspindžiai pabrėžia paprastą, vientisą poros formą.', 'klasikiniai vestuviniai žiedai', 'Klasikiniai vestuviniai žiedai „Rami pradžia“ – lygi, suapvalinta žiedų pora. Peržiūrėkite modelį ir aptarkite dydžius bei gamybą Vilniuje.'),
 ('2131', 'vestuviniai-ziedai', 'Aiški linija', 'Plokščio profilio žiedų pora su nuožulniais kraštais', 'Plokščias išorinis paviršius ir siauri nuožulnūs kraštai suteikia žiedams aiškią geometriją. Poros dizainas santūrus: jo pagrindas – lygios plokštumos ir skirtingai krintanti šviesa.', 'plokšti vestuviniai žiedai', 'Plokšti vestuviniai žiedai „Aiški linija“ su siaurais nuožulniais kraštais. Susipažinkite su poros dizainu ir pateikite užklausą Vilniuje.'),
 ('2343', 'vestuviniai-ziedai', 'Artumo banga', 'Dviejų atspalvių bangos motyvas ir mažas skaidrus akcentas', 'Per žiedų paviršių vingiuoja dviejų atspalvių juostos. Vieną poros žiedą papildo mažas apvalus skaidrus akcentas, o kitame paliktas vientisas bangos motyvas.', 'vestuviniai žiedai su bangos motyvu', 'Vestuviniai žiedai „Artumo banga“ – dviejų atspalvių bangos motyvas ir mažas skaidrus akcentas. Dėl šios poros gamybos kreipkitės Vilniuje.'),
 ('3111', 'vestuviniai-ziedai', 'Tylus susiliejimas', 'Lygios dviejų atspalvių juostos', 'Dviejų atspalvių paviršius sujungia švelniai vingiuojanti linija. Abu žiedai be papildomų intarpų, todėl pagrindiniu dizaino elementu tampa pati spalvų sandūra.', 'dviejų atspalvių vestuviniai žiedai', 'Dviejų atspalvių vestuviniai žiedai „Tylus susiliejimas“ su vingiuojančia linija. Peržiūrėkite porą ir aptarkite individualų užsakymą Vilniuje.'),
 ('3599', 'vestuviniai-ziedai', 'Trikampių dermė', 'Geometrinis trikampių raštas ir vienas skaidrus akcentas', 'Plačias žiedų juostas skaido pasikartojantys trikampiai ir įstrižos linijos. Vieno žiedo trikampėje dalyje matomas apvalus skaidrus akcentas; kito žiedo kompozicija išlaiko vien geometrinį ritmą.', 'vestuviniai žiedai su geometriniu raštu', 'Vestuviniai žiedai „Trikampių dermė“ su geometriniu raštu ir vienu skaidriu akcentu. Sužinokite daugiau apie modelį ir užsakymą Vilniuje.'),
 ('5018', 'vestuviniai-ziedai', 'Lygiagretūs keliai', 'Kontrastingos išilginės juostos aplink žiedus', 'Šviesesnes žiedų paviršiaus juostas atskiria siauri šilto atspalvio krašteliai. Aplink visą lankelį einančios lygiagrečios linijos pabrėžia platesnį poros profilį.', 'vestuviniai žiedai su juostomis', 'Vestuviniai žiedai „Lygiagretūs keliai“ su kontrastingomis lygiagrečiomis juostomis. Peržiūrėkite porą ir kreipkitės dėl gamybos Vilniuje.'),
 ('5022', 'vestuviniai-ziedai', 'Viena kryptis', 'Platus vestuvinis žiedas su siaura kontrastinga juosta', 'Šilto atspalvio plokščią žiedo paviršių kerta siaura šviesesnė juosta, paslinkta link vieno krašto. Nuotraukoje pateiktas vienas vestuvinis žiedas, leidžiantis aiškiai apžiūrėti šį linijinį motyvą.', 'vestuvinis žiedas su juosta', 'Vestuvinis žiedas „Viena kryptis“ – platus profilis ir siaura kontrastinga juosta. Aptarkite norimą dydį bei individualų užsakymą Vilniuje.'),
 ('1862', 'ziedai', 'Mėlyna gelmė', 'Tamsiai mėlynas ovalus akcentas šviesiame įrėminime', 'Vertikaliai išdėstytą tamsiai mėlyną ovalų akcentą supa šviesesnis lygus įrėminimas. Abipus jo esančios stačiakampės detalės pereina į šilto atspalvio lankelį.', 'žiedas su mėlynu akcentu', 'Žiedas „Mėlyna gelmė“ su tamsiai mėlynu ovaliu akcentu ir šviesiu įrėminimu. Peržiūrėkite dizainą ir pateikite užklausą juvelyrui Vilniuje.'),
 ('1865', 'ziedai', 'Avietinis ovalas', 'Avietinės spalvos ovalus akcentas ir tiesios šoninės detalės', 'Ryškus avietinės spalvos ovalus akcentas išsiskiria šviesesniame lygiame įrėminime. Tiesios stačiakampės šoninės detalės ir šilto atspalvio lankelis sukuria aiškų formų derinį.', 'žiedas su raudonu akcentu', 'Žiedas „Avietinis ovalas“ su ryškiu ovaliu akcentu ir tiesiomis šoninėmis detalėmis. Aptarkite šį modelį bei jo individualų užsakymą Vilniuje.'),
]
PREFIX = {'auskarai': 'Auskarai', 'suzadetuviu-ziedai': 'Sužadėtuvių žiedas', 'vestuviniai-ziedai': 'Vestuviniai žiedai', 'ziedai': 'Žiedas'}
TRANS = str.maketrans('ąčęėįšųūž', 'aceeisuuz')
sha = lambda p: hashlib.sha256(p.read_bytes()).hexdigest()
manifest = json.loads((PHOTOS / 'manifest.json').read_text())
generated = json.loads((PHOTOS / 'generation-results.json').read_text())
sources = {i['number']: i for i in manifest['items']}
prior = json.loads((ROOT / 'project-files/catalog-import/products.json').read_text())['products']
prior += json.loads((ROOT / 'project-files/catalog-import/batches/new-batch-22.json').read_text())['products']
products, cards = [], []
for index, (number, category, name, summary, detail, focus, meta) in enumerate(ROWS, 86):
    source = sources[number]
    assert sha(Path(source['source_path'])) == source['source_sha256']
    original_gen = Path(generated[number]['path'])
    dest = PHOTOS / 'edited' / f'SAM_{number}-edited-v1.png'
    dest.parent.mkdir(exist_ok=True)
    with Image.open(original_gen) as im:
        assert im.size in ((1122, 1402), (1120, 1400)), im.size
        final = im.crop((1, 1, 1121, 1401)) if im.size == (1122, 1402) else im.copy()
        final.convert('RGB').save(dest)
    webp = PHOTOS / 'webp' / f'SAM_{number}-edited-v1.webp'
    webp.parent.mkdir(exist_ok=True)
    final.convert('RGB').save(webp, 'WEBP', quality=92, method=6)
    sku = f'JD-{index:04d}'
    prefix = 'Vestuvinis žiedas' if number == '5022' else PREFIX[category]
    title = f'{prefix} „{name}“'
    slug = (prefix + ' ' + name).lower().translate(TRANS).replace(' ', '-') + '-' + sku.lower()
    catalog_webp = ROOT / 'project-files/catalog-import/webp' / category / f'{slug}.webp'
    catalog_webp.parent.mkdir(exist_ok=True)
    shutil.copyfile(webp, catalog_webp)
    is_ring = category != 'auskarai'
    desc = f'<p>{title}. {detail}</p>'
    if number == '1869':
        desc += '<p>Ši kortelė pristato vieną modelių grupę. Užklausoje nurodykite, kuri auskarų pora ir koks dydis jus domina.</p>'
    desc += '<p>Medžiagą, tikslius matmenis, kainą ir galimybę pagaminti pasirinktą modelį patikslinsime atsakydami į jūsų užklausą. Nuotrauka pristato modelio išvaizdą.</p>'
    desc += '<p>' + ('Nurodykite pageidaujamą žiedo dydį' if is_ring else 'Aprašykite pageidaujamą auskarų dydį') + ' ir jums svarbius pakeitimus. Individualaus gaminio detales aptarsite su juvelyru Vilniuje.</p>'
    desc += '<p><a href="/paslaugos/individuali-gamyba/">Daugiau apie individualią papuošalų gamybą</a>.</p>'
    uid = lambda suffix: str(uuid.uuid5(uuid.NAMESPACE_URL, f'juvelyrinisdarbas/{BATCH}/SAM_{number}{suffix}'))
    product = dict(id=uid(''), sku=sku, type='simple', status='draft', title_lt=title, slug=slug,
        short_description_lt=summary + '. Dėl dydžio ir individualaus užsakymo kviečiame pateikti užklausą.', description_lt=desc,
        category=category, source_folder=source['folder'], is_ring=is_ring, is_pair=category == 'vestuviniai-ziedai' and number != '5022',
        regular_price=None, price_is_example=False, availability='unconfirmed',
        confirmed_specs={k: None for k in ('material','fineness','gold_color','weight_g','ring_size_mm','stone_type','stone_weight_ct','stone_color','stone_clarity','certificate')},
        custom_request_enabled=True, review_status='owner_authorized_local_publication', review_notes=[],
        seo=dict(title=f'{title} | Juvelyrinis darbas', description=meta, focus=focus),
        images=[dict(id=uid('/asset'), source=source['source_path'], source_sha256=source['source_sha256'],
            webp=str(catalog_webp.relative_to(ROOT)), webp_sha256=sha(catalog_webp), alt_lt=title + ' – ' + summary.lower(),
            width=1120, height=1400, quality=92, webp_bytes=webp.stat().st_size)])
    products.append(product)
    source.update(output=str(dest.relative_to(PHOTOS)), output_sha256=sha(dest), webp=str(webp.relative_to(PHOTOS)),
        webp_sha256=sha(webp), output_size=[1120,1400], webp_bytes=webp.stat().st_size,
        review_notes='Неразборчивые внутренние клейма не интерпретировались; характеристики по биркам не переносились.')
    cards.append(f'<article><h2>{sku} · {html.escape(title)}</h2><div><img src="review-originals/SAM_{number}.jpg" alt="Исходник {number}"><img src="{source["webp"]}" alt="Результат {number}"></div><p>{html.escape(detail)}</p></article>')
assert len(products) == 11
for key in ('sku','id','title_lt','slug'):
    assert len({p[key] for p in products}) == 11
    assert not {p[key] for p in products} & {p[key] for p in prior}
assert not {i['source_sha256'] for p in products for i in p['images']} & {i.get('source_sha256') for p in prior for i in p['images']}
for p in products:
    assert 115 <= len(p['seo']['description']) <= 165
target = ROOT / f'project-files/catalog-import/batches/{BATCH}.json'
target.write_text(json.dumps(dict(batch=BATCH, local_publication_authorized=True, products=products), ensure_ascii=False, indent=2)+'\n')
(PHOTOS/'manifest.json').write_text(json.dumps(manifest,ensure_ascii=False,indent=2)+'\n')
(PHOTOS/'index.html').write_text('<!doctype html><html lang="ru"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>11 новых моделей — сравнение</title><style>body{font:16px/1.5 system-ui;background:#f7f6f3;margin:24px}main{max-width:1400px;margin:auto}article{background:white;padding:20px;margin-bottom:24px}article div{display:grid;grid-template-columns:1fr 1fr;gap:16px}img{width:100%;height:auto;aspect-ratio:4/5;object-fit:contain;background:#eee}h2{font-size:20px}@media(max-width:600px){body{margin:8px}article{padding:10px}h2{font-size:16px}}</style><main><h1>11 моделей · исходник и обработка</h1>'+''.join(cards)+'</main></html>')
print(f'Prepared {len(products)} models, JD-0086–JD-0096; WebP {sum(p["images"][0]["webp_bytes"] for p in products):,} bytes.')
