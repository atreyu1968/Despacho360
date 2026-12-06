#!/usr/bin/env python3
"""Check QR URL encoding independently and decode the actual PDF symbol."""
import json
import subprocess
import tempfile
from pathlib import Path
from urllib.parse import urlparse,parse_qs
root=Path(__file__).resolve().parents[1]
def php(expr):
    return subprocess.check_output(["php","-r","require 'public/vf_qr.php'; "+expr],cwd=root)
url=php("echo vf_qr_test_url('89890001K','12345678&G33','01-01-2024','241.4');").decode()
assert url.startswith("https://prewww2.aeat.es/wlpl/TIKE-CONT/ValidarQR?")
assert "%26" in url
assert parse_qs(urlparse(url).query)=={"nif":["89890001K"],"numserie":["12345678&G33"],"fecha":["01-01-2024"],"importe":["241.4"]}
payload=php("echo json_encode(vf_demo_data());")
result=subprocess.check_output(["/usr/bin/python3",str(root/"ops/render_pdf.py")],input=payload,timeout=25)
with tempfile.TemporaryDirectory() as d:
    p=Path(d)/"demo.pdf";p.write_bytes(result)
    txt=subprocess.check_output(["pdftotext",str(p),"-"],text=True)
    assert "NO ES FACTURA FISCAL" in txt and "NO TRIBUTARIO" in txt
    assert "107,00 €" in txt
    subprocess.run(["pdftoppm","-r","200","-f","1","-l","1","-png","-singlefile",str(p),str(Path(d)/"demo")],check=True)
    decoded=subprocess.check_output(["zbarimg","--quiet","--raw",str(Path(d)/"demo.png")],text=True).strip()
    assert decoded=="DESPACHO360:SIMULACION:SIM-XML-000001:NO-REMITIR",decoded
print("OK: test URL encoding and QR decoded from the real PDF; no external request.")
