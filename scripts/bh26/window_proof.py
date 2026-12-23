"""Read-only proof of a fixed interval. No live flags, sends or cursor writes."""

def coverage(db, account, cutoff):
    # Closed boundaries are half-open. A dialog preview is never a proof.
    anchor, seed, size = {'n':(1797976800,1798029900,89),'l':(1797992100,1798029000,75)}[account]
    expected={r[0] for r in db.execute('SELECT ref FROM progress WHERE ts=?',(anchor,))}
    peers={r:(forum,floor) for r,forum,floor in db.execute('SELECT ref,forum,floor FROM work_peer')}
    if len(expected)!=size or expected!=set(peers):
        return [-1]
    forums={ref for ref,(is_forum,_) in peers.items() if is_forum}
    if not forums:return [-2]
    def window(start,end):
        def rows(fields,table,key='stop'):
            return db.execute('SELECT '+fields+' FROM '+table+' WHERE '+key+'=?',(end,)).fetchall()
        main=dict(rows('ref,done','progress','ts'))
        complete={k for k,v in main.items() if v==1}
        inventory={r:(n,d,c) for r,n,d,c in rows('ref,total,dated,complete','topics')}
        conflicts=set(rows('ref','topic_conflict'))
        index={(r,t):d for r,t,d in rows('ref,topic,dated','topic_index')}
        probes={(r,t):(done,seen) for r,t,done,seen in rows('ref,topic,done,seen','topic_probe')}
        history=set(rows('ref,topic','topic_history'))
        proved=set()
        for ref in forums:
            marks=[d for (k,_),d in index.items() if k==ref]
            if marks and inventory.get(ref)==(len(marks),sum(marks),1) and (ref,) not in conflicts:
                proved.add(ref)
        outstanding=sum(probes.get(i,(0,0))[0]!=1 for i in index)
        mismatch=len(history-index.keys())+sum(v[1]>0 and i not in history for i,v in probes.items())
        compatible=(set(main)==expected==complete and proved==forums==inventory.keys()
                    and all(r in forums for r,_ in index) and probes.keys()==index.keys()
                    and not outstanding and not mismatch and not conflicts)
        # Older archive checks may lack persisted bodies. Only count windows
        # created after durable ingestion and covered by the bootstrap range.
        prior=max(seed,start)
        gap=sum(floor<prior for _,floor in peers.values())
        valid=(compatible and 1798054200<=end<=cutoff and 1797969600<=start<end
               and not gap and not db.execute("SELECT 1 FROM work_pending LIMIT 1").fetchone())
        return [start,end,len(complete & expected),len(proved),len(forums),len(index),outstanding,mismatch,gap,int(valid)]
    windows=db.execute('SELECT start,stop FROM bhwindows WHERE stop<=? ORDER BY stop DESC LIMIT 3',(cutoff,)).fetchall()
    if not windows:return [-3]
    checks=[window(a,b) for a,b in windows]
    # Conservative count. Never skip a broken window to join two good ones.
    consecutive=0
    for i,entry in enumerate(checks):
        if not entry[-1] or (i and entry[1]!=checks[i-1][0]):break
        consecutive+=1
    return checks[0]+[consecutive]
