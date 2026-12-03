"""Encode generated editorial assets as WebP without cropping or changing composition."""
import hashlib
import io
import json
from pathlib import Path
from PIL import Image

root = Path(__file__).resolve().parents[1]
manifest = root / 'project-files/seo/images-2026-12-03.json'
data = json.loads(manifest.read_text())
output = root / 'project-files/seo-images/2026-12-03'
output.mkdir(parents=True, exist_ok=True)
for job in data['jobs']:
    if job['status'] != 'generated':
        raise RuntimeError(f"Image missing: {job['key']}")
    original = Path(job['source_path'])
    with Image.open(original) as image:
        width, height = image.size
        if width < 1400 or not 1.7 < width / height < 1.9:
            raise RuntimeError(f"Unexpected image dimensions: {job['key']}")
        encoded = io.BytesIO()
        image.convert('RGB').save(encoded, 'WEBP', quality=88, method=6)
    asset = output / (job['slug'] + '.webp')
    raw = encoded.getvalue()
    if asset.exists() and asset.read_bytes() != raw:
        raise RuntimeError(f'Existing asset differs; create a versioned filename: {asset}')
    if not asset.exists():
        asset.write_bytes(raw)
    job.update(asset_path=str(asset.relative_to(root)), width=width, height=height,
               bytes=len(raw), sha256=hashlib.sha256(raw).hexdigest(),
               original_sha256=hashlib.sha256(original.read_bytes()).hexdigest())
manifest.write_text(json.dumps(data, ensure_ascii=False, indent=2) + '\n')
print(json.dumps({'assets': len(data['jobs']), 'total_bytes': sum(x['bytes'] for x in data['jobs']),
                  'min_bytes': min(x['bytes'] for x in data['jobs']),
                  'max_bytes': max(x['bytes'] for x in data['jobs'])}))
