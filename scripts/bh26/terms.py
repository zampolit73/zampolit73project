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

def rate_check(text,raw):
    amount=floor_value(raw)
    if amount is None:return 'profile_missing'
    s=normalized(text[:16000])
    if len(text)>16000 or re.search(r'ндс|налог|gross|net\b|\$|€|доллар|евро|\d\s*[-–—]\s*\d|\bот\s*\d|\d\s*\+',s):return 'manual'
    rates=re.findall(r'(?<![\w.,-])([1-9]\d{2,5}|[1-9]\d? \d{3})\s*(?:₽|руб(?:лей|ля)?\.?|rub)\s*(?:/|в )\s*(?:час|ч|h)\b',s)
    if not rates:
        if re.search(r'ставк\w*\s*(?:по договоренности|не указана|обсуждается)',s) and not re.search(r'\d{3}',s):return 'ask'
        return 'manual' if re.search(r'₽|руб|ставк|бюджет|\d{3,}|\d\s*[кk]\b',s) else 'ask'
    if len(rates)!=1 or len(re.findall(r'₽|руб\w*|\brub\b',s))!=1:return 'manual'
    return 'below' if Decimal(rates[0].replace(' ',''))<amount else 'nominal'

def review_terms(db, terms, now, digest, matching):
    # Re-evaluate latest versions, even when the roster changes. No raw rates persisted.
    rows=db.execute("""SELECT i.ref,i.mid,i.version,i.body FROM work_inbox i
      WHERE i.stage='stack_grade' AND i.stamp>=? AND NOT EXISTS(
        SELECT 1 FROM work_inbox j WHERE j.ref=i.ref AND j.mid=i.mid AND j.version>i.version)
      ORDER BY i.stamp DESC,i.ref,i.mid LIMIT 501""",(now-14*86400,)).fetchall()
    with db:
        db.execute("""CREATE TABLE IF NOT EXISTS work_terms(
          ref BLOB,mid INTEGER,version INTEGER,profile TEXT,slot INTEGER,flag TEXT,
          constraints INTEGER, PRIMARY KEY(ref,mid,version,profile))""")
        db.execute("DELETE FROM work_terms")
        if len(rows)>500:return
        for ref,mid,version,body in rows:
            event=digest(ref.hex()+'/'+str(mid)+'/'+str(version))
            keys=set(matching(body,event))
            for token,price,place,limits,stamp in terms:
                if digest('review/'+event+'/'+token) not in keys:continue
                flag=rate_check(body,price) if 0<=now-stamp<43200 else 'stale'
                restriction=int(bool(limits.strip()))|2*int(bool(place.strip()))|4*int(bool(re.search(
                    r'гражданств|локаци|географ|часов\w* пояс|резидент|офис|гибрид|только|строго',body,re.I)))
                db.execute('INSERT OR IGNORE INTO work_terms VALUES(?,?,?,?,?,?,?)',
                    (ref,mid,version,token,now,flag,restriction))
