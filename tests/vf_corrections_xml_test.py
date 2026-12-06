#!/usr/bin/env python3
"""Independent arithmetic, identity and hash checks; optional validation against official XSD."""
import hashlib
import subprocess
import sys
import tempfile
from decimal import Decimal
from pathlib import Path
from lxml import etree
root=Path(__file__).resolve().parents[1]
base="https://www2.agenciatributaria.gob.es/static_files/common/internet/dep/aplicaciones/es/aeat/tike/cont/ws/"
ns={"lr":base+"SuministroLR.xsd","sf":base+"SuministroInformacion.xsd"}
for scenario in ["difference","replacement","correction","rejected"]:
    raw=subprocess.check_output(["php","-r","require 'public/vf_technical.php'; require 'public/vf_xml.php'; require 'public/vf_corrections_xml.php'; echo vf_correction_fixture($argv[1]);",scenario],cwd=root)
    doc=etree.fromstring(raw,etree.XMLParser(no_network=True,resolve_entities=False))
    records=doc.xpath("lr:RegistroFactura/sf:RegistroAlta",namespaces=ns)
    assert len(records)==2
    previous=""
    previous_id=None
    for i,r in enumerate(records):
        def field(name):return r.findtext("sf:"+name,namespaces=ns)
        ids={k:r.findtext("sf:IDFactura/sf:"+k,namespaces=ns) for k in ["IDEmisorFactura","NumSerieFactura","FechaExpedicionFactura"]}
        assert ids["NumSerieFactura"].startswith("SIM-")
        fields=ids|{k:field(k) for k in ["TipoFactura","CuotaTotal","ImporteTotal"]}|{"Huella":previous,"FechaHoraHusoGenRegistro":field("FechaHoraHusoGenRegistro")}
        expected=hashlib.sha256("&".join(k+"="+v for k,v in fields.items()).encode()).hexdigest().upper()
        assert field("Huella")==expected
        details=r.find("sf:Desglose/sf:DetalleDesglose",ns)
        taxable=Decimal(details.findtext("sf:BaseImponibleOimporteNoSujeto",namespaces=ns))
        tax=Decimal(details.findtext("sf:CuotaRepercutida",namespaces=ns))
        assert details.findtext("sf:Impuesto",namespaces=ns)=="03"
        assert tax==taxable*Decimal(".07")
        assert Decimal(field("ImporteTotal"))==taxable+tax
        assert Decimal(field("CuotaTotal"))==tax
        if i==0:
            assert field("TipoFactura")=="F1"
            assert r.findtext("sf:Encadenamiento/sf:PrimerRegistro",namespaces=ns)=="S"
            assert (taxable,tax)==(1000,70)
        else:
            assert r.findtext("sf:Encadenamiento/sf:RegistroAnterior/sf:Huella",namespaces=ns)==previous
            for key,value in previous_id.items():
                assert r.findtext("sf:Encadenamiento/sf:RegistroAnterior/sf:"+key,namespaces=ns)==value
            if scenario in ("difference","replacement"):
                assert ids!=previous_id and field("TipoFactura")=="R1"
                assert field("Subsanacion") is None
                for key,value in previous_id.items():
                    assert r.findtext("sf:FacturasRectificadas/sf:IDFacturaRectificada/sf:"+key,namespaces=ns)==value
                if scenario=="difference":
                    assert field("TipoRectificativa")=="I" and (taxable,tax)==(-200,-14)
                    assert r.find("sf:ImporteRectificacion",ns) is None
                else:
                    assert field("TipoRectificativa")=="S" and (taxable,tax)==(800,56)
                    assert r.findtext("sf:ImporteRectificacion/sf:BaseRectificada",namespaces=ns)=="1000.00"
                    assert r.findtext("sf:ImporteRectificacion/sf:CuotaRectificada",namespaces=ns)=="70.00"
            else:
                assert ids==previous_id and field("TipoFactura")=="F1"
                assert field("TipoRectificativa") is None and (taxable,tax)==(1000,70)
                assert field("Subsanacion")=="S" and field("RechazoPrevio")==("X" if scenario=="rejected" else "N")
                assert field("RefExterna")!=records[0].findtext("sf:RefExterna",namespaces=ns)
        previous=expected;previous_id=ids
    if len(sys.argv)==2:
        with tempfile.TemporaryDirectory() as d:
            path=Path(d)/"fixture.xml";path.write_bytes(raw)
            cmd=[sys.executable,str(root/"ops/validate_xml.py"),"--bundle",sys.argv[1],"--schema","SuministroLR.xsd","--xml",str(path)]
            subprocess.run(cmd,check=True)
            if scenario=="replacement":
                path.write_bytes(raw.replace(b"<sf:TipoRectificativa>S</sf:TipoRectificativa>",b"<sf:TipoRectificativa>Z</sf:TipoRectificativa>"))
                assert subprocess.run(cmd).returncode!=0
print("OK: four correction fixtures, independent hashes, references, IGIC arithmetic and flags.")


for scenario,expected_flags,count in [("cancel-rejected",("N","S"),3),("cancel-absent",("S","N"),2)]:
    raw=subprocess.check_output(["php","-r","require 'public/vf_technical.php'; require 'public/vf_xml.php'; require 'public/vf_corrections_xml.php'; echo vf_correction_fixture($argv[1]);",scenario],cwd=root)
    doc=etree.fromstring(raw,etree.XMLParser(no_network=True,resolve_entities=False))
    records=doc.xpath("lr:RegistroFactura/*",namespaces=ns)
    assert len(records)==count
    assert [etree.QName(r).localname for r in records]==["RegistroAlta"]+["RegistroAnulacion"]*(count-1)
    original=records[0]
    key=["IDEmisorFactura","NumSerieFactura","FechaExpedicionFactura"]
    identity={k:original.findtext("sf:IDFactura/sf:"+k,namespaces=ns) for k in key}
    previous=original.findtext("sf:Huella",namespaces=ns)
    first_fields=identity|{k:original.findtext("sf:"+k,namespaces=ns) for k in ["TipoFactura","CuotaTotal","ImporteTotal"]}|{"Huella":"","FechaHoraHusoGenRegistro":original.findtext("sf:FechaHoraHusoGenRegistro",namespaces=ns)}
    assert previous==hashlib.sha256("&".join(k+"="+v for k,v in first_fields.items()).encode()).hexdigest().upper()
    for i,r in enumerate(records[1:],1):
        ids={k+"Anulada":r.findtext("sf:IDFactura/sf:"+k+"Anulada",namespaces=ns) for k in key}
        assert list(ids.values())==list(identity.values())
        assert r.findtext("sf:Encadenamiento/sf:RegistroAnterior/sf:Huella",namespaces=ns)==previous
        for k,v in identity.items():
            assert r.findtext("sf:Encadenamiento/sf:RegistroAnterior/sf:"+k,namespaces=ns)==v
        fields=ids|{"Huella":previous,"FechaHoraHusoGenRegistro":r.findtext("sf:FechaHoraHusoGenRegistro",namespaces=ns)}
        digest=hashlib.sha256("&".join(k+"="+v for k,v in fields.items()).encode()).hexdigest().upper()
        assert digest==r.findtext("sf:Huella",namespaces=ns) and digest!=previous
        previous=digest
        assert r.find("sf:Desglose",ns) is None
        flags=tuple(r.findtext("sf:"+k,namespaces=ns) for k in ["SinRegistroPrevio","RechazoPrevio"])
        assert flags==(expected_flags if i==count-1 else (None,None))
    if len(sys.argv)==2:
        with tempfile.TemporaryDirectory() as d:
            path=Path(d)/"fixture.xml";path.write_bytes(raw)
            subprocess.run([sys.executable,str(root/"ops/validate_xml.py"),"--bundle",sys.argv[1],"--schema","SuministroLR.xsd","--xml",str(path)],check=True)
print("OK: two cancellation scenarios, flags, identity and independently recalculated hashes.")
