#!/usr/bin/env python3
"""Read-only HTTP audit of the actual translated pages, without sending contact data."""
import json,re,urllib.request,urllib.parse,concurrent.futures,collections
from html.parser import HTMLParser
from pathlib import Path
root=Path(__file__).resolve().parents[1]
class Page(HTMLParser):
 def __init__(self):super().__init__();self.hidden=0;self.text=[];self.links=[];self.images=[];self.canonical='';self.alternates={};self.description='';self.lang='';self.h1=[];self.inh1=False;self.switcher=[]
 def handle_starttag(self,t,a):
  a=dict(a)
  if t in ['script','style']:self.hidden+=1
  if t=='html':self.lang=a.get('lang','')
  if t=='a':
   self.links.append(a.get('href',''))
   if 'wpml-ls-link' in a.get('class',''):self.switcher.append(a.get('href',''))
  if t=='img':self.images.append({'src':a.get('src',''),'alt':a.get('alt','')})
  if t=='h1':self.inh1=True
  if t=='link' and a.get('rel')=='canonical':self.canonical=a.get('href','')
  if t=='link' and a.get('hreflang'):self.alternates[a['hreflang']]=a.get('href','')
  if t=='meta' and a.get('name')=='description':self.description=a.get('content','')
 def handle_endtag(self,t):
  if t in ['script','style']:self.hidden-=1
  if t=='h1':self.inh1=False
 def handle_data(self,d):
  if not self.hidden and d.strip():
   self.text.append(d.strip())
   if self.inh1:self.h1.append(d.strip())
def fetch(entry):
 result={'id':entry['id'],'url':entry['url'],'issues':[]}
 try:
  r=urllib.request.urlopen(entry['url'],timeout=25);html=r.read().decode();p=Page();p.feed(html);result.update(status=r.status,final_url=r.url,lang=p.lang,h1=p.h1,canonical=p.canonical,hreflang=p.alternates,description=p.description)
  if not entry.get('source_page'):
   if not p.lang.startswith('ru'):result['issues'].append('wrong html language')
   # Exclude deliberate language-switch links, assets, WP admin links, phone/mail links.
   lt_links=[u for u in p.links if u not in p.switcher and re.search(r'/(?:paslaugos|patarimai|kontaktai|apie-mus)/',u) and not re.search(r'/ru/',u)]
   if lt_links:result['issues'].append({'lithuanian_content_links':sorted(set(lt_links))})
   result['untranslated']=sorted(set(x for x in p.text if re.search('[ąčęėįšųūž]',x,re.I) and not any(a in x for a in ['Sodų','Lietuvių','Juvelyrinis darbas'])))
   result['images']=p.images
  elif r.url!='http://juvelyrinisdarbas.local/ru/':result['issues'].append('source page redirect wrong')
 except Exception as e:result['issues'].append(str(e))
 return result
entries=json.loads((root/'project-files/ru/db-check.json').read_text())['urls']
with concurrent.futures.ThreadPoolExecutor(max_workers=3) as pool:results=list(pool.map(fetch,entries))
report={'checked':len(results),'issues':[r for r in results if r['issues']],'untranslated':sorted(set(x for r in results for x in r.get('untranslated',[]))),'results':results}
(root/'project-files/ru/http-check.json').write_text(json.dumps(report,ensure_ascii=False,indent=2)+'\n')
print(json.dumps({k:v for k,v in report.items() if k!='results'},ensure_ascii=False,indent=2))
