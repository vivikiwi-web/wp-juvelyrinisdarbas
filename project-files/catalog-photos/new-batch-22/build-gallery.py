"""Verify sources, export WebP and build an offline review gallery. No WP writes."""
from pathlib import Path
import hashlib
import html
import json
from PIL import Image, ImageOps

ROOT = Path(__file__).resolve().parent
manifest_path = ROOT / 'manifest.json'
data = json.loads(manifest_path.read_text())
sha = lambda p: hashlib.sha256(p.read_bytes()).hexdigest()
cards = []
for folder in ('webp', 'review-originals'):
    (ROOT / folder).mkdir(exist_ok=True)
for item in data['items']:
    source = Path(item['source_path'])
    assert sha(source) == item['source_sha256'], f'Changed source: {source}'
    final = ROOT / item['planned_output']
    with Image.open(final) as im:
        im.load()
        assert im.format == 'PNG' and im.size == (1120, 1400), str(final)
        webp = ROOT / 'webp' / (final.stem + '.webp')
        im.convert('RGB').save(webp, 'WEBP', quality=92, method=6)
    with Image.open(webp) as check:
        check.load()
        assert check.format == 'WEBP' and check.size == (1120, 1400)
    preview = ROOT / 'review-originals' / (source.stem + '.jpg')
    with Image.open(source) as im:
        thumb = ImageOps.exif_transpose(im).convert('RGB')
        thumb.thumbnail((1200, 1200))
        thumb.save(preview, 'JPEG', quality=90)
    item.update(output=item['planned_output'], output_size=[1120, 1400],
                output_sha256=sha(final), webp=webp.relative_to(ROOT).as_posix(),
                webp_sha256=sha(webp), webp_bytes=webp.stat().st_size,
                review_original=preview.relative_to(ROOT).as_posix())
    name = html.escape(source.stem)
    note = html.escape(item.get('review_notes', ''))
    flagged = bool(note)
    cards.append(f'''<article id="{name}" data-review="{int(flagged)}">
<h2>{name} <span>{'Проверить детали' if flagged else 'Обработано'}</span></h2>
<div class="pair"><figure><a href="{preview.relative_to(ROOT)}"><img loading="lazy" src="{preview.relative_to(ROOT)}" alt="Исходник {name}"></a><figcaption>Исходник · уменьшенная копия</figcaption></figure>
<figure><a href="{item['output']}"><img loading="lazy" src="{item['webp']}" alt="Результат {name}"></a><figcaption>Результат · <a href="{item['output']}">PNG</a> · <a href="{item['webp']}">WebP</a></figcaption></figure></div>
{'<p class="note">'+note+'</p>' if note else ''}</article>''')
data.update(stage='batch_processed_for_owner_review', originals_unchanged=True,
            trial_style_approved=True, webp_export=dict(quality=92, method=6, size=[1120, 1400]))
manifest_path.write_text(json.dumps(data, ensure_ascii=False, indent=2) + '\n')
page = '''<!doctype html><html lang="ru"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Juvelyrinis darbas — 22 фотографии для проверки</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f7f6f3;color:#242321;font:16px/1.5 system-ui,sans-serif}header,main{max-width:1500px;margin:auto;padding:28px}h1{font-size:clamp(25px,4vw,40px);font-weight:500;margin:0 0 12px}header p{max-width:950px}nav{display:flex;gap:12px;flex-wrap:wrap;align-items:center}button{font:inherit;padding:9px 16px;border:1px solid #b5a888;background:white;border-radius:4px;cursor:pointer}button[aria-pressed=true]{background:#e8dfcd}a{color:#655023}a:focus-visible,button:focus-visible{outline:3px solid #83672d;outline-offset:3px}main{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:26px;padding-top:0}article{background:white;border:1px solid #e1ded7;padding:18px;border-radius:6px;min-width:0}h2{font-size:18px;margin:0 0 12px;font-weight:600;display:flex;gap:10px;justify-content:space-between;align-items:center}h2 span{font-size:12px;font-weight:400;background:#f2eee5;padding:4px 8px;border-radius:20px}.pair{display:grid;grid-template-columns:1fr 1fr;gap:12px}figure{margin:0;min-width:0}img{width:100%;aspect-ratio:4/5;object-fit:contain;display:block;background:#eee}figcaption{font-size:12px;margin-top:8px}.note{font-size:13px;border-left:3px solid #aa8b50;padding-left:10px;margin-bottom:0}article[hidden]{display:none}@media(max-width:850px){main{grid-template-columns:1fr}header,main{padding:18px}h2{font-size:16px}article{padding:12px}}
</style><header><h1>Juvelyrinis darbas · 22 фотографии</h1>
<p>Сравнение исходников и обработки в согласованном стиле. PNG и WebP: 1120×1400, 4:5. Нажмите на результат для просмотра PNG в полном размере. Оригиналы сохранены без изменений; здесь показаны уменьшенные копии.</p>
<nav><button id="all" aria-pressed="true">Все 22</button><button id="review" aria-pressed="false">Требуют проверки</button><a href="manifest.json">Реестр файлов</a></nav></header><main>'''
page += '\n'.join(cards)
page += '''</main><script>
const all=document.querySelector('#all'),review=document.querySelector('#review');
function filter(only){document.querySelectorAll('article').forEach(x=>x.hidden=only&&x.dataset.review==='0');all.setAttribute('aria-pressed',String(!only));review.setAttribute('aria-pressed',String(only));}
all.onclick=()=>filter(false);review.onclick=()=>filter(true);
</script></html>'''
(ROOT / 'index.html').write_text(page)
print(f'Verified {len(cards)} unchanged sources, PNGs, WebPs and gallery cards.')
print(f"WebP total: {sum(i['webp_bytes'] for i in data['items']):,} bytes")
