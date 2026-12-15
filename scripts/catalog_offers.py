from html.parser import HTMLParser
from urllib.parse import urlsplit
from urllib import robotparser
from pathlib import Path
from decimal import Decimal
import re,os,base64,sys,datetime,json,ssl,hashlib,tempfile,urllib.request,urllib.error,time
ALLOWED={'mamazhanna.ru':'/catalog/avtokresla/avtokresla_gruppa_0_0_13_kg/','lapsi.ru':'/catalog/goods/','mommart.ru':'/catalog/avtokresla/'}
def target(url):
    p=urlsplit(url)
    prefix=ALLOWED.get(p.netloc)
    if not (prefix and p.scheme=='https' and p.path.startswith(prefix) and not p.query and not p.fragment and re.fullmatch(r'/[a-zA-Z0-9/_-]{12,260}/',p.path) and '//' not in p.path):
        raise ValueError('not a supported product')
    return p.netloc
class Product(HTMLParser):
    def __init__(self):
        super().__init__();self.capture=False;self.ld=[];self.parts=[]
    def handle_starttag(self,tag,attrs):
        if tag=='script':
            self.capture=(dict(attrs).get('type') or '').lower().strip()=='application/ld+json'
            self.parts=[]
    def handle_data(self,data):
        if self.capture:self.parts.append(data)
    def handle_endtag(self,tag):
        if tag=='script' and self.capture:
            self.capture=False
            try:self.ld.append(json.loads(''.join(self.parts)))
            except (ValueError,RecursionError):pass
def products(item):
    if isinstance(item,list):
        for part in item:yield from products(part)
    elif isinstance(item,dict):
        if item.get('@type')=='Product':yield item
        if '@graph' in item:yield from products(item['@graph'])
def parse(html,url):
    host=target(url)
    parser=Product();parser.feed(html);parser.close()
    found=[]
    for obj in products(parser.ld):
        o=obj.get('offers')
        if not isinstance(o,dict) or o.get('@type')!='Offer' or o.get('priceCurrency')!='RUB':continue
        u=o.get('url') or obj.get('url')
        if not isinstance(u,str):continue
        if u.rstrip('/')!=url.rstrip('/') and not(host=='lapsi.ru' and re.fullmatch(re.escape(url)+r'[0-9]+/',u)):continue
        av=o.get('availability')
        if not isinstance(av,str) or not re.fullmatch(r'https?://schema\.org/(InStock|OutOfStock|SoldOut|Discontinued)',av):continue
        raw=str(o.get('price'))
        if not re.fullmatch(r'[0-9]{3,7}(?:\.0{1,2})?',raw):continue
        price=int(Decimal(raw))
        if not 500<=price<=1500000:continue
        title=' '.join(str(obj.get('name') or '').split())[:160]
        if not title:continue
        entry=dict(price=price,stock=av.endswith('/InStock'),title=title,version=u)
        # Accept only an explicit, unambiguous product/offer SKU. Never infer it from the URL.
        skus={str(s).strip() for s in (obj.get('sku'),o.get('sku')) if s is not None}
        if len(skus)==1:
            sku=next(iter(skus))
            if re.fullmatch(r'[0-9]{6,18}',sku):entry['sku']=sku
        found.append(entry)
    if len(found)!=1:raise ValueError('no unique matching product')
    return found[0]
# Daily public product checks. No authentication or customer data in requests.
class StopRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self,*args,**kwargs):return None
agent='FamilyCatalog/1.0'
client=urllib.request.build_opener(StopRedirect)
def fetch(url,robots=False):
    req=urllib.request.Request(url,headers={'User-Agent':agent,'Accept':'text/plain' if robots else 'text/html','Accept-Encoding':'identity'})
    with client.open(req,timeout=12) as page:
        if page.status!=200:raise ValueError('unavailable')
        if not robots and page.headers.get_content_type()!='text/html':raise ValueError('unsupported type')
        limit=256000 if robots else 4200000
        raw=page.read(limit+1)
        if len(raw)>limit:raise ValueError('size')
        return raw.decode('utf-8-sig')
def today():return int(time.time())
def refresh(urls,previous,get=fetch,pause=time.sleep):
    data={}; groups={}
    for url in urls:groups.setdefault(target(url),[]).append(url)
    for host,items in groups.items():
        rules=robotparser.RobotFileParser()
        try:rules.parse(get('https://'+host+'/robots.txt',True).splitlines())
        except (urllib.error.HTTPError,) as ex:
            if ex.code==404:rules.parse([])
            else:continue
        except Exception:continue
        delay=max(2,rules.crawl_delay(agent) or 0)
        errors=0
        for url in items:
            if not rules.can_fetch(agent,url) or delay>45:continue
            pause(delay)
            try:
                fresh=parse(get(url),url)
            except urllib.error.HTTPError as ex:
                if ex.code in (401,403,429,503):break
                continue
            except (OSError,TimeoutError):
                errors+=1
                if errors>=3:break
                continue
            except Exception:continue
            errors=0
            then=previous.get(url) or {}
            fresh['at']=today()
            if then.get('version')==fresh['version'] and then.get('title')==fresh['title'] and then.get('sku')==fresh.get('sku'):
                if (then.get('price'),then.get('stock'))!=(fresh['price'],fresh['stock']):
                    fresh.update(was=then.get('price'),before=then.get('stock'),changed=fresh['at'])
                elif fresh['at']-int(then.get('changed',0))<604800:
                    for k in ['was','before','changed']:fresh[k]=then[k]
            data[url]=fresh
    return data
def merge(urls,old,success):
    stamp=today()
    entries={}
    for url in urls:
        if url in success:entries[url]=success[url]
        elif url in old:entries[url]={**old[url],'failed':True}
    return dict(at=stamp,entries=entries,verified=len(success),count=len(urls))
def read_targets(folder):
    # Only a dedicated manifest is used. The application owns the private release.
    release=json.loads((folder/'release.json').read_bytes())
    html=release['html'].encode('utf-8')
    if hashlib.sha256(html).hexdigest()!=release['sha256']:raise ValueError('release checksum mismatch')
    match=re.search(rb'<script type="application/json" id="sources8">([^<>]+)</script>',html)
    if not match:return []
    rows=json.loads(match[1])
    if len(rows)>60:raise ValueError('unexpected count')
    urls=list(dict.fromkeys(row[3] for row in rows))
    for url in urls:target(url)
    return urls
def run(folder,mode):
    if not (folder/'release.json').is_file():return
    urls=read_targets(folder)
    if not urls:
        print('CATALOG_OFFERS=no_manifest');return
    profile=hashlib.sha256(('\n'.join(urls)).encode()).hexdigest()
    cache=folder/'offers-v1.json'
    try:old=json.loads(cache.read_bytes())
    except (OSError,ValueError):old={}
    if mode=='--summary':
        print('CATALOG_OFFERS checked={} total={} mode={}'.format(old.get('verified',0),len(urls),'current' if profile==old.get('profile') else 'pending'));return
    if mode=='--initial' and profile==old.get('profile') and today()-old.get('at',0)<43200:return
    prev=old.get('entries',{})
    success=refresh(urls,prev)
    result=merge(urls,prev,success)
    result['profile']=profile
    if urls!=read_targets(folder):raise ValueError('catalog changed')
    with tempfile.NamedTemporaryFile(dir=folder,mode='w',encoding='utf-8',delete=False) as out:
        json.dump(result,out,ensure_ascii=False,separators=(',',':'))
        out.flush()
        os.fsync(out.fileno())
    os.replace(out.name,cache)
    print('CATALOG_OFFERS checked={} total={}'.format(len(success),len(urls)))
if __name__=='__main__':
    try:run(Path(sys.argv[1]),sys.argv[2] if len(sys.argv)>2 else '--daily')
    except Exception:
        print('CATALOG_OFFERS=check_failed')
        sys.exit(1)
