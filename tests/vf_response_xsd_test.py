#!/usr/bin/env python3
"""Check synthetic SOAP response payloads against the locally downloaded AEAT XSD."""
import subprocess
import sys
import tempfile
from pathlib import Path
from lxml import etree
root=Path(__file__).resolve().parents[1]
bundle=Path(sys.argv[1]).resolve()
ns={"s":"http://schemas.xmlsoap.org/soap/envelope/","r":"https://www2.agenciatributaria.gob.es/static_files/common/internet/dep/aplicaciones/es/aeat/tike/cont/ws/RespuestaSuministro.xsd"}
def validate(path):
    return subprocess.run([sys.executable,str(root/"ops/validate_xml.py"),"--bundle",str(bundle),"--schema","RespuestaSuministro.xsd","--xml",str(path)]).returncode
with tempfile.TemporaryDirectory() as d:
    for scenario in ["correct","mixed","rejected","duplicate"]:
        raw=subprocess.check_output(["php","-r","require 'public/vf_soap.php'; echo vf_soap_response_fixture($argv[1]);",scenario],cwd=root)
        doc=etree.fromstring(raw,etree.XMLParser(resolve_entities=False,no_network=True))
        nodes=doc.xpath("/s:Envelope/s:Body/r:RespuestaRegFactuSistemaFacturacion",namespaces=ns)
        assert len(nodes)==1
        path=Path(d)/f"{scenario}.xml"
        path.write_bytes(etree.tostring(nodes[0],encoding="UTF-8",xml_declaration=True))
        assert validate(path)==0,scenario
        if scenario=="correct":
            nodes[0].find("r:EstadoEnvio",ns).text="ESTADO_INVALIDO"
            path.write_bytes(etree.tostring(nodes[0],encoding="UTF-8",xml_declaration=True))
            assert validate(path)!=0,"Invalid enumeration accepted"
print("OK: four synthetic response scenarios match official XSD; invalid enumeration rejected.")
