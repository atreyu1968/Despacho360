#!/usr/bin/env python3
"""Role and object authorization regression checks, exclusively against synthetic local data."""
import datetime as dt
import hashlib
import http.cookiejar
import json
import os
import re
import socket
import sqlite3
import subprocess
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request
from pathlib import Path
from zoneinfo import ZoneInfo
ROOT=Path(__file__).resolve().parents[1]
password="Synthetic-access-2026!"
def browser():
    return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
def request(b,p,data=None):
    try:
        with b.open(base+"?p="+p,data,timeout=15) as r:
            return r.status,r.read()
    except urllib.error.HTTPError as e:
        return e.code,e.read()
def get(b,p):
    return request(b,p)[1].decode()
def post(b,p,action,**fields):
    token=re.search(rb'name="csrf" value="([^"]+)"',request(b,p)[1]).group(1).decode()
    return request(b,p,urllib.parse.urlencode(dict(csrf=token,action=action,**fields)).encode())[1].decode()
with tempfile.TemporaryDirectory(prefix="despacho360-access-") as data:
    dbpath=Path(data)/"despacho.sqlite"
    sessions=Path(data)/"sessions";sessions.mkdir()
    h=subprocess.check_output(["php","-r","echo password_hash('Synthetic-access-2026!',PASSWORD_DEFAULT);"],text=True)
    env=dict(os.environ,DESPACHO_DATA_DIR=data,DESPACHO_ADMIN_HASH=h)
    subprocess.run(["php",str(ROOT/"public/index.php"),"health-check"],env=env,check=True)
    date=dt.datetime.now(ZoneInfo("Atlantic/Canary")).date()+dt.timedelta(days=2)
    while date.weekday()>4:date+=dt.timedelta(days=1)
    with sqlite3.connect(dbpath) as db:
        db.execute("PRAGMA foreign_keys=ON")
        db.executemany("INSERT INTO clients(id,name,email) VALUES(?,?,?)",[(1,"CLIENTE_FICTICIO_ALFA","alfa@example.invalid"),(2,"CLIENTE_FICTICIO_BETA","beta@example.invalid")])
        db.executemany("INSERT INTO staff(id,name,department) VALUES(?,?,?)",[(1,"Profesional A","Fiscal"),(2,"Profesional B","Laboral"),(3,"Recepción","Recepción"),(4,"Dirección","Dirección")])
        db.executemany("INSERT INTO portal_accounts(client_id,login,password_hash,enabled) VALUES(?,?,?,1)",[(1,"alfa@example.invalid",h),(2,"beta@example.invalid",h)])
        db.executemany("INSERT INTO team_accounts(staff_id,login,password_hash,role,enabled) VALUES(?,?,?,?,1)",[(i,f"staff{i}@example.invalid",h,role) for i,role in [(1,"Profesional"),(2,"Profesional"),(3,"Recepción"),(4,"Dirección")]])
        db.execute("INSERT INTO services(id,name,duration) VALUES(1,'Consulta',30)")
        for i,tag in [(1,"ALFA"),(2,"BETA")]:
            db.execute("INSERT INTO cases(id,client_id,staff_id,title,status,notes) VALUES(?,?,?,?,?,?)",(i,i,i,"EXP_PRIVADO_"+tag,"Abierto","NOTA_INTERNA_"+tag))
            db.execute("INSERT INTO case_tasks(id,case_id,staff_id,title,due,priority) VALUES(?,?,?,?,?,?)",(i,i,i,"TAREA_PRIVADA_"+tag,str(date),"Normal"))
            db.execute("INSERT INTO appointments(id,client_id,staff_id,service_id,starts,ends,status,mode,created) VALUES(?,?,?,?,?,?,?,?,?)",(i,i,i,1,str(date)+" 09:00",str(date)+" 09:30","Confirmada","Presencial",str(date)))
            db.execute("INSERT INTO documents(id,client_id,case_id,title,category,created) VALUES(?,?,?,?,?,?)",(i,i,i,"DOC_PRIVADO_"+tag,"Otro",str(date)))
            blob=b"%PDF-1.4\n"+tag.encode()+b"\n%%EOF\n"
            db.execute("INSERT INTO document_versions(id,document_id,version,filename,mime,bytes,sha256,content,created) VALUES(?,?,?,?,?,?,?,?,?)",(i,i,1,tag+".pdf","application/pdf",len(blob),hashlib.sha256(blob).hexdigest(),blob,str(date)))
            db.execute("INSERT INTO portal_shares(version_id,shared_at) VALUES(?,?)",(i,str(date)))
            db.execute("INSERT INTO document_requests(id,client_id,case_id,title,status) VALUES(?,?,?,?,?)",(i,i,i,"PETICION_PRIVADA_"+tag,"Pendiente"))
            db.execute("INSERT INTO finance_docs(id,client_id,case_id,kind,status,created,customer_name) VALUES(?,?,?,?,?,?,?)",(i,i,i,"Presupuesto","Presentado",str(date),tag))
            db.execute("INSERT INTO finance_lines(doc_id,description,quantity,unit_cents,tax_kind,tax_bp,withholding_bp,base_cents,tax_cents,withholding_cents) VALUES(?,?,?,?,?,?,?,?,?,?)",(i,"CONCEPTO_PRIVADO_"+tag,1,10000,"IGIC",700,0,10000,700,0))
    with socket.socket() as sock:
        sock.bind(("127.0.0.1",0));port=sock.getsockname()[1]
    base=f"http://127.0.0.1:{port}/"
    with tempfile.TemporaryFile() as logs:
        server=subprocess.Popen(["php","-d",f"session.save_path={sessions}","-S",f"127.0.0.1:{port}","-t",str(ROOT/"public")],env=env,stdout=logs,stderr=logs)
        try:
            admin=browser()
            for _ in range(50):
                try:get(admin,"home");break
                except OSError:time.sleep(.1)
            assert "Actividad del despacho" in post(admin,"home","login",password=password)
            anon=browser();a=browser();b=browser()
            assert "CLIENTE_FICTICIO_ALFA" in post(a,"portal","portal_login",email="alfa@example.invalid",password=password)
            assert "CLIENTE_FICTICIO_BETA" in post(b,"portal","portal_login",email="beta@example.invalid",password=password)
            staff=[browser() for _ in range(4)]
            for i,br in enumerate(staff,1):
                assert "Área de trabajo individual" in post(br,"team","team_login",email=f"staff{i}@example.invalid",password=password)
            # All restricted download routes must deny every non-administrative role.
            private=["download&version=1","portal-upload-download&id=1","finance-print&id=1","finance-pdf&id=1","case-pdf&id=1","contract-pdf&id=1","payment-pdf&id=1","margin-pdf","export-csv&kind=clients","export-xlsx&kind=clients","vf-demo-pdf","vf-correction-xml&scenario=difference","vf-test-xml","vf-fixture-xml","vf-queue-xml&id=1"]
            checks=0
            for br in [anon,a,b,*staff]:
                for route in private:
                    assert request(br,route)[0]==403,route
                    checks+=1
                for route in ["clients","staff","documents&client=1","finance&id=1","cases&id=1","audit","security","mail","assistant","portal-admin&client=1"]:
                    body=get(br,route)
                    assert "Bienvenido a Despacho360" in body,route
                    assert "NOTA_INTERNA_" not in body and "CONCEPTO_PRIVADO_" not in body
                    checks+=1
            for br,own,other,tag,foreign in [(a,1,2,"ALFA","BETA"),(b,2,1,"BETA","ALFA")]:
                for tab,marker in [("cases","EXP_PRIVADO_"),("documents","DOC_PRIVADO_"),("finance","CONCEPTO_PRIVADO_")]:
                    body=get(br,f"portal&tab={tab}&client={other}")
                    assert marker+tag in body and marker+foreign not in body
                    assert "NOTA_INTERNA_" not in body
                    checks+=1
                assert request(br,f"portal-download&version={own}")[0]==200
                assert request(br,f"portal-download&version={other}")[0]==404
                assert "Cita no disponible" in post(br,"portal","portal_cancel_appointment",appointment_id=other,confirm="yes")
                assert "Cita no disponible" in post(br,"portal","portal_reschedule",appointment_id=other,date=str(date),time="11:00")
                assert "Presupuesto no disponible" in post(br,"portal","portal_quote_decide",doc_id=other,decision="Aceptado",confirm="yes")
                assert "Solicitud documental no disponible" in post(br,"portal","portal_upload",request_id=other)
                checks+=6
            assert request(anon,"portal-download&version=1")[0]==403
            for i,br in enumerate(staff[:2],1):
                other=3-i;tag="ALFA" if i==1 else "BETA";foreign="BETA" if i==1 else "ALFA"
                body=get(br,"team")
                assert "EXP_PRIVADO_"+tag in body and "EXP_PRIVADO_"+foreign not in body
                assert "TAREA_PRIVADA_"+tag in body and "TAREA_PRIVADA_"+foreign not in body
                assert "Expediente no disponible" in post(br,"team","team_record_action",case_id=other,title="No permitido",minutes=10)
                assert "Expediente no disponible" in post(br,"team","team_case_progress",case_id=other,status="En tramitación")
                assert "Tarea no disponible" in post(br,"team","team_task",task_id=other,done="1")
                assert request(br,f"team-photo&id={other}")[0]==403
                checks+=6
            for br in staff[2:]:
                assert "Acceso restringido" in post(br,"team","team_task",task_id=1,done="1")
                assert "Acceso restringido" in post(br,"team","team_record_action",case_id=1,title="No permitido",minutes=10)
                checks+=2
            assert "CONCEPTO_PRIVADO_" not in get(staff[3],"team")
            assert "CLIENTE_FICTICIO_ALFA" not in get(staff[3],"team")
            for br in [anon,a,b,staff[0],staff[1],staff[3]]:
                assert request(br,"lookup&kind=clients")[0]==403
                checks+=1
            assert request(staff[2],"lookup&kind=clients")[0]==200
            assert request(staff[2],"lookup&kind=cases")[0]==403
            assert request(admin,"download&version=1",b"ignored=1")[0]==405
            assert request(a,"portal-download&version=1",b"ignored=1")[0]==405
            assert request(admin,"vf-correction-xml&scenario=difference")[0]==200
            assert request(admin,"vf-correction-xml&scenario=invalid")[0]==400
            assert request(admin,"vf-correction-xml&scenario=difference",b"ignored=1")[0]==405
            # Explicitly verify denied operations did not alter objects.
            with sqlite3.connect(dbpath) as db:
                assert db.execute("SELECT count(*) FROM appointments WHERE status='Confirmada'").fetchone()[0]==2
                assert db.execute("SELECT count(*) FROM finance_docs WHERE status='Presentado'").fetchone()[0]==2
                assert db.execute("SELECT sum(done) FROM case_tasks").fetchone()[0]==0
                assert db.execute("SELECT count(*) FROM case_actions").fetchone()[0]==0
                assert db.execute("SELECT count(*) FROM portal_uploads").fetchone()[0]==0
                db.execute("DELETE FROM portal_shares WHERE version_id=1")
                db.execute("UPDATE team_accounts SET enabled=0,revision=revision+1 WHERE staff_id=1")
                db.execute("UPDATE portal_accounts SET revision=revision+1 WHERE client_id=2")
            assert request(a,"portal-download&version=1")[0]==404
            assert "Correo de acceso" in get(staff[0],"team")
            assert "Correo de acceso" in get(b,"portal")
            assert "Acceso restringido" in post(staff[0],"team","team_task",task_id=1,done=1)
            # Validate positive audit attribution for allowed operations.
            assert "Operación guardada" in post(staff[1],"team","team_task",task_id=2,done=1)
            assert "Operación del portal registrada" in post(a,"portal","portal_quote_decide",doc_id=1,decision="Aceptado",confirm="yes")
            with sqlite3.connect(dbpath) as db:
                assert db.execute("SELECT actor_type,actor_id FROM audit WHERE action='team_task' ORDER BY id DESC LIMIT 1").fetchone()==("Personal",2)
                assert db.execute("SELECT actor_type,actor_id FROM audit WHERE action='portal_quote_decide' ORDER BY id DESC LIMIT 1").fetchone()==("Cliente",1)
                assert db.execute("SELECT actor_type FROM audit WHERE action='login'").fetchone()[0]=="Administrador"
            print(f"OK: {checks} role/object checks, restricted methods, unchanged objects after denials, revocation and actor attribution.")
        except BaseException:
            logs.seek(0,2);length=logs.tell();logs.seek(max(0,length-12000));print(logs.read().decode(errors="replace"));raise
        finally:
            server.terminate();server.wait(timeout=10)
