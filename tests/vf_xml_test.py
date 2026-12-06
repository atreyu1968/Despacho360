#!/usr/bin/env python3
"""Independent structural and hash check of the synthetic submission-shaped fixture."""
import hashlib
import subprocess
import sys
import tempfile
from pathlib import Path
from lxml import etree

root=Path(__file__).resolve().parents[1]
nsbase="https://www2.agenciatributaria.gob.es/static_files/common/internet/dep/aplicaciones/es/aeat/tike/cont/ws/"
ns={"lr":nsbase+"SuministroLR.xsd","sf":nsbase+"SuministroInformacion.xsd"}
raw=subprocess.check_output(["php","-r","require 'public/vf_technical.php'; require 'public/vf_xml.php'; echo vf_xml_fixture();"],cwd=root)
doc=etree.fromstring(raw)
assert doc.tag=="{"+ns["lr"]+"}RegFactuSistemaFacturacion"
records=doc.xpath("lr:RegistroFactura/*",namespaces=ns)
assert [etree.QName(x).localname for x in records]==["RegistroAlta","RegistroAlta","RegistroAnulacion"]
previous=""
previous_number=None
for record in records:
    alta=etree.QName(record).localname=="RegistroAlta"
    suffix="" if alta else "Anulada"
    keys=[key+suffix for key in ["IDEmisorFactura","NumSerieFactura","FechaExpedicionFactura"]]
    fields=[(k,record.findtext("sf:IDFactura/sf:"+k,namespaces=ns)) for k in keys]
    if alta:
        fields.extend((k,record.findtext("sf:"+k,namespaces=ns)) for k in ["TipoFactura","CuotaTotal","ImporteTotal"])
        assert record.findtext("sf:Desglose/sf:DetalleDesglose/sf:Impuesto",namespaces=ns)=="03"
        assert record.findtext("sf:ImporteTotal",namespaces=ns)=="107.00"
    if previous:
        assert record.findtext("sf:Encadenamiento/sf:RegistroAnterior/sf:Huella",namespaces=ns)==previous
        assert record.findtext("sf:Encadenamiento/sf:RegistroAnterior/sf:NumSerieFactura",namespaces=ns)==previous_number
    else:
        assert record.findtext("sf:Encadenamiento/sf:PrimerRegistro",namespaces=ns)=="S"
    fields.extend([("Huella",previous),("FechaHoraHusoGenRegistro",record.findtext("sf:FechaHoraHusoGenRegistro",namespaces=ns))])
    expected=hashlib.sha256("&".join(k+"="+v for k,v in fields).encode()).hexdigest().upper()
    assert record.findtext("sf:Huella",namespaces=ns)==expected
    previous=expected
    previous_number=fields[1][1]
    assert previous_number.startswith("SIM-")
if len(sys.argv)==2:
    with tempfile.TemporaryDirectory() as d:
        fixture=Path(d)/"fixture.xml"
        fixture.write_bytes(raw)
        subprocess.run(["/usr/bin/python3",str(root/"ops/validate_xml.py"),"--bundle",sys.argv[1],"--schema","SuministroLR.xsd","--xml",str(fixture)],check=True)
        invalid=Path(d)/"invalid.xml"
        invalid.write_bytes(raw.replace(b"<sf:TipoFactura>F1</sf:TipoFactura>",b"<sf:TipoFactura>ZZ</sf:TipoFactura>",1))
        failure=subprocess.run(["/usr/bin/python3",str(root/"ops/validate_xml.py"),"--bundle",sys.argv[1],"--schema","SuministroLR.xsd","--xml",str(invalid)])
        assert failure.returncode!=0
print("OK: synthetic XML, IGIC, three ordered records and independently recalculated hashes.")
