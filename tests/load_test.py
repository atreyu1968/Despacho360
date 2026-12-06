#!/usr/bin/env python3
"""Synthetic scale and concurrency test on an isolated local database, never on a deployed instance."""
import concurrent.futures
import csv
import datetime as dt
import http.cookiejar
import io
import json
import os
import re
import signal
import socket
import sqlite3
import subprocess
import tempfile
import threading
import time
import urllib.error
import urllib.parse
import urllib.request
from pathlib import Path
from zoneinfo import ZoneInfo
from endurance import endurance
ROOT=Path(__file__).resolve().parents[1]
metrics={}
def timed(name,fn):
    t=time.perf_counter()
    result=fn()
    metrics[name]={"seconds":round(time.perf_counter()-t,4)}
    if isinstance(result,bytes): metrics[name]["bytes"]=len(result)
    return result
def browser():
    return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
def get(b,p):
    with b.open(base+"?p="+p,timeout=45) as r:
        return r.read()
def prepare(b,p,action,**fields):
    token=re.search(rb'name="csrf" value="([^"]+)"',get(b,p)).group(1).decode()
    return urllib.parse.urlencode(dict(csrf=token,action=action,**fields)).encode()
def submit(b,p,payload):
    with b.open(base+"?p="+p,payload,timeout=45) as r:
        return r.read().decode()
def post(b,p,action,**fields):
    return submit(b,p,prepare(b,p,action,**fields))
def parallel(entries):
    barrier=threading.Barrier(len(entries))
    def request(entry):
        b,p,payload=entry
        barrier.wait(timeout=10)
        return submit(b,p,payload)
    with concurrent.futures.ThreadPoolExecutor(max_workers=len(entries)) as pool:
        return list(pool.map(request,entries))
with tempfile.TemporaryDirectory(prefix="despacho360-load-") as data:
    dbpath=Path(data)/"despacho.sqlite"
    sessions=Path(data)/"sessions";sessions.mkdir()
    env=dict(os.environ,DESPACHO_DATA_DIR=data,DESPACHO_ADMIN_HASH=subprocess.check_output(
        ["php","-r","echo password_hash('Synthetic-load-2026!',PASSWORD_DEFAULT);"],text=True))
    subprocess.run(["php",str(ROOT/"public/index.php"),"health-check"],env=env,check=True)
    today=dt.datetime.now(ZoneInfo("Atlantic/Canary")).date()
    past=today-dt.timedelta(days=150)
    def seed():
        with sqlite3.connect(dbpath) as db:
            db.execute("PRAGMA foreign_keys=ON")
            db.executemany("INSERT INTO clients(id,name,email,phone,tax_id) VALUES(?,?,?,?,?)",((i,f"Cliente sintético {i:05d}",f"test{i}@example.invalid","000000000",f"DEMO{i:05d}") for i in range(1,5001)))
            db.executemany("INSERT INTO staff(id,name,department) VALUES(?,?,?)",((i,f"Profesional sintético {i:02d}","Prueba") for i in range(1,21)))
            db.execute("INSERT INTO services(id,name,duration,price_cents) VALUES(1,'Consulta sintética',15,10000)")
            db.executemany("INSERT INTO cases(id,client_id,staff_id,title,status,due) VALUES(?,?,?,?,?,?)",((i,(i-1)%5000+1,(i-1)%20+1,f"Expediente sintético {i:05d}","Abierto",str(today)) for i in range(1,10001)))
            def appointments():
                for i in range(50000):
                    stamp=dt.datetime.combine(past+dt.timedelta(days=i//500),dt.time(9))+dt.timedelta(minutes=15*((i%500)//20))
                    yield (i+1,i%5000+1,i%20+1,1,stamp.strftime("%Y-%m-%d %H:%M"),(stamp+dt.timedelta(minutes=15)).strftime("%Y-%m-%d %H:%M"),"Realizada","Presencial",str(past))
            db.executemany("INSERT INTO appointments(id,client_id,staff_id,service_id,starts,ends,status,mode,created) VALUES(?,?,?,?,?,?,?,?,?)",appointments())
            db.executemany("INSERT INTO finance_docs(id,client_id,case_id,kind,status,created,customer_name) VALUES(?,?,?,?,?,?,?)",((i,(i-1)%5000+1,i,"Borrador de factura","Registrado",str(today),f"Cliente sintético {(i-1)%5000+1:05d}") for i in range(1,10001)))
            db.executemany("INSERT INTO finance_lines(doc_id,description,quantity,unit_cents,tax_kind,tax_bp,withholding_bp,base_cents,tax_cents,withholding_cents) VALUES(?,?,?,?,?,?,?,?,?,?)",((i,"Servicio",1,10000,"IGIC",700,0,10000,700,0) for i in range(1,10001)))
            db.executemany("INSERT INTO staff_costs(staff_id,hourly_cents) VALUES(?,?)",((i,3000) for i in range(1,20)))
            db.executemany("INSERT INTO case_actions(case_id,staff_id,at,title,minutes) VALUES(?,?,?,?,?)",((i,(i-1)%20+1,str(today),"Actuación",30) for i in range(1,10001)))
            db.executemany("INSERT INTO case_expenses(case_id,incurred_on,description,amount_cents) VALUES(?,?,?,?)",((i,str(today),"Coste directo",500) for i in range(1,10001)))
            db.executemany("INSERT INTO case_tasks(case_id,staff_id,title,due,priority,done) VALUES(?,?,?,?,?,?)",((i,(i-1)%20+1,"Tarea",str(today),"Normal",0) for i in range(1,10001)))
            db.execute("ANALYZE")
            assert not db.execute("PRAGMA foreign_key_check").fetchall()
    timed("seed",seed)
    with socket.socket() as sock:
        sock.bind(("127.0.0.1",0));port=sock.getsockname()[1]
    base=f"http://127.0.0.1:{port}/"
    env["PHP_CLI_SERVER_WORKERS"]="4"
    with tempfile.TemporaryFile() as logs:
        server=subprocess.Popen(["php","-d",f"session.save_path={sessions}","-S",f"127.0.0.1:{port}","-t",str(ROOT/"public")],env=env,stdout=logs,stderr=logs,start_new_session=True)
        try:
            admin=browser()
            for _ in range(100):
                try: get(admin,"home");break
                except OSError:time.sleep(.1)
            assert "Actividad del despacho" in post(admin,"home","login",password="Synthetic-load-2026!")
            for page in ["home","clients","clients&pg=2","cases","cases&pg=2","agenda","agenda&pg=2","agenda&date="+str(past),"reports","reports&pg=2","finance","finance&pg=2","tasks","tasks&pg=2&duepg=2","booking"]:
                body=timed(page,lambda page=page:get(admin,page))
                assert b"Fatal error" not in body and b"Warning:" not in body,page
                assert len(body)<4*1024*1024,(page,len(body))
            # Bounded selector results and minimal response fields; selected option is retained.
            def lookup(kind,**params):
                return json.loads(get(admin,"lookup&"+urllib.parse.urlencode(dict(kind=kind,**params))))
            first=lookup("clients")
            assert len(first["items"])==30 and first["more"]
            second=lookup("clients",pg=2)
            assert not ({x["id"] for x in first["items"]}&{x["id"] for x in second["items"]})
            chosen=lookup("clients",q="5000")
            assert [int(x["id"]) for x in chosen["items"]]==[5000]
            kept=lookup("clients",q="NO_EXISTE",selected=5000)
            assert len(kept["items"])==1 and int(kept["items"][0]["id"])==5000
            scoped=lookup("client-cases",client=1,selected=2)
            assert {int(x["id"]) for x in scoped["items"]}=={1,5001}
            assert all(set(x)=={"id","label"} for x in first["items"])
            try:
                get(browser(),"lookup&kind=clients")
                raise AssertionError("Anonymous lookup was accessible")
            except urllib.error.HTTPError as error:
                assert error.code==403
            for page in ["cases","agenda","reports","finance","tasks"]:
                assert len(get(admin,page))<150000,(page,"HTML still oversized")
            cases=get(admin,"cases").decode()
            assert "10000 registros" in cases and "página 1 de 200" in cases
            assert len(re.findall(r'EXP-\d{6}',cases))==50
            agenda=get(admin,"agenda").decode()
            assert "50000 registros" in agenda and "página 1 de 1000" in agenda
            assert len(re.findall(r'id="cita-\d+"',agenda))==50
            assert 'id="cita-1"' in get(admin,"agenda&appointment=1").decode()
            report=timed("margin_csv",lambda:get(admin,"export-csv&kind=margin"))
            records=list(csv.reader(io.StringIO(report.decode("utf-8-sig")),delimiter=";"))
            assert len(records)==10001
            assert records[1][4]=="Incompleto" and records[1][6]=="Sin estimar"
            assert records[2][4]=="15,00 €" and records[2][6]=="80,00 €",records[2]
            # Test actual overlapping requests on independent HTTP sessions and multiple PHP workers.
            date=today+dt.timedelta(days=2)
            while date.weekday()>4:date+=dt.timedelta(days=1)
            entries=[]
            for i in range(8):
                b=browser()
                payload=prepare(b,"booking","public_book",staff=1,service=1,date=str(date),time="09:00",mode="Presencial",name=f"Reserva sintética {i}",email=f"race{i}@example.invalid",phone="000000000",consent="yes")
                entries.append((b,"booking",payload))
            results=timed("eight_concurrent_bookings",lambda:parallel(entries))
            assert sum("Solicitud registrada" in r for r in results)==1
            assert sum("Franja ocupada" in r for r in results)==7
            # Two authenticated independent sessions compete to collect the same full outstanding balance.
            entries=[]
            for _ in range(2):
                b=browser()
                assert "Actividad del despacho" in post(b,"home","login",password="Synthetic-load-2026!")
                entries.append((b,"finance&id=1",prepare(b,"finance&id=1","finance_payment",doc_id=1,amount="107",paid_on=str(today),method="Transferencia")))
            results=timed("two_concurrent_payments",lambda:parallel(entries))
            assert sum("Documento económico actualizado" in r for r in results)==1
            assert sum("no superar el pendiente" in r for r in results)==1
            with sqlite3.connect(dbpath) as db:
                assert db.execute("SELECT count(*) FROM appointments WHERE starts=? AND staff_id=1",(str(date)+" 09:00",)).fetchone()[0]==1
                assert db.execute("SELECT sum(amount_cents) FROM finance_payments WHERE doc_id=1").fetchone()[0]==10700
                assert db.execute("PRAGMA quick_check").fetchone()[0]=="ok"
                assert not db.execute("PRAGMA foreign_key_check").fetchall()
            if os.environ.get("DESPACHO_ENDURANCE")=="1":
                result=endurance(base,browser,get,prepare,submit,post,dbpath,server,today,date)
                (ROOT/"endurance-results.json").write_text(json.dumps(result,indent=2))
            print(json.dumps({"dataset":{"clients":5000,"staff":20,"appointments":50000,"cases":10000,"finance_docs":10000,"tasks":10000},"metrics":metrics,"concurrency":{"bookings":"1 accepted / 7 rejected","payments":"1 accepted / 1 rejected"}},ensure_ascii=False,indent=2))
            if os.environ.get("GITHUB_ACTIONS")=="true":
                (ROOT/"load-results.json").write_text(json.dumps(metrics,indent=2))
        except BaseException:
            logs.seek(0,2);length=logs.tell();logs.seek(max(0,length-16000));print(logs.read().decode(errors="replace"));raise
        finally:
            os.killpg(server.pid,signal.SIGTERM)
            server.wait(timeout=10)
