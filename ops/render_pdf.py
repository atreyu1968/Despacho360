#!/usr/bin/env python3
"""Render bounded, plain-text business documents from JSON; no network or user file paths."""
import io
import json
import sys
from xml.sax.saxutils import escape
from reportlab.lib import colors
from reportlab.lib.pagesizes import A4
from reportlab.lib.styles import getSampleStyleSheet, ParagraphStyle
from reportlab.lib.enums import TA_RIGHT, TA_CENTER
from reportlab.lib.units import mm
from reportlab.platypus import Image

from reportlab.platypus import SimpleDocTemplate, Paragraph, Spacer, Table, TableStyle
from reportlab.pdfbase import pdfmetrics
from reportlab.pdfbase.ttfonts import TTFont

def render(payload):
    pdfmetrics.registerFont(TTFont("D360", "/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf"))
    pdfmetrics.registerFont(TTFont("D360Bold", "/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf"))
    style = getSampleStyleSheet()
    style.add(ParagraphStyle(name="BodyD",fontName="D360",fontSize=9,leading=13,spaceAfter=5))
    style.add(ParagraphStyle(name="TitleD",fontName="D360Bold",fontSize=18,leading=23,textColor=colors.HexColor("#293440"),spaceAfter=10))
    style.add(ParagraphStyle(name="HeadD",fontName="D360Bold",fontSize=11,leading=15,textColor=colors.HexColor("#2378aa"),spaceBefore=10,spaceAfter=6))
    style.add(ParagraphStyle(name="WarnD",fontName="D360Bold",fontSize=10,leading=14,textColor=colors.HexColor("#884512"),spaceAfter=10))
    style.add(ParagraphStyle(name="CellD",fontName="D360",fontSize=8,leading=11,wordWrap="CJK"))
    style.add(ParagraphStyle(name="TotalD",fontName="D360Bold",fontSize=14,leading=18,alignment=TA_RIGHT,spaceBefore=14))
    def p(value, name="BodyD"):
        # ReportLab Paragraph parses XML; all supplied text is escaped, including markup-like input.
        return Paragraph(escape(str(value or "")).replace("\n","<br/>"),style[name])
    result = io.BytesIO()
    doc=SimpleDocTemplate(result,pagesize=A4,leftMargin=40,rightMargin=40,topMargin=55,bottomMargin=48,title=str(payload["title"])[:100],author="Despacho360")
    story=[p(payload["office"],"HeadD"),p(payload["title"],"TitleD"),p(payload["warning"],"WarnD")]
    if payload.get("demo_qr"):
        # This renderer accepts only the fixed, non-URL laboratory QR payload.
        expected="DESPACHO360:SIMULACION:SIM-XML-000001:NO-REMITIR"
        if payload["demo_qr"]!=expected:
            raise ValueError("Only the fixed demonstration QR is allowed")
        import qrcode
        from qrcode.constants import ERROR_CORRECT_M
        qr=qrcode.QRCode(error_correction=ERROR_CORRECT_M,box_size=12,border=4)
        qr.add_data(expected)
        qr.make(fit=True)
        raster=io.BytesIO()
        qr.make_image(fill_color="black",back_color="white").save(raster,format="PNG")
        raster.seek(0)
        # 35 mm active symbol; quiet zone scales with module count.
        size=35*mm*(qr.modules_count+8)/qr.modules_count
        style.add(ParagraphStyle(name="QRD",fontName="D360Bold",fontSize=9,leading=12,alignment=TA_CENTER,spaceAfter=5))
        story.insert(0,p("QR DE DEMOSTRACIÓN — NO TRIBUTARIO","QRD"))
        image=Image(raster,width=size,height=size,hAlign="CENTER")
        story.insert(1,image)
        story.insert(2,p("NO REMITIDA · NO VERIFICABLE","QRD"))
        story.insert(3,Spacer(1,8))
    for item in payload.get("details",[]): story.append(p(item))
    story.append(Spacer(1,8))
    if payload.get("columns"):
        cols=payload["columns"]; data=payload["rows"]
        if len(cols)>7 or len(data)>100 or any(len(row)!=len(cols) for row in data):
            raise ValueError("Invalid table size")
        widths=([160,40,75,75,75,90] if len(cols)==6 else [doc.width/len(cols)]*len(cols))
        widths=[w*doc.width/sum(widths) for w in widths]
        table=Table([[p(x,"CellD") for x in cols]]+[[p(x,"CellD") for x in r] for r in data],colWidths=widths,repeatRows=1,hAlign="LEFT",splitByRow=1)
        table.setStyle(TableStyle([("BACKGROUND",(0,0),(-1,0),colors.HexColor("#e2e8ee")),("ROWBACKGROUNDS",(0,1),(-1,-1),[colors.white,colors.HexColor("#f5f7f9")]),("LINEBELOW",(0,0),(-1,0),0.7,colors.HexColor("#2378aa")),("VALIGN",(0,0),(-1,-1),"TOP"),("TOPPADDING",(0,0),(-1,-1),6),("BOTTOMPADDING",(0,0),(-1,-1),6)]))
        story.append(table)
    for line in payload.get("summary",[]):story.append(p(line,"TotalD"))
    def frame(canvas, doc):
        canvas.saveState()
        canvas.setStrokeColor(colors.HexColor("#e5ad39"))
        canvas.setLineWidth(2)
        canvas.line(40,A4[1]-38,A4[0]-40,A4[1]-38)
        canvas.setFont("D360",8)
        canvas.setFillColor(colors.HexColor("#64748b"))
        canvas.drawString(40,28,"Despacho360 · Documento de gestión interna")
        canvas.drawRightString(A4[0]-40,28,f"Página {doc.page}")
        canvas.restoreState()
    doc.build(story,onFirstPage=frame,onLaterPages=frame)
    return result.getvalue()

if __name__=="__main__":
    raw=sys.stdin.buffer.read(262145)
    if len(raw)>262144: raise ValueError("Input too large")
    result=render(json.loads(raw))
    if len(result)>4194304: raise ValueError("PDF too large")
    sys.stdout.buffer.write(result)
