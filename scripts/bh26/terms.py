"""Offline triage only. No authority to send or to reject a candidate."""
import re
import unicodedata
from decimal import Decimal

def normalized(x):
    return ' '.join(unicodedata.normalize('NFKC',x).casefold().split())

def floor_value(raw):
    m=re.fullmatch(r'([0-9]{1,6}|[0-9]{1,3} [0-9]{3})([.,][0-9]{1,2})? ?(?:₽)?',normalized(raw))
    if not m:return None
    value=Decimal(m[1].replace(' ', '')+(m[2] or '').replace(',','.'))
    return value if value>0 else None

def quote(text):
    # Local evidence only. Never convert tax bases or log amounts.
    s=normalized(text[:16000])
    vat=re.findall(r'\b(?:без ндс|с ндс|включая ндс|ндс включен|ндс сверху|ндс)\b',s)
    tax=8 if vat else 0
    if len(vat)==1 and vat[0]=='без ндс':tax|=16
    if len(vat)==1 and vat[0] in ('с ндс','включая ндс','ндс включен'):tax|=32
    if re.search(r'налог|(?<![.\w])(?:gross|net)\b',s):tax|=64
    prices=list(re.finditer(r'(?<![\w.,-])([1-9]\d{2,5}|[1-9]\d? \d{3})\s*(?:₽|руб(?:лей|ля)?\.?|rub)\s*(?:/|в )\s*(?:час|ч|h)\b',s))
    if len(prices)==1:tax|=128
    if len(text)>16000 or re.search(r'\$|€|доллар|евро|\busd\b',s):return 'manual',None,tax
    if not prices:
        if re.search(r'₽|\bруб\w*|\brub\b|\d\s*[кk]\b|(?:ставк\w*|бюджет|рейт)\D{0,18}\d{3,}|\d{3,}\s*(?:/|в )\s*(?:ч|h)',s):
            return 'manual',None,tax
        return 'ask',None,tax
    if len(prices)!=1 or len(re.findall(r'₽|\bруб\w*|\brub\b',s))!=1:return 'manual',None,tax
    rate=prices[0]
    if re.search(r'\d\s*[-–—]\s*$|\bот\s*$|\d\s+(?:до|или)\s*$',s[:rate.start()]) or re.match(r'\s*[+–—-]',s[rate.end():]):return 'manual',None,tax
    amount=Decimal(rate[1].replace(' ',''))
    return ('manual' if tax&127 else 'numeric'),amount,tax

def rate_check(text,raw):
    floor=floor_value(raw)
    if floor is None:return 'profile_missing'
    state,price,_=quote(text)
    if state!='numeric':return state
    return 'below' if price<floor else 'nominal'

def review_terms(db, terms, now, digest, matching):
    # Re-evaluate latest versions, even when the roster changes. No raw rates persisted.
    rows=db.execute("""SELECT i.ref,i.mid,i.version,i.body FROM work_inbox i
      WHERE i.stage='stack_grade' AND i.stamp>=? AND i.stamp<? AND NOT EXISTS(
        SELECT 1 FROM work_inbox j WHERE j.ref=i.ref AND j.mid=i.mid AND j.version>i.version)
      ORDER BY i.stamp DESC,i.ref,i.mid LIMIT 501""",(now-14*86400,now)).fetchall()
    with db:
        db.execute("""CREATE TABLE IF NOT EXISTS work_terms(
          ref BLOB,mid INTEGER,version INTEGER,profile TEXT,slot INTEGER,flag TEXT,
          constraints INTEGER, PRIMARY KEY(ref,mid,version,profile))""")
        db.execute("DELETE FROM work_terms")
        if len(rows)>500:return
        for ref,mid,version,body in rows:
            event=digest(ref.hex()+'/'+str(mid)+'/'+str(version))
            keys=set(matching(body,event))
            evidence=quote(body)[2]
            for token,price,place,limits,stamp in terms:
                if digest('review/'+event+'/'+token) not in keys:continue
                flag=rate_check(body,price) if 0<=now-stamp<43200 else 'stale'
                restriction=evidence|int(bool(limits.strip()))|2*int(bool(place.strip()))|4*int(bool(re.search(
                    r'гражданств|локаци|географ|часов\w* пояс|резидент|офис|гибрид|только|строго',body,re.I)))
                db.execute('INSERT OR IGNORE INTO work_terms VALUES(?,?,?,?,?,?,?)',
                    (ref,mid,version,token,now,flag,restriction))
