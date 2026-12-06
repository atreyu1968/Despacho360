#!/usr/bin/env python3
"""Local spreadsheet generation. Text is always a literal string, never a formula."""
import io
import json
import sys
import re
from openpyxl import Workbook
from openpyxl.styles import Font, PatternFill, Alignment
from openpyxl.utils import get_column_letter
from openpyxl.cell.cell import ILLEGAL_CHARACTERS_RE

def render(payload):
    headings=payload["columns"]
    rows=payload["rows"]
    numeric=set(payload.get("numeric",[]))
    money=set(payload.get("money",[]))
    if not 1<=len(headings)<=15 or len(rows)>10000:
        raise ValueError("Invalid report dimensions")
    wb=Workbook()
    ws=wb.active
    ws.title="Informe"
    for j,title in enumerate(headings,1):
        cell=ws.cell(1,j,str(title))
        cell.data_type="s"
        cell.font=Font(name="Calibri",bold=True,color="FFFFFF")
        cell.fill=PatternFill("solid",fgColor="293440")
        cell.alignment=Alignment(wrap_text=True,vertical="center")
    ws.row_dimensions[1].height=30
    widths=[len(str(x)) for x in headings]
    for i,row in enumerate(rows,2):
        if len(row)!=len(headings):
            raise ValueError("Invalid row")
        for j,value in enumerate(row,1):
            cell=ws.cell(i,j)
            if value is None or value=="":
                continue
            if j-1 in numeric and isinstance(value,(int,float)) and not isinstance(value,bool):
                cell.value=value
                cell.number_format='#,##0.00 "€"' if j-1 in money else "0"
            else:
                value=ILLEGAL_CHARACTERS_RE.sub("",str(value))
                cell.value=value[:32767]
                cell.data_type="s"
                cell.alignment=Alignment(vertical="top",wrap_text=True)
            if i%2==0:
                cell.fill=PatternFill("solid",fgColor="F2F5F7")
            widths[j-1]=max(widths[j-1],len(str(value)))
    for j,width in enumerate(widths,1):
        ws.column_dimensions[get_column_letter(j)].width=min(65,max(14,width+3))
    ws.freeze_panes="A2"
    ws.auto_filter.ref=ws.dimensions
    ws.sheet_view.showGridLines=False
    notes=wb.create_sheet("Información")
    notes["A1"]="Despacho360 — informe interno"
    notes["A1"].font=Font(bold=True,size=14,color="293440")
    notes["A3"]="Exportación de gestión. No constituye un libro contable ni una factura fiscal."
    notes["A4"]="Los importes son valores numéricos; identificadores y referencias se conservan como texto."
    notes["A5"]="Datos confidenciales. Controle la distribución y conservación del archivo."
    notes.column_dimensions["A"].width=100
    out=io.BytesIO()
    wb.save(out)
    return out.getvalue()

if __name__=="__main__":
    raw=sys.stdin.buffer.read(8388609)
    if len(raw)>8388608:
        raise ValueError("Report too large")
    result=render(json.loads(raw))
    if len(result)>16777216:
        raise ValueError("Workbook too large")
    sys.stdout.buffer.write(result)
