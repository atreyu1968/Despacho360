#!/usr/bin/env python3
"""Verify workbook can be opened and preserves numeric values and literal text."""
import io
import json
import subprocess
from pathlib import Path
from openpyxl import load_workbook
root=Path(__file__).resolve().parents[1]
sample={"columns":["NIF","Teléfono","Concepto","Importe"],"rows":[["00123456A","000123456","=1+1",123.45],["00000000B","+34000000000","@texto",-50.25]],"numeric":[3],"money":[3]}
result=subprocess.run(["/usr/bin/python3",str(root/"ops/render_xlsx.py")],input=json.dumps(sample).encode(),capture_output=True,check=True,timeout=35).stdout
wb=load_workbook(io.BytesIO(result))
ws=wb["Informe"]
assert ws["A2"].value=="00123456A" and ws["B2"].value=="000123456"
assert ws["C2"].value=="=1+1" and ws["C2"].data_type=="s"
assert ws["C3"].data_type=="s" and ws["D2"].value==123.45 and ws["D3"].value==-50.25
assert ws.freeze_panes=="A2" and ws.auto_filter.ref=="A1:D3"
assert "Información" in wb.sheetnames
print("OK: XLSX válido, texto literal, importes numéricos y filtros.")
