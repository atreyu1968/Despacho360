#!/usr/bin/env python3
"""Exercise the actual Nginx/FPM deployment on an isolated disposable CI runner."""
import http.cookiejar
import os
import re
import subprocess
import urllib.parse
import urllib.request
from pathlib import Path
assert os.environ.get("GITHUB_ACTIONS")=="true", "Disposable CI runner only"
assert os.geteuid()==0, "Root on isolated CI runner required"
base="http://127.0.0.1:8080/"
password="CI-only-Despacho360-2026!"
db="/var/lib/despacho360/despacho.sqlite"
def browser():
    return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
def get(b,page):
    with b.open(base+"?p="+page,timeout=15) as response:
        return response.read().decode()
def post(b,page,action,**fields):
    token=re.search(r'name="csrf" value="([^"]+)"',get(b,page)).group(1)
    data=urllib.parse.urlencode(dict(csrf=token,action=action,**fields)).encode()
    return b.open(base+"?p="+page,data,timeout=15).read().decode()
def run(*args,**kwargs):
    return subprocess.check_output(args,text=True,**kwargs)
def query(sql):
    return run("sqlite3","-batch","-bail",db,sql).strip()
b=browser()
assert "Bienvenido a Despacho360" in get(b,"home")
assert "Actividad del despacho" in post(b,"home","login",password=password)
assert "Registro guardado" in post(b,"clients","client",name="Cliente CI original")
assert "Cliente CI original" in get(b,"clients")
assert "Comprobaciones de instalación" in get(b,"readiness")
assert "Documento" not in get(browser(),"readiness") or "Bienvenido a Despacho360" in get(browser(),"readiness")
for route in ["vf-demo-pdf","export-xlsx&kind=clients"]:
    with b.open(base+"?p="+route,timeout=40) as r:
        content=r.read()
        assert content.startswith(b"%PDF-" if route=="vf-demo-pdf" else b"PK")
print("OK: actual Nginx/FPM login, client creation, PDF and Excel downloads.")
run("bash","/opt/despacho360/backup.sh")
backup=max(Path("/var/backups/despacho360").glob("despacho-*.sqlite"),key=lambda p:p.stat().st_mtime)
run("sha256sum","-c",str(backup)+".sha256")
assert "Registro guardado" in post(b,"clients","client",name="Cliente CI posterior")
assert query("SELECT count(*) FROM clients;")=="2"
# Test an actual fast-forward using the trusted local git origin, isolated from GitHub.
source=run("git","-C","/opt/despacho360","remote","get-url","origin").strip()
assert Path(source).is_dir() and source.startswith("/tmp/despacho360-ci-")
old=run("git","-C","/opt/despacho360","rev-parse","HEAD").strip()
run("git","-C",source,"-c","user.name=CI","-c","user.email=ci@example.invalid","commit","--allow-empty","-m","CI update fixture")
run("bash","/opt/despacho360/update.sh")
assert run("git","-C","/opt/despacho360","rev-parse","HEAD").strip()!=old
assert query("SELECT count(*) FROM clients;")=="2"
assert "Cliente CI posterior" in get(b,"clients")
print("OK: actual maintenance and fast-forward update preserved data.")
# Restore the earlier backup, ensure old session invalidated and integrations disabled.
run("bash","/opt/despacho360/restore.sh",str(backup),input="RESTAURAR\n")
assert query("SELECT count(*) FROM clients;")=="1"
assert query("SELECT name FROM clients;")=="Cliente CI original"
assert query("SELECT enabled FROM mail_config;")=="0"
assert query("SELECT enabled FROM ai_settings;")=="0"
assert "Bienvenido a Despacho360" in get(b,"home")
assert "Actividad del despacho" in post(b,"home","login",password=password)
assert "Cliente CI original" in get(b,"clients")
assert "Cliente CI posterior" not in get(b,"clients")
print("OK: actual backup/restore, data rollback, integration suspension and session revocation.")
