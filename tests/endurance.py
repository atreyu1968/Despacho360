"""Sustained mixed workload for the disposable multiprocess HTTP fixture."""
import concurrent.futures
import json
import os
import re
import statistics
import threading
import time
import urllib.parse
from pathlib import Path

def endurance(base, browser, get, prepare, submit, post, dbpath, server, today, date):
    import sqlite3
    # Reuse the isolated fixture; each worker has its own cookie jar.
    workers=6
    sessions=[browser() for _ in range(workers)]
    for b in sessions:
        assert "Actividad del despacho" in post(b,"home","login",password="Synthetic-load-2026!")
    rounds=80
    pause=float(os.environ.get('DESPACHO_ENDURANCE_PAUSE','0.75'))
    if not 0<=pause<=5:raise ValueError('Pause outside test bounds')
    gate=threading.Barrier(workers)
    observations=[]
    errors=[]
    lock=threading.Lock()
    stop=threading.Event()
    memory=[]
    def resources():
        # Sum RSS of the PHP process group; shared pages can be counted more than once.
        while not stop.is_set():
            rss=0;processes=0
            for entry in Path("/proc").iterdir():
                if not entry.name.isdigit():continue
                try:
                    stat=(entry/"stat").read_text().rsplit(")",1)[1].split()
                    if int(stat[2])!=server.pid:continue
                    status=(entry/"status").read_text()
                    match=re.search(r"^VmRSS:\s+(\d+)",status,re.M)
                    if match:rss+=int(match.group(1));processes+=1
                except (OSError,ValueError,IndexError):continue
            if processes:memory.append({"rss_kib":rss,"processes":processes})
            stop.wait(.25)
    def worker(i):
        b=sessions[i]
        routes=["home","clients&pg=2","cases&pg=2","agenda&pg=2","reports","finance&pg=2","tasks","lookup&kind=clients&q=5000"]
        # Each worker owns separate case and economic objects; no accidental conflict.
        case=10000-i
        document=10000-i
        gate.wait(timeout=15)
        local=[]
        for n in range(rounds):
            route=routes[(n+i)%len(routes)]
            started=time.perf_counter()
            body=get(b,route)
            assert b"Fatal error" not in body and b"Warning:" not in body,route
            if route.startswith("lookup"):
                assert len(json.loads(body)["items"])==1
            else:
                assert b"main-content" in body and b"Bienvenido a Despacho360" not in body,route
            local.append(("lectura",time.perf_counter()-started))
            if n%10==0:
                started=time.perf_counter()
                result=post(b,"cases&id="+str(case),"action_add",case_id=case,staff=(case-1)%20+1,title=f"Ensayo sostenido {i}-{n}",minutes=5)
                assert "Expediente actualizado" in result
                local.append(("actuacion",time.perf_counter()-started))
                started=time.perf_counter()
                result=post(b,"finance&id="+str(document),"finance_payment",doc_id=document,amount="1.00",paid_on=str(today),method="Transferencia",reference=f"ENSAYO-{i}-{n}")
                assert "Documento económico actualizado" in result
                local.append(("cobro",time.perf_counter()-started))
            time.sleep(pause)
        with lock:observations.extend(local)
    watcher=threading.Thread(target=resources,daemon=True)
    watcher.start();started=time.perf_counter()
    try:
        with concurrent.futures.ThreadPoolExecutor(max_workers=workers) as pool:
            jobs=[pool.submit(worker,i) for i in range(workers)]
            for job in jobs:job.result()
    finally:
        stop.set();watcher.join(timeout=3)
    duration=time.perf_counter()-started
    with sqlite3.connect(dbpath) as db:
        assert db.execute("SELECT count(*) FROM case_actions WHERE title LIKE 'Ensayo sostenido %'").fetchone()[0]==48
        assert db.execute("SELECT count(*),sum(amount_cents) FROM finance_payments WHERE reference LIKE 'ENSAYO-%'").fetchone()==(48,4800)
        assert not db.execute("PRAGMA foreign_key_check").fetchall()
        assert db.execute("PRAGMA quick_check").fetchone()[0]=="ok"
    def stats(values):
        values=sorted(v*1000 for v in values)
        return {"count":len(values),"median_ms":round(statistics.median(values),2),"p95_ms":round(values[max(0,(95*len(values)+99)//100-1)],2),"max_ms":round(values[-1],2)}
    result={"workers":workers,"rounds":rounds,"pause_seconds":pause,"duration_seconds":round(duration,2),"operations":len(observations),"errors":len(errors),"metrics":{k:stats([v for t,v in observations if t==k]) for k in ["lectura","actuacion","cobro"]},"rss_samples":len(memory),"rss_peak_kib":max((m["rss_kib"] for m in memory),default=None),"rss_first_kib":memory[0]["rss_kib"] if memory else None,"rss_last_kib":memory[-1]["rss_kib"] if memory else None}
    assert len(observations)==576
    assert duration>=rounds*pause
    print("ENDURANCE:",json.dumps(result,ensure_ascii=False))
    return result
