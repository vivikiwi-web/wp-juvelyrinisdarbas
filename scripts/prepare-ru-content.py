#!/usr/bin/env python3
"""Build reviewed Russian translation payloads without changing WordPress."""
import copy
import html
import json
from pathlib import Path
import re
import gettext
from urllib.parse import quote,unquote

ROOT=Path(__file__).resolve().parents[1]
DIR=ROOT/'project-files/ru'
source=json.loads((DIR/'source.json').read_text())
with (ROOT/'languages/jd-interface-ru_RU.mo').open('rb') as catalog_file:
    catalog=gettext.GNUTranslations(catalog_file)
strings={key.split('\x04',1)[-1]:value for key,value in catalog._catalog.items() if isinstance(key,str) and key}
def translate(text):
    # One pass, longest exact Lithuanian phrases first; never translate keys/IDs.
    pattern='|'.join(re.escape(s) for s in sorted(strings,key=len,reverse=True))
    return re.sub(pattern,lambda m:strings[m.group()],text)
def blocks(path):
    out={}
    for block in (DIR/path).read_text().split('@@')[1:]:
        header,body=block.split('\n',1);pid,title,slug=header.split('\t')
        out[int(pid)]=dict(title=title,slug=slug,content=body.strip())
    return out
articles=blocks('articles.txt');services=blocks('services.txt')
def slugify(text):
    letters=dict(zip('абвгдеёжзийклмнопрстуфхцчшщъыьэюя',['a','b','v','g','d','e','yo','zh','z','i','y','k','l','m','n','o','p','r','s','t','u','f','h','ts','ch','sh','sch','','y','','e','yu','ya']))
    return re.sub(r'-+','-',re.sub(r'[^a-z0-9]+','-',''.join(letters.get(c,c) for c in text.lower()))).strip('-')
def description(text):
    plain=html.unescape(re.sub('<[^>]+>','',text)).strip()
    return plain if len(plain)<=158 else plain[:155].rsplit(' ',1)[0].rstrip('.,:;')+'…'
products={}
for line in (DIR/'products.tsv').read_text().splitlines():
    sku,name,detail=line.split('\t');products[sku]=(name,detail)
page_slugs={10:'glavnaya',21:'izbrannoe',358:'o-nas',544:'kontakty',757:'glavnaya-kontent',758:'sovety',1677:'uslugi',1684:'glavnaya-otzyvy',1292:'zapros-ob-izdelii'}
page_seo={
10:('Ювелир в Вильнюсе: изготовление и ремонт','Изготовление и ремонт ювелирных изделий в Вильнюсе. Посмотрите модели колец, серёг и подвесок или обратитесь по поводу ремонта украшения.'),
358:('О мастерской в Вильнюсе','Мастерская Juvelyrinis darbas в Вильнюсе. Индивидуальное изготовление украшений, ремонт изделий и обсуждение вашей идеи с ювелиром.'),
544:('Контакты: ювелир в Вильнюсе','Свяжитесь с Juvelyrinis darbas: Sodų g. 22, Вильнюсский автовокзал, 1-й этаж. Телефон, электронная почта и время работы мастерской.'),
758:('Советы ювелира','Советы по выбору колец, серёг и подвесок, индивидуальному изготовлению и ремонту украшений. Полезные статьи мастерской в Вильнюсе.'),
1677:('Услуги ювелира в Вильнюсе','Индивидуальное изготовление и ремонт украшений, изменение размера колец, ремонт металлических оправ и микроплазменная сварка в Вильнюсе.')}
reviews=[
'Мы хотели простое украшение с личным смыслом и пришли с несколькими идеями. Было приятно спокойно обсудить форму, размер и детали. Особенно понравилась возможность высказать пожелания и вместе искать подходящее решение. Теперь украшение напоминает о важном семейном событии.',
'Я обратился по поводу размера кольца, которое давно не носил. Сначала мы обсудили возможные изменения и все мои вопросы. Ценю понятное общение и внимание к самому изделию. Приятно снова вспомнить об украшении, долго лежавшем в шкатулке.',
'Обручальные кольца мы выбирали без спешки. Представления о внешнем виде различались, и разговор помог определить главное. Понравилось внимание к ежедневному удобству и небольшим деталям. Мы хотели сдержанный личный выбор на каждый день.',
'Порванная цепочка была мне дорога из-за воспоминаний. Хотелось понять, можно ли её восстановить и как будет выглядеть соединение. Я смог задать вопросы и обсудить ожидания. В таких ситуациях важно спокойное и внимательное общение.',
'С повреждённой металлической оправой я не знал, с чего начать. Обратившись, смог объяснить проблему и обсудить, что показать мастеру. Понравился предметный разговор о моём случае и дальнейших шагах. Ценю внимание к вопросу.',
'Я искал подарок с личным смыслом. Мы начали с небольшой идеи и обсудили, как выразить её в украшении. Понравилась возможность выбрать сдержанные детали и поговорить об общем виде. Само обсуждение стало приятной частью подготовки подарка.']
def translate_shortcodes(content,pid):
    def items(m):
        rows=json.loads(unquote(m.group(1)))
        for i,row in enumerate(rows):
            for key in ('title','text'):
                if key in row:row[key]=reviews[i] if pid==1684 and key=='text' else translate(row[key])
        return 'items="'+quote(json.dumps(rows,ensure_ascii=False,separators=(',',':')),safe='')+'"'
    content=re.sub(r'items="([^"]*)"',items,content)
    return translate(content)
payload=[]
for p in source['posts']:
    if p['status']=='draft':continue # Unused English demo returns-policy draft is not site content.
    base=dict(source_id=p['id'],type=p['type'],status=p['status'],title=translate(p['title']),slug=page_slugs.get(p['id'],p['slug']),content=p['content'],excerpt=translate(p['excerpt']))
    if p['type']=='product':
        name,detail=products[p['sku']]
        prefix=next(ru for lt,ru in [('Vestuviniai žiedai','Обручальные кольца'),('Vestuvinis žiedas','Обручальное кольцо'),('Sužadėtuvių žiedas','Помолвочное кольцо'),('Vardiniai pakabukai','Именные подвески'),('Žiedas','Кольцо'),('Auskarai','Серьги'),('Pakabukas','Подвеска')] if p['title'].startswith(lt))
        title=f'{prefix} «{name}»'
        body=f'<p>{html.escape(title)}. {html.escape(detail)}</p>'
        body+='<p>Материал, размеры, возможные изменения и цену уточним в ответе на ваш запрос. На фотографии показан внешний вид модели.</p>'
        if p['data']['meta_data']:
            ring=p['title'].startswith(('Žiedas','Vestuvin','Sužadėtuvių'))
        body+='<p>'+('Укажите желаемый размер кольца' if ring else 'Укажите желаемые размеры')+' и важные для вас вопросы. Если нужен другой вариант, опишите желаемый цвет, акценты или другие изменения.</p>'
        if p['sku'] in ('JD-0068','JD-0072'):body+='<p>На фотографии видна цепочка. Входит ли она в предложение, уточним в ответе на запрос.</p>'
        if p['sku']=='JD-0086':body+='<p>Карточка представляет одну модельную группу. Укажите в запросе интересующую пару и размер.</p>'
        if p['sku'] in ('JD-0062','JD-0069'):body+='<p>Укажите точное написание желаемого имени в запросе.</p>'
        if '/paslaugos/individuali-gamyba/' in p['content']:body+='<p><a href="/paslaugos/individuali-gamyba/">Подробнее об индивидуальном изготовлении украшений</a>.</p>'
        base.update(title=title,slug=slugify(prefix+' '+name)+'-'+p['sku'].lower(),content=body,excerpt=detail+' Уточните детали модели и индивидуального заказа в запросе.',sku=p['sku'])
        base['seo']=dict(title=title+' | Juvelyrinis darbas',description=description(title+'. '+detail+' Обсудите заказ с ювелиром в Вильнюсе.'),focus=prefix.lower()+' в Вильнюсе')
    elif p['id'] in articles:
        base.update(articles[p['id']]);base['excerpt']=''
        base['seo']=dict(title=base['title']+' | Juvelyrinis darbas',description=description(re.sub(r'</p>.*','',base['content'],flags=re.S)),focus=base['title'].rstrip('?').lower())
    elif p['id'] in services:
        tr=services[p['id']];base.update(title=tr['title'],slug=tr['slug'])
        content=p['content'].replace(p['title'],tr['title'])
        content=re.sub(r'<p class="jd-service-back">.*?(?=\[/vc_column_text\])',lambda m:tr['content'],content,count=1,flags=re.S)
        base['content']=translate_shortcodes(content,p['id'])
        base['seo']=dict(title=tr['title']+' в Вильнюсе | Juvelyrinis darbas',description=description(re.sub(r'^.*?</p>','',tr['content'],count=1,flags=re.S).split('</p>')[0]),focus=tr['title'].lower()+' в Вильнюсе')
    else:
        base['content']=translate_shortcodes(p['content'],p['id'])
        if p['id'] in page_seo:
            title,desc=page_seo[p['id']];base['seo']=dict(title=title+' | Juvelyrinis darbas',description=desc,focus=title.lower())
        else:base['seo']=dict(title=base['title']+' | Juvelyrinis darbas',description='',focus='')
    if p['type']=='wpcf7_contact_form':
        props=copy.deepcopy(p['form_properties'])
        def rec(value):
            if isinstance(value,str):return translate(value)
            if isinstance(value,list):return [rec(v) for v in value]
            if isinstance(value,dict):return {k:rec(v) for k,v in value.items()}
            return value
        base['form_properties']=rec(props)
    base['images']=[]
    for i,img in enumerate(p['images']):base['images'].append(dict(source_id=img['id'],title=base['title'],alt=base['title']+(' — другой ракурс' if i else '')))
    payload.append(base)
terms=[]
for t in source['terms']:
    name=translate(t['name']);label=name
    seo=dict(title=label+' в Вильнюсе | Juvelyrinis darbas',description=f'{label} в каталоге Juvelyrinis darbas. Посмотрите модели и обсудите индивидуальное изготовление с ювелиром в Вильнюсе.',focus=label.lower()+' в Вильнюсе') if t['taxonomy']=='product_cat' else dict(title=label+' | Juvelyrinis darbas',description='',focus='')
    terms.append(dict(source_id=t['id'],source_tt_id=t['tt_id'],taxonomy=t['taxonomy'],name=name,slug=slugify(name),description=translate(t['description']),parent=t['parent'],seo=seo))
plan=dict(posts=payload,terms=terms,source_sha256=__import__('hashlib').sha256((DIR/'source.json').read_bytes()).hexdigest(),excluded_drafts=[14])
assert len([p for p in payload if p['type']=='product'])==95
assert len(articles)==16 and len(services)==5
(DIR/'plan.json').write_text(json.dumps(plan,ensure_ascii=False,indent=2)+'\n')
print('Prepared',len(payload),'objects and',len(terms),'terms; no WordPress writes.')
