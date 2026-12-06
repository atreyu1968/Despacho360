#!/usr/bin/env python3
"""Capture actual application screens against a disposable SQLite database."""
import datetime, os, re, socket, subprocess, tempfile, time
from pathlib import Path
from zoneinfo import ZoneInfo
from playwright.sync_api import sync_playwright
from responsive_audit import audit_layout

root = Path(__file__).resolve().parents[1]
output = root / "docs" / "capturas"
output.mkdir(parents=True, exist_ok=True)
password = "Demo-local-2026!"
with tempfile.TemporaryDirectory() as data:
    env = dict(os.environ, DESPACHO_DATA_DIR=data,
               DESPACHO_ADMIN_HASH=subprocess.check_output(
                   ["php", "-r", "echo password_hash('Demo-local-2026!', PASSWORD_DEFAULT);"], text=True))
    with socket.socket() as sock:
        sock.bind(("127.0.0.1", 0))
        port = sock.getsockname()[1]
    url = f"http://127.0.0.1:{port}/"
    server = subprocess.Popen(["php", "-S", f"127.0.0.1:{port}", "-t", str(root / "public")], env=env)
    try:
        with sync_playwright() as pw:
            browser = pw.chromium.launch(headless=True)
            ctx = browser.new_context(viewport={"width": 1440, "height": 1000}, device_scale_factor=1, locale="es-ES")
            page = ctx.new_page()
            for _ in range(50):
                try:
                    page.goto(url, timeout=1000)
                    break
                except Exception:
                    time.sleep(.1)
            def capture(name, pg=page):
                pg.screenshot(path=str(output / (name + ".png")), full_page=True, animations="disabled")
            def submit(section, action, fields):
                page.goto(url+"?p="+section)
                form = page.locator("form").filter(has=page.locator('input[name="action"][value="'+action+'"]')).first
                for name, value in fields.items():
                    el = form.locator('[name="'+name+'"]')
                    if el.get_attribute("type") == "checkbox":
                        el.set_checked(bool(value))
                    elif el.evaluate("(el) => el.tagName") == "SELECT":
                        el.select_option(value=str(value))
                    else:
                        el.fill(str(value))
                form.locator('button:not([type="button"])').click()
                page.wait_for_load_state("networkidle")
                assert not page.locator(".message.error").count(), page.locator("body").inner_text()
            capture("01-acceso")
            submit("home", "login", {"password":password})
            for name, email, phone, tax in [
                ("Comercial Atlántico, S. L.", "atlantico@example.invalid", "000000001", "FICTICIO-01"),
                ("María Cliente Demo", "maria@example.invalid", "000000002", "FICTICIO-02"),
                ("Talleres Horizonte, S. L.", "horizonte@example.invalid", "000000003", "FICTICIO-03")]:
                submit("clients","client",dict(name=name,email=email,phone=phone,tax_id=tax))
            for name, department in [("Profesional Demo Fiscal","Fiscal"),("Profesional Demo Laboral","Laboral")]:
                submit("staff","staff",dict(name=name,department=department))
            for name, duration, price in [("Consulta fiscal",45,"60"),("Consulta laboral",30,"45"),("Revisión documental",30,"30")]:
                submit("services","service",dict(name=name,duration=duration,price=price))
            day = datetime.datetime.now(ZoneInfo("Atlantic/Canary")).date()+datetime.timedelta(days=1)
            while day.weekday()>4:
                day+=datetime.timedelta(days=1)
            for i, hour in enumerate(["09:00","10:30","12:00"]):
                submit("agenda","book",dict(client=i+1,staff=1,service=i+1,date=day,time=hour,mode="Presencial"))
            submit("cases","case",dict(client=1,staff=1,title="Constitución de sociedad",due=day,notes="Expediente ficticio para demostración."))
            submit("cases","case",dict(client=2,staff=2,title="Revisión de documentación laboral",due=day))
            for section, name in [("home","02-panel"),("clients","03-clientes"),("staff","04-profesionales"),
                                  ("services","05-servicios"),("agenda","06-agenda"),("cases","07-expedientes"),("audit","08-auditoria")]:
                page.goto(url+"?p="+section)
                capture(name)
            public = browser.new_context(viewport={"width":1440,"height":1000},locale="es-ES").new_page()
            public.goto(url+"?p=booking")
            capture("09-reserva-publica",public)
            for view in ["day","week","month"]:
                page.goto(url+"?p=agenda&view="+view+"&day="+str(day))
                assert page.locator(".calendar-grid."+view).count()==1
                assert page.locator(".cal-event").count()>=3
                capture("11-calendario-"+view)
            mobile=browser.new_context(viewport={"width":390,"height":844},is_mobile=True,has_touch=True,locale="es-ES").new_page()
            mobile.goto(url+"?p=booking")
            capture("10-reserva-movil",mobile)
            page.goto(url+"?p=availability&staff=1")
            capture("12-disponibilidad")
            public.goto(url+"?p=booking&staff=1&service=1&date="+str(day))
            assert public.locator(".slot-grid a").count()>0
            capture("13-horas-libres",public)
            submit("clients&id=1&tab=data","client_edit",dict(name="Comercial Atlántico, S. L.",kind="Sociedad",tax_id="FICTICIO-01",trade_name="Atlántico Demo",city="Guía de Isora",province="Santa Cruz de Tenerife",country="España",tax_regime="IGIC"))
            submit("clients&id=1&tab=contacts","contact_save",dict(name="Contacto de demostración",role="Administración",email="contacto@example.invalid"))
            submit("clients&id=1&tab=interactions","interaction_add",dict(channel="Llamada",subject="Seguimiento de expediente",notes="Comunicación ficticia para documentación."))
            for tab in ["summary","data","contacts","appointments","cases","interactions"]:
                page.goto(url+"?p=clients&id=1&tab="+tab)
                assert page.locator(".crm-hero").count()==1
                capture("14-crm-"+tab)
            submit("cases&id=1","task_add",dict(title="Comprobar documentación",staff=1,due=day,priority="Alta"))
            submit("cases&id=1","action_add",dict(title="Revisión inicial del expediente",staff=1,minutes="35",notes="Actuación ficticia para documentación."))
            submit("documents&client=1","request_add",dict(case_id=1,title="Certificado pendiente",due=day))
            page.goto(url+"?p=documents&client=1")
            upload=page.locator("form").filter(has=page.locator('input[name="action"][value="doc_add"]'))
            upload.locator('[name="title"]').fill("Documento de demostración")
            upload.locator('[name="case_id"]').select_option("1")
            import base64
            png=base64.b64decode("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jf5sAAAAASUVORK5CYII=")
            upload.locator('[name="file"]').set_input_files({"name":"demo.png","mimeType":"image/png","buffer":png})
            upload.locator('button:not([type="button"])').click()
            page.wait_for_load_state("networkidle")
            assert not page.locator(".message.error").count(), page.locator("body").inner_text()
            assert "Versión 1" in page.locator("body").inner_text()
            assert ctx.request.get(url+"?p=download&version=1").body()==png
            assert public.context.request.get(url+"?p=download&version=1").status==403
            page.locator("summary").filter(has_text="Subir nueva versión").click()
            version=page.locator("form").filter(has=page.locator('input[name="action"][value="doc_version"]'))
            version.locator('[name="file"]').set_input_files({"name":"demo-v2.png","mimeType":"image/png","buffer":png})
            version.locator('button:not([type="button"])').click()
            page.wait_for_load_state("networkidle")
            assert "Versión 2" in page.locator("body").inner_text()
            capture("15-archivo-documental")
            for section,name in [("cases&id=1","16-expediente-detalle"),("tasks","17-tareas-plazos"),("clients&id=1&tab=documents","18-crm-documentos")]:
                page.goto(url+"?p="+section)
                capture(name)
            page.goto(url+"?p=mail")
            capture("19-configuracion-resend")
            page.locator("summary").filter(has_text="confirm ·").click()
            capture("20-plantillas-correo")
            submit("finance&client=1","finance_new",dict(client_id=1,case_id=1,kind="Presupuesto",due=day))
            submit("finance&id=1","finance_line",dict(description="Asesoramiento profesional",quantity="2",unit="100",tax_kind="IGIC",tax="7",withholding="15"))
            submit("finance&id=1","finance_status",dict(status="Presentado"))
            submit("finance&id=1","finance_status",dict(status="Aceptado"))
            capture("21-presupuesto")
            submit("finance&id=1","finance_convert",{})
            submit("finance&id=2","finance_status",dict(status="Registrado"))
            submit("finance&id=2","finance_payment",dict(amount="50",paid_on=str(datetime.datetime.now(ZoneInfo("Atlantic/Canary")).date()),method="Transferencia",reference="DEMO"))
            capture("22-borrador-cobros")
            for section,name in [("finance","23-gestion-economica"),("finance-print&id=2","24-documento-imprimible"),("clients&id=1&tab=finance","25-crm-economia")]:
                page.goto(url+"?p="+section)
                capture(name)
            for client,login in [(1,"portal1@example.invalid"),(2,"portal2@example.invalid")]:
                submit("portal-admin&client="+str(client),"portal_account",dict(email=login,password="DemoPortal123!",enabled=True))
            page.goto(url+"?p=portal-admin&client=1")
            share=page.locator("form").filter(has=page.locator('input[name="action"][value="portal_share"]')).filter(has=page.locator('input[name="version_id"][value="1"]'))
            share.locator('button:not([type="button"])').click()
            page.wait_for_load_state("networkidle")
            capture("26-administracion-portal")
            customer=browser.new_context(viewport={"width":1440,"height":1000},locale="es-ES")
            cp=customer.new_page()
            cp.goto(url+"?p=portal")
            capture("27-acceso-portal",cp)
            cp.locator('[name="email"]').fill("portal1@example.invalid")
            cp.locator('[name="password"]').fill("DemoPortal123!")
            cp.locator('button:not([type="button"])').click()
            cp.wait_for_load_state("networkidle")
            assert "Comercial Atlántico" in cp.locator("body").inner_text()
            for tab in ["summary","appointments","cases","documents","finance","password"]:
                cp.goto(url+"?p=portal&tab="+tab)
                capture("28-portal-"+tab,cp)
            assert customer.request.get(url+"?p=portal-download&version=1").body()==png
            assert customer.request.get(url+"?p=portal-download&version=2").status==404
            second=browser.new_context().new_page()
            second.goto(url+"?p=portal")
            second.locator('[name="email"]').fill("portal2@example.invalid")
            second.locator('[name="password"]').fill("DemoPortal123!")
            second.locator('button:not([type="button"])').click()
            second.wait_for_load_state("networkidle")
            assert second.context.request.get(url+"?p=portal-download&version=1").status==404
            assert second.context.request.get(url+"?p=download&version=1").status==403
            submit("organization","team_department",dict(name="Fiscal"))
            submit("organization","team_site",dict(name="Sede central",address="Dirección ficticia"))
            submit("staff&id=1","team_profile",dict(name="Profesional Demo Fiscal",department="Fiscal",site_id="1",position="Asesor fiscal"))
            submit("staff&id=1","team_account",dict(email="staff1@example.invalid",password="DemoStaff123!",role="Profesional",enabled=True))
            submit("staff&id=2","team_account",dict(email="staff2@example.invalid",password="DemoStaff123!",role="Recepción",enabled=True))
            page.goto(url+"?p=staff&id=1")
            photo=page.locator("form").filter(has=page.locator('input[name="action"][value="team_photo"]'))
            photo.locator('[name="file"]').set_input_files({"name":"imagen-demo.png","mimeType":"image/png","buffer":png})
            photo.locator('button:not([type="button"])').click()
            page.wait_for_load_state("networkidle")
            assert not page.locator(".message.error").count()
            assert ctx.request.get(url+"?p=team-photo&id=1").body()==png
            assert public.context.request.get(url+"?p=team-photo&id=1").status==403
            capture("29-ficha-profesional")
            page.goto(url+"?p=organization")
            capture("30-organizacion")
            for login,name in [("staff1@example.invalid","profesional"),("staff2@example.invalid","recepcion")]:
                ep=browser.new_context(viewport={"width":1440,"height":1000},locale="es-ES").new_page()
                ep.goto(url+"?p=team")
                if name=="profesional": capture("31-acceso-personal",ep)
                ep.locator('[name="email"]').fill(login)
                ep.locator('[name="password"]').fill("DemoStaff123!")
                ep.locator('button:not([type="button"])').click()
                ep.wait_for_load_state("networkidle")
                capture("32-personal-"+name,ep)
            cp.goto(url+"?p=portal&tab=appointments")
            cp.locator("summary").filter(has_text="Cancelar o cambiar fecha").first.click()
            capture("33-portal-cambio-cita",cp)
            cp.goto(url+"?p=portal&tab=documents")
            pu=cp.locator("form").filter(has=cp.locator('input[name="action"][value="portal_upload"]'))
            pu.locator('[name="file"]').set_input_files({"name":"entrega-demo.png","mimeType":"image/png","buffer":png})
            pu.locator('button:not([type="button"])').click()
            cp.wait_for_load_state("networkidle")
            assert "Pendiente de revisión" in cp.locator("body").inner_text()
            capture("34-portal-entrega-documental",cp)
            assert second.context.request.get(url+"?p=portal-upload-download&id=1").status==403
            page.goto(url+"?p=portal-admin&client=1")
            capture("35-revision-documental")
            assert ctx.request.get(url+"?p=portal-upload-download&id=1").body()==png
            accept=page.locator("form").filter(has=page.locator('input[name="action"][value="portal_upload_accept"]'))
            accept.locator('[name="checked"]').check()
            accept.locator('button:not([type="button"])').click()
            page.wait_for_load_state("networkidle")
            assert "Envío documental revisado" in page.locator("body").inner_text()
            cp.goto(url+"?p=portal&tab=documents")
            assert "Aceptado" in cp.locator("body").inner_text()
            assert "Recibido" in cp.locator("body").inner_text()
            submit("finance&client=1","finance_new",dict(client_id=1,kind="Presupuesto",due=day))
            submit("finance&id=3","finance_line",dict(description="Consulta profesional adicional",quantity="1",unit="80",tax_kind="IGIC",tax="7",withholding="0"))
            submit("finance&id=3","finance_status",dict(status="Presentado"))
            cp.goto(url+"?p=portal&tab=finance")
            capture("36-portal-aceptacion-presupuesto",cp)
            quote=cp.locator("form").filter(has=cp.locator('input[name="action"][value="portal_quote_decide"]'))
            quote.locator('[name="confirm"]').check()
            quote.locator('button:not([type="button"])').click()
            cp.wait_for_load_state("networkidle")
            assert "Decisión registrada desde el portal" in cp.locator("body").inner_text()
            period=datetime.datetime.now(ZoneInfo("Atlantic/Canary")).strftime("%Y-%m")
            submit("contracts&client=1","contract_new",dict(client_id=1,case_id=1,title="Iguala mensual de asesoramiento",first_month=period,amount="200",tax_kind="IGIC",tax="7",withholding="15"))
            submit("contracts","contract_generate",dict(period=period))
            page.locator("summary").filter(has_text="Historial de cuotas").click()
            capture("37-contratos-igualas")
            page.goto(url+"?p=finance&id=4")
            assert "184,00" in page.locator("body").inner_text()
            capture("38-cuota-mensual")
            submit("reports","staff_cost",dict(staff_id=1,hourly="40"))
            submit("reports","case_expense",dict(case_id=1,incurred_on=str(datetime.datetime.now(ZoneInfo("Atlantic/Canary")).date()),description="Coste directo ficticio",amount="10"))
            capture("39-rentabilidad-expedientes")
            page.goto(url+"?p=home")
            capture("40-panel-redisenado")
            page.goto(url+"?p=branding")
            capture("41-identidad-corporativa")
            submit("branding","brand_save",dict(commercial_name="Despacho Atlántico Demo",tagline="Asesoramiento profesional",palette="atlantic"))
            upload=page.locator("form").filter(has=page.locator('input[name="action"][value="brand_logo"]'))
            upload.locator('[name="file"]').set_input_files({"name":"logo-demo.png","mimeType":"image/png","buffer":png})
            upload.locator('button:not([type="button"])').click()
            page.wait_for_load_state("networkidle")
            assert not page.locator(".message.error").count()
            assert public.context.request.get(url+"?p=brand-logo").body()==png
            page.goto(url+"?p=home")
            assert "Despacho Atlántico Demo" in page.locator("body").inner_text()
            capture("42-panel-personalizado")
            public.goto(url+"?p=booking")
            assert "Despacho Atlántico Demo" in public.locator("body").inner_text()
            capture("43-reservas-corporativas",public)
            narrow=browser.new_context(viewport={"width":1280,"height":720},locale="es-ES").new_page()
            narrow.goto(url+"?p=home")
            narrow.locator('[name="password"]').fill(password)
            narrow.locator('button:not([type="button"])').click()
            narrow.wait_for_load_state("networkidle")
            capture("44-panel-1280x720",narrow)
            page.goto(url+"?p=assistant")
            capture("45-asistente-configuracion")
            submit("assistant","ai_prepare",dict(kind="Correo profesional",context="Cliente ficticio A: solicitar documentación contable de demostración sin datos identificativos.",anonymous=True))
            capture("46-asistente-prompt")
            submit("assistant","ai_save",dict(kind="Correo profesional",title="Solicitud documental de demostración",body="Estimado cliente: le solicitamos la documentación indicada para revisar el expediente de prueba. Gracias.",status="Revisado",anonymous=True,reviewed=True))
            capture("47-asistente-borrador")
            page.goto(url+"?p=services")
            page.locator("summary").filter(has_text="Editar servicio").first.click()
            capture("48-edicion-servicio")
            page.goto(url+"?p=agenda")
            page.locator("summary").filter(has_text="Reprogramar cita").first.click()
            capture("49-reprogramacion-administrativa")
            page.goto(url+"?p=security")
            capture("50-seguridad")
            page.goto(url+"?p=reports")
            capture("51-exportacion-informes")
            submit("procedures","procedure_new",dict(name="Alta y revisión de cliente",description="Plantilla de organización interna"))
            submit("procedures","procedure_item",dict(kind="Tarea",title="Revisar ficha inicial",offset_days="0",priority="Alta"))
            submit("procedures","procedure_item",dict(kind="Documento",title="Solicitar documentación de alta",offset_days="7",priority="Normal"))
            page.goto(url+"?p=procedures")
            capture("52-plantillas-procedimientos")
            submit("procedures","procedure_apply",dict(case_id="1",base_date=day,confirm=True))
            capture("53-expediente-procedimiento")
            for route,name in [("finance-pdf&id=1","54-presupuesto-pdf"),("case-pdf&id=1","55-expediente-pdf")]:
                response=ctx.request.get(url+"?p="+route,timeout=30000)
                assert response.ok and response.body().startswith(b"%PDF-")
                with tempfile.TemporaryDirectory() as folder:
                    document=Path(folder)/"demo.pdf"
                    document.write_bytes(response.body())
                    subprocess.run(["pdftoppm","-f","1","-l","1","-r","120","-png","-singlefile",str(document),str(output/name)],check=True,timeout=30)
            page.goto(url+"?p=reports")
            capture("56-informes-excel")
            for route,name in [("contract-pdf&id=1","57-contrato-pdf"),("margin-pdf","58-rentabilidad-pdf"),("payment-pdf&id=1","59-cobro-pdf")]:
                response=ctx.request.get(url+"?p="+route,timeout=30000)
                assert response.ok and response.body().startswith(b"%PDF-")
                with tempfile.TemporaryDirectory() as folder:
                    document=Path(folder)/"demo.pdf"
                    document.write_bytes(response.body())
                    subprocess.run(["pdftoppm","-f","1","-l","1","-r","120","-png","-singlefile",str(document),str(output/name)],check=True,timeout=30)
            submit("fiscal","fiscal_config",dict(issuer_name="Despacho de prueba",issuer_tax="DEMO-EMISOR",issuer_address="Domicilio ficticio",territory="Canarias"))
            submit("fiscal","fiscal_series",dict(code="DEMO"))
            page.goto(url+"?p=fiscal&doc=2")
            capture("60-facturacion-prevalidacion")
            submit("fiscal&doc=2","fiscal_simulate",dict(series_id="1",confirm=True))
            capture("61-registro-simulacion")
            submit("fiscal-adjust","fiscal_adjust",dict(original_id="1",kind="Diferencias",reason="Reducción de honorarios ficticia",base="-50",retention="-7,50",confirm=True))
            capture("62-rectificaciones-simuladas")
            page.goto(url+"?p=vf-technical")
            capture("63-verifactu-laboratorio")
            page.locator("summary").filter(has_text="Campos de entrada y resultado").first.click()
            capture("64-verifactu-huella")
            page.goto(url+"?p=vf-technical")
            assert "Descargar lote XML de prueba" in page.locator("body").inner_text()
            capture("65-verifactu-lote-xml")
            response=ctx.request.get(url+"?p=vf-fixture-xml")
            assert response.ok and b"SIM-XML-000001" in response.body() and b"RegistroAnulacion" in response.body()
            page.goto(url+"?p=vf-queue")
            capture("66-verifactu-cola")
            submit("vf-queue","vf_queue_add",dict(confirm=True))
            capture("67-verifactu-lote-pendiente")
            submit("vf-queue","vf_queue_run",dict(scenario="mixed",confirm=True))
            capture("68-verifactu-respuesta-parcial")
            capture("82-verifactu-conciliacion")
            submit("vf-queue","vf_lab_review",dict(note="Revisión ficticia: comprobar las incidencias.",confirm=True))
            capture("83-verifactu-revision-registrada")
            page.goto(url+"?p=vf-technical")
            page.locator("summary").filter(has_text="Formato de URL del entorno de pruebas").click()
            capture("69-verifactu-qr-laboratorio")
            response=ctx.request.get(url+"?p=vf-demo-pdf",timeout=30000)
            assert response.ok and response.body().startswith(b"%PDF-")
            with tempfile.TemporaryDirectory() as folder:
                document=Path(folder)/"demo.pdf"
                document.write_bytes(response.body())
                subprocess.run(["pdftoppm","-f","1","-l","1","-r","150","-png","-singlefile",str(document),str(output/"70-documento-fiscal-demo")],check=True,timeout=30)
            page.goto(url+"?p=readiness")
            assert "Comprobaciones de instalación" in page.locator("body").inner_text()
            capture("71-diagnostico-instalacion")
            page.goto(url+"?p=help")
            capture("72-ayuda-integrada")
            # Deliberately corrupt a synthetic document, verify both authenticated routes fail closed.
            import sqlite3
            with sqlite3.connect(Path(data,"despacho.sqlite")) as db:
                original=db.execute("SELECT content FROM document_versions WHERE id=1").fetchone()[0]
                db.execute("UPDATE document_versions SET content=? WHERE id=1",(b"corrupted",))
            try:
                assert ctx.request.get(url+"?p=download&version=1").status==409
                assert cp.context.request.get(url+"?p=portal-download&version=1").status==409
            finally:
                with sqlite3.connect(Path(data,"despacho.sqlite")) as db:
                    db.execute("UPDATE document_versions SET content=? WHERE id=1",(original,))
            assert ctx.request.get(url+"?p=download&version=1").body()==original
            assert cp.context.request.get(url+"?p=portal-download&version=1").body()==original
            # Third role has its own real screenshot and permission checks.
            submit("staff","staff",dict(name="Dirección Demo",department="Dirección"))
            submit("staff&id=3","team_account",dict(email="direccion@example.invalid",password="DemoStaff123!",role="Dirección",enabled=True))
            dp=browser.new_context(viewport={"width":1440,"height":1000},locale="es-ES").new_page()
            dp.goto(url+"?p=team")
            dp.locator('[name="email"]').fill("direccion@example.invalid")
            dp.locator('[name="password"]').fill("DemoStaff123!")
            dp.locator('button:not([type="button"])').click()
            dp.wait_for_load_state("networkidle")
            assert "Actividad por departamento" in dp.locator("body").inner_text()
            assert "Seguimiento económico interno" in dp.locator("body").inner_text()
            assert "Comercial Atlántico" not in dp.locator("body").inner_text()
            assert dp.context.request.get(url+"?p=download&version=1").status==403
            assert dp.context.request.get(url+"?p=export-xlsx&kind=clients").status==403
            capture("73-personal-direccion",dp)
            # Search controls are exercised in real Chromium, including empty results.
            page.goto(url+"?p=agenda")
            lookup=page.locator("form").filter(has=page.locator('input[name="action"][value="book"]')).locator(".lookup").first
            lookup.locator('input[type="search"]').fill("María")
            lookup.locator(".lookup-search").click()
            lookup.locator('[role="status"]').filter(has_text="Página 1").wait_for()
            lookup.locator('select').select_option(value="2")
            lookup.locator('input[type="search"]').fill("NO_EXISTE_CLIENTE_DEMO")
            lookup.locator(".lookup-search").click()
            lookup.locator('[role="status"]').filter(has_text="Página 1").wait_for()
            assert lookup.locator("select").input_value()=="2"
            lookup.locator("select").select_option(value="")
            lookup.locator(".lookup-search").click()
            lookup.locator('[role="status"]').filter(has_text="No se encontraron").wait_for()
            lookup.locator('input[type="search"]').fill("Comercial")
            lookup.locator(".lookup-search").click()
            lookup.locator('[role="status"]').filter(has_text="Página 1").wait_for()
            capture("74-selector-clientes")
            for context in [public.context,cp.context,dp.context]:
                assert context.request.get(url+"?p=lookup&kind=clients").status==403
            assert ep.context.request.get(url+"?p=lookup&kind=clients").status==200
            assert ep.context.request.get(url+"?p=lookup&kind=cases").status==403
            page.goto(url+"?p=finance")
            new=page.locator("form").filter(has=page.locator('input[name="action"][value="finance_new"]'))
            scoped=new.locator('.lookup[data-kind="client-cases"]')
            new.locator('select[name="client_id"]').select_option("1")
            scoped.locator('[role="status"]').filter(has_text="Página 1").wait_for()
            scoped.locator('select').select_option("1")
            capture("75-selector-expedientes-cliente")
            new.locator('select[name="client_id"]').select_option("2")
            scoped.locator('[role="status"]').filter(has_text=re.compile("Página 1|No se encontraron")).wait_for()
            assert scoped.locator('select').input_value()==""
            assert scoped.locator('option[value="1"]').count()==0
            page.goto(url+"?p=vf-technical")
            corrections=page.locator("section").filter(has=page.get_by_role("heading",name="Rectificaciones y subsanaciones · ejemplos XML"))
            assert corrections.get_by_role("link",name="Descargar XML de laboratorio").count()==6
            corrections.screenshot(path=str(output/"81-verifactu-rectificaciones-xml.png"),animations="disabled")
            audit_layout(page,public,cp,ep,dp,url,output)
            browser.close()
    finally:
        server.terminate()
        server.wait(timeout=5)
print(f"Capturas guardadas en {output}")
