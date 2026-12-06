#!/usr/bin/env python3
"""Retrieve public official XSDs, no credentials or invoice data, for offline fixture tests."""
import hashlib
import sys
import urllib.request
from pathlib import Path
from lxml import etree

BASE="https://www2.agenciatributaria.gob.es/static_files/common/internet/dep/aplicaciones/es/aeat/tikeV1.0/cont/ws/"
SOURCES={
    "SuministroLR.xsd":BASE+"SuministroLR.xsd",
    "RespuestaSuministro.xsd":BASE+"RespuestaSuministro.xsd",
    "SuministroInformacion.xsd":BASE+"SuministroInformacion.xsd",
    "xmldsig-core-schema.xsd":"https://www.w3.org/TR/xmldsig-core/xmldsig-core-schema.xsd",
}
class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self,*args,**kwargs):
        raise OSError("Unexpected redirect; review the official URL manually")
def main(target):
    folder=Path(target)
    folder.mkdir(parents=True,exist_ok=False)
    opener=urllib.request.build_opener(NoRedirect())
    manifest=[]
    for name,url in SOURCES.items():
        with opener.open(url,timeout=25) as response:
            data=response.read(2*1024*1024+1)
        if len(data)>2*1024*1024:
            raise ValueError("Schema too large")
        parser=etree.XMLParser(resolve_entities=False,no_network=True,load_dtd=False)
        root=etree.fromstring(data,parser)
        if root.tag!="{http://www.w3.org/2001/XMLSchema}schema":
            raise ValueError("Unexpected content: "+name)
        (folder/name).write_bytes(data)
        manifest.append(hashlib.sha256(data).hexdigest()+"  "+name+"  "+url)
    (folder/"SHA256-sources.txt").write_text("\n".join(manifest)+"\n")
    # Keep originals unchanged; normalized copy resolves only the known external dependency.
    local=folder/"offline"
    local.mkdir()
    for name in SOURCES:
        root=etree.parse(str(folder/name),etree.XMLParser(resolve_entities=False,no_network=True,load_dtd=False))
        for node in root.xpath("//*[local-name()='import' or local-name()='include']"):
            location=node.get("schemaLocation","")
            if location in ("http://www.w3.org/TR/xmldsig-core/xmldsig-core-schema.xsd",SOURCES["xmldsig-core-schema.xsd"]):
                node.set("schemaLocation","xmldsig-core-schema.xsd")
        # Strip the W3C schema's legacy DOCTYPE for offline parsing; original stays intact.
        (local/name).write_bytes(etree.tostring(root.getroot(),encoding="UTF-8",xml_declaration=True))
    print("Public XSD bundle retrieved; original checksums recorded.")
if __name__=="__main__":
    if len(sys.argv)!=2:
        sys.exit("Usage: fetch_vf_schemas.py NEW_DIRECTORY")
    main(sys.argv[1])
