#!/usr/bin/env python3
"""Prepare the owner-approved 2026-12-02 batch; never modifies WordPress."""
import hashlib
import json
from pathlib import Path
import shutil
import uuid
from PIL import Image

ROOT = Path(__file__).resolve().parents[1]
SOURCE = ROOT / 'project-files/catalog-photos/new-batch-22/webp'
TARGET = ROOT / 'project-files/catalog-import/batches/new-batch-22.json'
# Folder and order are explicit: SAM_0911 is the second view of SAM_0904.
ROWS = [
 ('auskarai','0904','Nakties lašai','Tamsūs apvalūs akcentai ir lenktas siluetas','Tamsūs apvalūs akcentai išryškėja švelniai lenktame auskarų siluete.'),
 ('auskarai','1732','Mėlynas vakaras','Sodriai mėlyni ovalūs akcentai','Ovalūs mėlyni akcentai ir santūrus jų įrėminimas suteikia modeliui išraiškingumo.'),
 ('pakabukai','1727','Saulės ratas','Apskritas ažūrinis saulės motyvas','Apskritą pakabuką puošia saulės spindulių motyvas ir žalias centrinis akcentas.'),
 ('pakabukai','1739','Raidės vingis','Stilizuota raidė ir žalias akcentas','Stilizuotos raidės siluete susitinka tiesios linijos, lengvas vingis ir žalias akcentas.'),
 ('pakabukai','1741','Vardo istorija','Dekoratyvūs vardų užrašai','Nuotraukoje pateikti dekoratyviu šriftu sukurti vardų užrašų pavyzdžiai. Pageidaujamą vardą įrašykite užklausoje.'),
 ('pakabukai','1744','Avietės šviesa','Ryškus ovalus akcentas','Ryškus avietinės spalvos ovalus akcentas tampa pagrindiniu šio pakabuko kompozicijos elementu.'),
 ('pakabukai','1780','Mažas ženklas','Stačiakampė plokštelė su smulkiu akcentu','Užapvalinti stačiakampės plokštelės kampai ir smulkus šviesus akcentas kuria santūrų siluetą.'),
 ('pakabukai','1785','Šviesos taškas','Nedidelis apskritas akcentas','Nedidelis apskritas pakabuko akcentas išsiskiria paprasta forma ir šviesiu centru.'),
 ('suzadetuviu-ziedai','1084','Spindulių juosta','Šviesių akcentų eilė','Vienoje žiedo pusėje išdėstyta šviesių akcentų eilė pabrėžia aiškią juostos formą.'),
 ('suzadetuviu-ziedai','1767','Ryto šerkšnas','Šviesus paviršius ir akcentų ritmas','Šviesaus atspalvio žiedo juostą puošia ritmiškai išdėstyti skaidrūs akcentai.'),
 ('suzadetuviu-ziedai','1819','Švelni akimirka','Plonas lankelis ir pakeltas centrinis akcentas','Plonas šviesaus atspalvio lankelis nukreipia žvilgsnį į pakeltą centrinį akcentą.'),
 ('suzadetuviu-ziedai','1824','Artumo pažadas','Šiltas atspalvis ir šviesus centras','Šilto atspalvio lankelis derinamas su pakeltu šviesiu centriniu akcentu.'),
 ('vestuviniai-ziedai','1725','Bendras kelias','Žiedų pora su subtiliu paviršiaus raštu','Žiedų poros paviršiuje matomas smulkus raštas išryškina juostų formą.'),
 ('vestuviniai-ziedai','1729','Dviejų ritmas','Žiedų pora su pasikartojančiu raštu','Šios žiedų poros paviršiuje pasikartojantis dekoratyvus raštas kuria vientisą ritmą.'),
 ('vestuviniai-ziedai','1755','Dvi kryptys','Žiedų pora su išilginėmis linijomis','Žiedų poros juostas apibrėžia išilginės linijos ir skirtingai šviesą atspindintys paviršiai.'),
 ('ziedai','1110','Slaptas takas','Kampuotos linijos ir tamsus akcentas','Kampuotas žiedo viršus, smulkus paviršiaus raštas ir tamsus akcentas sudaro asimetrišką kompoziciją.'),
 ('ziedai','1715','Begalybės link','Lengvas begalybės motyvas','Atviras begalybės motyvas sujungia dvi persipinančias linijas virš santūraus lankelio.'),
 ('ziedai','1723','Sūkurio akis','Reljefinis raštas ir mėlynas akcentas','Reljefinis žiedo viršaus raštas supa nedidelį mėlyną akcentą.'),
 ('ziedai','1749','Violetinis horizontas','Apvalus violetinis akcentas','Apvalus violetinis akcentas iškeltas virš lankelio ir įrėmintas keliomis švelniomis linijomis.'),
 ('ziedai','1776','Tamsus kvadratas','Tamsus stačiakampis akcentas','Tamsus stačiakampis akcentas ir platėjanti žiedo viršaus forma sukuria aiškų geometrinį siluetą.'),
 ('ziedai','1782','Vakaro atspindys','Tamsus apvalus akcentas','Tamsus apvalus akcentas įkomponuotas virš lygaus lankelio, išlaikant santūrią formą.'),
]
PREFIX = {'auskarai':'Auskarai','pakabukai':'Pakabukas','suzadetuviu-ziedai':'Sužadėtuvių žiedas','vestuviniai-ziedai':'Vestuviniai žiedai','ziedai':'Žiedas'}
TRANS = str.maketrans('ąčęėįšųūž','aceeisuuz')
products = []
used = []
for index, (category, number, name, summary, detail) in enumerate(ROWS,65):
    sku = f'JD-{index:04d}'
    title = f'{PREFIX[category]} „{name}“'
    slug = (PREFIX[category]+' '+name).lower().translate(TRANS).replace(' ','-')+'-'+sku.lower()
    ring = category in ('suzadetuviu-ziedai','vestuviniai-ziedai','ziedai')
    desc = f'<p>{title} – {detail[0].lower()+detail[1:]}</p>'
    desc += '<p>Nuotraukoje pateikta modelio išvaizda. Medžiagą, matmenis, kainą ir galimybę pagaminti šį modelį patikslinsime atsakydami į jūsų užklausą.</p>'
    desc += '<p>'+('Nurodykite pageidaujamą žiedo dydį ir kitus jums svarbius klausimus.' if ring else 'Pateikdami užklausą nurodykite modelį ir jums svarbius klausimus.')+' Jei norėtumėte kitokio varianto, aprašykite pageidaujamus pakeitimus.</p>'
    if number in ('1739','1785'):
        desc += '<p>Nuotraukoje matoma grandinėlė. Ar ji įskaičiuojama į pasiūlymą, patikslinsime atsakydami į užklausą.</p>'
    item = dict(id=str(uuid.uuid5(uuid.NAMESPACE_URL,'juvelyrinisdarbas/new-batch-22/SAM_'+number)), sku=sku,type='simple',status='draft',title_lt=title,slug=slug,short_description_lt=summary+'. Dėl šio modelio detalių kviečiame pateikti užklausą.',description_lt=desc,category=category,source_folder=category,is_ring=ring,is_pair=category=='vestuviniai-ziedai',regular_price=None,price_is_example=False,availability='unconfirmed',confirmed_specs={key:None for key in ('material','fineness','gold_color','weight_g','ring_size_mm','stone_type','stone_weight_ct','stone_color','stone_clarity','certificate')},custom_request_enabled=True,review_status='owner_authorized_publication',review_notes=[],images=[])
    for pos,num in enumerate([number,'0911'] if number=='0904' else [number]):
        src=SOURCE/category/f'SAM_{num}-edited-v1.webp';used.append(src)
        with Image.open(src) as image:
            image.load(); width,height=image.size
            assert image.format=='WEBP'
        output=ROOT/'project-files/catalog-import/webp'/category/(slug+('' if pos==0 else '-galerija')+'.webp')
        output.parent.mkdir(parents=True,exist_ok=True)
        if output.exists() and output.read_bytes()!=src.read_bytes(): raise ValueError(f'Output conflict: {output}')
        shutil.copyfile(src,output)
        digest=hashlib.sha256(src.read_bytes()).hexdigest()
        item['images'].append(dict(id=str(uuid.uuid5(uuid.NAMESPACE_URL,'juvelyrinisdarbas/new-batch-22/asset/SAM_'+num)),source=str(src.relative_to(ROOT)),source_sha256=digest,webp=str(output.relative_to(ROOT)),webp_sha256=digest,alt_lt=title+(' – kitas vaizdas' if pos else ''),width=width,height=height,quality=92,webp_bytes=src.stat().st_size))
    products.append(item)
assert len(products)==21 and len(used)==22 and set(used)==set(SOURCE.rglob('*.webp'))
old=json.loads((ROOT/'project-files/catalog-import/products.json').read_text())['products']
assert not {p['sku'] for p in old}&{p['sku'] for p in products}
assert not {p['title_lt'] for p in old}&{p['title_lt'] for p in products}
TARGET.write_text(json.dumps(dict(batch='new-batch-22',authorized_publication_date='2026-12-02',products=products),ensure_ascii=False,indent=2)+'\n')
print(f'Prepared {len(products)} simple models, {len(used)} WebP, JD-0065–JD-0085; publication requires explicit WP-CLI step.')
