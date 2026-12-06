#!/usr/bin/env python3
"""Verify local PDF renderer, Spanish accents, totals, escaping and pagination."""
import json
import subprocess
import tempfile
from pathlib import Path
root=Path(__file__).resolve().parents[1]
payload={"office":"Despacho Atlántico","title":"Presupuesto de demostración","warning":"DOCUMENTO INTERNO — NO VÁLIDO COMO FACTURA FISCAL","details":["Cliente ficticio: Gestión y Formación","Texto literal: <b> & prueba"],"columns":["Concepto","Cant.","Base","Impuesto","Retención","Total"],"rows":[[f"Servicio de asesoramiento {i+1}","1","100,00 €","IGIC 7,00 €","0,00 €","107,00 €"] for i in range(90)],"summary":["Total: 9.630,00 €"]}
result=subprocess.run(["/usr/bin/python3",str(root/"ops/render_pdf.py")],input=json.dumps(payload,ensure_ascii=False).encode(),capture_output=True,check=True,timeout=25).stdout
assert result.startswith(b"%PDF-")
with tempfile.TemporaryDirectory() as d:
    p=Path(d)/"demo.pdf";p.write_bytes(result)
    text=subprocess.check_output(["pdftotext","-layout",str(p),"-"],text=True)
    assert "Despacho Atlántico" in text
    assert "NO VÁLIDO COMO FACTURA FISCAL" in text
    assert "<b> & prueba" in text
    assert "9.630,00 €" in text
    assert "asesoramiento 90" in text
    assert text.count("\f")>=2
print("OK: PDF local, texto Unicode, etiquetas escapadas, importes y varias páginas.")
