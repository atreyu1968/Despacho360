#!/usr/bin/env python3
"""Offline XSD validator for synthetic XML and a trusted, locally supplied schema bundle.
Never downloads dependencies or accepts network resources. Not a tax submission client.
"""
import argparse
from pathlib import Path
from urllib.parse import urlparse, unquote
from lxml import etree

class LocalBundle(etree.Resolver):
    def __init__(self, directory):
        self.directory=directory.resolve()
    def resolve(self, url, public_id, context):
        parsed=urlparse(url)
        if parsed.scheme not in ("","file") or parsed.netloc:
            raise OSError("Remote schema dependency blocked: "+url)
        path=Path(unquote(parsed.path))
        if not path.is_absolute():
            path=self.directory/path
        path=path.resolve()
        if not path.is_relative_to(self.directory) or not path.is_file():
            raise OSError("Schema dependency outside bundle or missing: "+url)
        return self.resolve_filename(str(path), context)

def validate(bundle, entry, xml):
    bundle=Path(bundle).resolve()
    entry=(bundle/entry).resolve()
    if not entry.is_relative_to(bundle) or not entry.is_file():
        raise ValueError("Select an XSD inside the trusted local bundle")
    parser=etree.XMLParser(resolve_entities=False,no_network=True,load_dtd=False,huge_tree=False)
    parser.resolvers.add(LocalBundle(bundle))
    schema_doc=etree.parse(str(entry),parser)
    if schema_doc.docinfo.doctype:
        raise ValueError("DOCTYPE not permitted in schema")
    schema=etree.XMLSchema(schema_doc)
    raw=Path(xml).read_bytes()
    if len(raw)>8*1024*1024:
        raise ValueError("XML exceeds 8 MiB")
    instance=etree.fromstring(raw,etree.XMLParser(resolve_entities=False,no_network=True,load_dtd=False,huge_tree=False))
    if instance.getroottree().docinfo.doctype:
        raise ValueError("DOCTYPE not permitted")
    schema.assertValid(instance)
    return True

if __name__=="__main__":
    p=argparse.ArgumentParser(description="Offline XSD validation of test XML; does not transmit anything")
    p.add_argument("--bundle",required=True)
    p.add_argument("--schema",required=True)
    p.add_argument("--xml",required=True)
    args=p.parse_args()
    try:
        validate(args.bundle,args.schema,args.xml)
    except (OSError,ValueError,etree.LxmlError) as exc:
        p.exit(1,f"XML not validated: {exc}\n")
    print("XML conforms to the supplied XSD. This does not certify fiscal compliance.")
