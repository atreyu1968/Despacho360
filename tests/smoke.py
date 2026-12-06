#!/usr/bin/env python3
"""Integration test: requires PHP CLI with pdo_sqlite and Python 3."""
import urllib.error
import datetime, http.cookiejar, os, re, socket, subprocess, tempfile, time, urllib.parse, urllib.request
from pathlib import Path
from zoneinfo import ZoneInfo
ROOT = Path(__file__).resolve().parents[1]
def browser():
    return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
def get(b,p):
    return b.open(base+"?p="+p,timeout=5).read().decode()
def post(b,p,action,**fields):
    token=re.search(r'name="csrf" value="([^"]+)"',get(b,p)).group(1)
    data=urllib.parse.urlencode(dict(csrf=token,action=action,**fields)).encode()
    return b.open(base+"?p="+p,data,timeout=5).read().decode()
with tempfile.TemporaryDirectory() as data:
    env=dict(os.environ,DESPACHO_DATA_DIR=data,DESPACHO_ADMIN_HASH=subprocess.check_output(["php","-r","echo password_hash('Pilot-test-1234',PASSWORD_DEFAULT);"],text=True))
    with socket.socket() as sock:
        sock.bind(("127.0.0.1",0)); port=sock.getsockname()[1]
    base=f"http://127.0.0.1:{port}/"
    with tempfile.TemporaryFile() as logs:
        server=subprocess.Popen(["php","-S",f"127.0.0.1:{port}","-t",str(ROOT/"public")],env=env,stdout=logs,stderr=logs)
        try:
            admin=browser(); public=browser()
            for _ in range(50):
                try: get(admin,"home"); break
                except OSError: time.sleep(.1)
            assert "Bienvenido" in get(public,"clients")
            assert "Actividad del despacho" in post(admin,"home","login",password="Pilot-test-1234")
            assert "Registro guardado" in post(admin,"clients","client",name="Cliente ficticio",email="cliente@example.invalid")
            assert "Registro guardado" in post(admin,"staff","staff",name="Profesional ficticio")
            assert "Registro guardado" in post(admin,"services","service",name="Consulta",duration="45",price="60")
            assert "Registro guardado" in post(admin,"cases","case",client="1",staff="1",title="Expediente ficticio")
            date=datetime.datetime.now(ZoneInfo("Atlantic/Canary")).date()+datetime.timedelta(days=1)
            while date.weekday()>4: date+=datetime.timedelta(days=1)
            common=dict(staff="1",service="1",date=str(date),mode="Presencial")
            assert "Cita registrada" in post(admin,"agenda","book",client="1",time="09:00",**common)
            details=dict(name="Solicitud ficticia",email="reserva@example.invalid",phone="000000000",consent="yes")
            assert "Franja ocupada" in post(public,"booking","public_book",time="09:15",**common,**details)
            assert "Solicitud registrada" in post(public,"booking","public_book",time="09:45",**common,**details)
            assert "Estado actualizado" in post(admin,"agenda","appointment_status",id="2",status="Confirmada")
            assert "Solicitud ficticia" in get(admin,"clients")
            assert "Solicitud ficticia" not in get(public,"booking")
            assert "Estado actualizado" in post(admin,"agenda","appointment_status",id="2",status="Cancelada")
            assert "Solicitud registrada" in post(public,"booking","public_book",time="09:45",**common,**details)
            # Schedule changes must preserve active bookings; blocks must reject collisions.
            assert "coincide con citas activas" in post(admin,"availability&staff=1","block_add",staff="1",starts=str(date)+"T09:00",ends=str(date)+"T10:00",kind="Reunión")
            assert "Disponibilidad actualizada" in post(admin,"availability&staff=1","block_add",staff="1",starts=str(date)+"T13:00",ends=str(date)+"T15:00",kind="Formación")
            assert "Horario no disponible" in post(admin,"agenda","book",client="1",time="13:15",**common)
            assert "Disponibilidad actualizada" in post(admin,"availability&staff=1","block_remove",staff="1",id="1")
            assert "Cita registrada" in post(admin,"agenda","book",client="1",time="13:15",**common)
            schedule={}
            for weekday in range(1,6):
                schedule[f"open_{weekday}_a"]="09:00"
                schedule[f"close_{weekday}_a"]="14:00"
                schedule[f"open_{weekday}_b"]="15:00"
                schedule[f"close_{weekday}_b"]="18:00"
            assert "Disponibilidad actualizada" in post(admin,"availability&staff=1","schedule_save",staff="1",**schedule)
            assert "Horario no disponible" in post(admin,"agenda","book",client="1",time="14:15",**common)
            assert "Cita registrada" in post(admin,"agenda","book",client="1",time="16:00",**common)
            slots=get(public,"booking&staff=1&service=1&date="+str(date))
            assert "Consultar horas disponibles" in slots and ">15:00</a>" in slots and ">14:15</a>" not in slots
            # Private CRM: update details, search, contacts and communications.
            assert "Ficha de cliente actualizada" in post(admin,"clients&id=1&tab=data","client_edit",client_id="1",name="Cliente fiscal ficticio",email="cliente@example.invalid",kind="Sociedad",tax_id="DEMO-123",tax_regime="IGIC",city="Adeje")
            assert "Cliente fiscal ficticio" in get(admin,"clients&q=DEMO-123")
            assert "Ya existe un cliente" in post(admin,"clients","client",name="Duplicado",tax_id="DEMO-123")
            assert "Ficha de cliente actualizada" in post(admin,"clients&id=1&tab=contacts","contact_save",client_id="1",name="Contacto ficticio",role="Gerencia",email="contacto@example.invalid")
            assert "Contacto ficticio" in get(admin,"clients&id=1&tab=contacts")
            assert "Ficha de cliente actualizada" in post(admin,"clients&id=1&tab=interactions","interaction_add",client_id="1",channel="Llamada",subject="Consulta de prueba")
            assert "Consulta de prueba" in get(admin,"clients&id=1&tab=summary")
            assert "Expediente ficticio" in get(admin,"clients&id=1&tab=cases")
            assert "Consulta" in get(admin,"clients&id=1&tab=appointments")
            assert "Bienvenido" in get(public,"clients&id=1&tab=contacts")
            # Case work and closure guard.
            assert "Expediente actualizado" in post(admin,"cases&id=1","task_add",case_id="1",staff="1",title="Revisar documentación",due=str(date),priority="Alta")
            assert "Revisar documentación" in get(admin,"tasks")
            assert "Complete las tareas pendientes" in post(admin,"cases","case_status",id="1",status="Cerrado")
            assert "Expediente actualizado" in post(admin,"cases&id=1","action_add",case_id="1",staff="1",title="Revisión realizada",minutes="45")
            assert "Revisión realizada" in get(admin,"cases&id=1")
            assert "Expediente actualizado" in post(admin,"cases&id=1","task_toggle",case_id="1",task_id="1",done="1")
            assert "Registro guardado" in post(admin,"cases","case_status",id="1",status="Cerrado")
            assert "Archivo documental actualizado" in post(admin,"documents&client=1","request_add",client_id="1",case_id="1",title="Justificante ficticio",due=str(date))
            assert "Justificante ficticio" in get(admin,"documents&client=1")
            assert "Archivo documental actualizado" in post(admin,"documents&client=1","request_status",client_id="1",request_id="1",status="Recibido")
            assert "Recibido" in get(admin,"documents&client=1")
            assert "Bienvenido" in get(public,"documents&client=1")
            try:
                get(public,"download&version=1")
                raise AssertionError("Private download accessible")
            except urllib.error.HTTPError as error:
                assert error.code==403
            # Configure fake credentials without running the network worker.
            assert "Configuración de correo actualizada" in post(admin,"mail","mail_config",email="despacho@example.invalid",from_name="Despacho de prueba",reminder_hours="24",api_key="re_fake_test_key",enabled="1")
            assert "re_fake_test_key" not in get(admin,"mail")
            assert "Configuración de correo actualizada" in post(admin,"mail","mail_test",email="prueba@example.invalid")
            assert "prueba@example.invalid" in get(admin,"mail")
            assert "Cita registrada" in post(admin,"agenda","book",client="1",time="17:00",**common)
            assert "Confirmación de cita" in get(admin,"mail")
            assert "Configuración de correo actualizada" in post(admin,"mail","mail_config",email="despacho@example.invalid",from_name="Despacho de prueba",reminder_hours="24")
            assert "Bienvenido" in get(public,"mail")
            # Economic pilot: 2 x 100 EUR + 7% IGIC - 15% withholding = 184 EUR.
            assert "Documento económico actualizado" in post(admin,"finance","finance_new",client_id="1",case_id="1",kind="Presupuesto")
            assert "Documento económico actualizado" in post(admin,"finance&id=1","finance_line",doc_id="1",description="Servicio de prueba",quantity="2",unit="100,00",tax_kind="IGIC",tax="7",withholding="15")
            assert "184,00" in get(admin,"finance&id=1")
            assert "Documento económico actualizado" in post(admin,"finance&id=1","finance_status",doc_id="1",status="Presentado")
            assert "Documento económico actualizado" in post(admin,"finance&id=1","finance_status",doc_id="1",status="Aceptado")
            assert "Documento económico actualizado" in post(admin,"finance&id=1","finance_convert",doc_id="1")
            assert "ya tiene un borrador" in post(admin,"finance&id=1","finance_convert",doc_id="1")
            assert "Documento económico actualizado" in post(admin,"finance&id=2","finance_status",doc_id="2",status="Registrado")
            assert "Documento económico actualizado" in post(admin,"finance&id=2","finance_payment",doc_id="2",amount="50",paid_on=str(datetime.datetime.now(ZoneInfo("Atlantic/Canary")).date()),method="Transferencia")
            assert "134,00" in get(admin,"finance&id=2")
            assert "no superar el pendiente" in post(admin,"finance&id=2","finance_payment",doc_id="2",amount="135",paid_on=str(datetime.datetime.now(ZoneInfo("Atlantic/Canary")).date()),method="Transferencia")
            assert "NO VÁLIDO COMO FACTURA FISCAL" in get(admin,"finance-print&id=2")
            assert "Bienvenido" in get(public,"finance&id=2")
            # Private client portal: separate identities and account revocation.
            assert "Acceso al portal actualizado" in post(admin,"portal-admin&client=1","portal_account",client_id="1",email="portal1@example.invalid",password="DemoPortal123!",enabled="1")
            assert "Acceso al portal actualizado" in post(admin,"portal-admin&client=2","portal_account",client_id="2",email="portal2@example.invalid",password="DemoPortal456!",enabled="1")
            customer=browser(); other=browser()
            assert "Cliente fiscal ficticio" in post(customer,"portal","portal_login",email="portal1@example.invalid",password="DemoPortal123!")
            assert "Expediente ficticio" in get(customer,"portal&tab=cases")
            assert "Servicio de prueba" in get(customer,"portal&tab=finance")
            assert "BOR-000002" not in get(customer,"portal&tab=finance")
            assert "Bienvenido" in get(customer,"clients")
            assert "ÁREA PRIVADA DEL CLIENTE" in post(other,"portal","portal_login",email="portal2@example.invalid",password="DemoPortal456!")
            assert "Expediente ficticio" not in get(other,"portal&tab=cases&client=1")
            assert "Servicio de prueba" not in get(other,"portal&tab=finance&client=1")
            assert "Solicitud registrada" in post(customer,"booking","public_book",staff="1",service="1",date=str(date),time="11:00",mode="Presencial",consent="yes")
            assert "11:00" in get(customer,"portal&tab=appointments")
            assert "Contraseña actualizada" in post(customer,"portal&tab=password","portal_password",current="DemoPortal123!",password="DemoPortalNew123!",repeat="DemoPortalNew123!")
            assert "Acceso al portal actualizado" in post(admin,"portal-admin&client=1","portal_account",client_id="1",email="portal1@example.invalid")
            assert "Correo de acceso" in get(customer,"portal")
            # Single-office staff roles and server-side assignment checks.
            assert "Organización actualizada" in post(admin,"organization","team_department",name="Fiscal")
            assert "Organización actualizada" in post(admin,"organization","team_site",name="Sede ficticia",address="Dirección de prueba")
            assert "Organización actualizada" in post(admin,"staff&id=1","team_profile",staff_id="1",name="Profesional fiscal",department="Fiscal",site_id="1",position="Asesor")
            assert "Registro guardado" in post(admin,"staff","staff",name="Recepción ficticia")
            assert "Organización actualizada" in post(admin,"staff&id=1","team_account",staff_id="1",email="staff1@example.invalid",password="DemoStaff123!",role="Profesional",enabled="1")
            assert "Organización actualizada" in post(admin,"staff&id=2","team_account",staff_id="2",email="staff2@example.invalid",password="DemoStaff456!",role="Recepción",enabled="1")
            assert "Registro guardado" in post(admin,"cases","case",client="1",staff="1",title="Trabajo asignado")
            assert "Expediente actualizado" in post(admin,"cases&id=2","task_add",case_id="2",staff="1",title="Tarea propia",due=str(date),priority="Normal")
            assert "Expediente actualizado" in post(admin,"cases&id=2","task_add",case_id="2",staff="2",title="Tarea ajena",due=str(date),priority="Normal")
            employee=browser(); reception=browser()
            assert "Mis citas" in post(employee,"team","team_login",email="staff1@example.invalid",password="DemoStaff123!")
            assert "Tarea propia" in get(employee,"team")
            assert "Tarea ajena" not in get(employee,"team")
            assert "Tarea no disponible" in post(employee,"team","team_task",task_id="3",done="1")
            assert "Operación guardada" in post(employee,"team","team_task",task_id="2",done="1")
            assert "Bienvenido" in get(employee,"clients")
            assert "Acceso restringido" in post(employee,"team","team_department",name="No autorizado")
            assert "Agenda general" in post(reception,"team","team_login",email="staff2@example.invalid",password="DemoStaff456!")
            assert "Acceso restringido" in post(reception,"team","team_task",task_id="3",done="1")
            assert "Organización actualizada" in post(admin,"staff&id=1","team_account",staff_id="1",email="staff1@example.invalid",role="Profesional")
            assert "Correo de acceso" in get(employee,"team")
            # Portal self-service: reject cross-client actions and preserve old booking on conflict.
            assert "Acceso al portal actualizado" in post(admin,"portal-admin&client=1","portal_account",client_id="1",email="portal1@example.invalid",password="DemoPortalNew123!",enabled="1")
            assert "Cliente fiscal ficticio" in post(customer,"portal","portal_login",email="portal1@example.invalid",password="DemoPortalNew123!")
            assert "Cita no disponible" in post(other,"portal&tab=appointments","portal_cancel_appointment",appointment_id="1",confirm="yes")
            assert "Franja ocupada" in post(customer,"portal&tab=appointments","portal_reschedule",appointment_id="1",date=str(date),time="09:45")
            assert "Confirmada" in get(customer,"portal&tab=appointments")
            assert "Confirme la cancelación" in post(customer,"portal&tab=appointments","portal_cancel_appointment",appointment_id="1")
            assert "Operación del portal registrada" in post(customer,"portal&tab=appointments","portal_reschedule",appointment_id="1",date=str(date),time="12:00")
            listing=get(customer,"portal&tab=appointments")
            assert "12:00" in listing and "Cancelada" in listing
            # Quote decisions must be made by owner, only once and while valid.
            assert "Documento económico actualizado" in post(admin,"finance","finance_new",client_id="1",kind="Presupuesto",due=str(date))
            assert "Documento económico actualizado" in post(admin,"finance&id=3","finance_line",doc_id="3",description="Propuesta de autoservicio",quantity="1",unit="100",tax_kind="IGIC",tax="7",withholding="0")
            assert "Documento económico actualizado" in post(admin,"finance&id=3","finance_status",doc_id="3",status="Presentado")
            assert "Presupuesto no disponible" in post(other,"portal&tab=finance","portal_quote_decide",doc_id="3",decision="Aceptado",confirm="yes")
            assert "Confirme expresamente" in post(customer,"portal&tab=finance","portal_quote_decide",doc_id="3",decision="Aceptado")
            assert "Operación del portal registrada" in post(customer,"portal&tab=finance","portal_quote_decide",doc_id="3",decision="Aceptado",confirm="yes")
            assert "Decisión registrada desde el portal" in get(customer,"portal&tab=finance")
            assert "Presupuesto no disponible" in post(customer,"portal&tab=finance","portal_quote_decide",doc_id="3",decision="Rechazado",confirm="yes")
            # Monthly contracts and case margin.
            period=datetime.datetime.now(ZoneInfo("Atlantic/Canary")).strftime("%Y-%m")
            assert "Gestión recurrente actualizada" in post(admin,"contracts","contract_new",client_id="1",case_id="1",title="Iguala fiscal",first_month=period,amount="200",tax_kind="IGIC",tax="7",withholding="15")
            assert "Gestión recurrente actualizada" in post(admin,"contracts","contract_generate",contract_id="1",period=period)
            assert "La cuota del periodo ya existe" in post(admin,"contracts","contract_generate",contract_id="1",period=period)
            assert "Gestión recurrente actualizada" in post(admin,"contracts","contract_batch",period=period)
            assert "BOR-000004" in get(admin,"contracts")
            assert "184,00" in get(admin,"finance&id=4")
            assert "Gestión recurrente actualizada" in post(admin,"contracts","contract_status",contract_id="1",status="Suspendido")
            assert "Contrato no activo" in post(admin,"contracts","contract_generate",contract_id="1",period=period)
            assert "Incompleto" in get(admin,"reports")
            assert "Gestión recurrente actualizada" in post(admin,"reports","staff_cost",staff_id="1",hourly="40")
            assert "Gestión recurrente actualizada" in post(admin,"reports","case_expense",case_id="1",incurred_on=str(datetime.datetime.now(ZoneInfo("Atlantic/Canary")).date()),description="Gasto de prueba",amount="10")
            assert "160,00" in get(admin,"reports")
            assert "Bienvenido" in get(customer,"reports")
            # Branding is public, changes are administrator-only.
            assert "Identidad corporativa actualizada" in post(admin,"branding","brand_save",commercial_name="Despacho Atlántico Demo",tagline="Asesoramiento profesional",palette="atlantic")
            assert "Despacho Atlántico Demo" in get(public,"booking")
            assert "palette-atlantic" in get(customer,"portal")
            assert "Acceso restringido" in post(customer,"portal","brand_save",commercial_name="No autorizado",palette="classic")
            assert "Despacho Atlántico Demo" in get(admin,"home")
            assert "Tareas vencidas" in get(admin,"home")
            assert "Documentos por revisar" in get(admin,"home")
            assert "no autorizado" not in get(public,"booking").lower()
            assert "Identidad corporativa actualizada" in post(admin,"branding","brand_save",commercial_name="Despacho360",tagline="Gestión profesional",palette="classic")
            # AI offline workflow and human review, no external requests.
            assert "Confirme que el contexto" in post(admin,"assistant","ai_prepare",kind="Correo profesional",context="Caso ficticio")
            assert "Prompt preparado para copiar" in post(admin,"assistant","ai_prepare",kind="Correo profesional",context="Caso ficticio",anonymous="yes")
            assert "Confirme la revisión humana" in post(admin,"assistant","ai_save",kind="Correo profesional",title="Borrador de prueba",body="Texto ficticio",status="Revisado",anonymous="yes")
            assert "Borrador guardado localmente" in post(admin,"assistant","ai_save",kind="Correo profesional",title="Borrador de prueba",body="Texto ficticio",status="Revisado",anonymous="yes",reviewed="yes")
            assert "Borrador de prueba" in get(admin,"assistant")
            assert "La API no está habilitada" in post(admin,"assistant","ai_generate",kind="Correo profesional",context="Caso ficticio",anonymous="yes",external="yes")
            assert "Configuración IA actualizada" in post(admin,"assistant","ai_config",model="gpt-4.1-mini",max_tokens="1600",api_key="sk-fake_test_key",enabled="1")
            assert "sk-fake_test_key" not in get(admin,"assistant")
            assert "Autorice expresamente" in post(admin,"assistant","ai_generate",kind="Correo profesional",context="Caso ficticio",anonymous="yes")
            assert "Clave retirada" in post(admin,"assistant","ai_remove_key")
            assert "Bienvenido" in get(customer,"assistant")
            assert "Acceso restringido" in post(customer,"portal","ai_config",model="gpt-4.1-mini",max_tokens="1600")
            # Maintenance and global session revocation.
            Path(data,"maintenance.flag").touch()
            try:
                get(public,"booking")
                raise AssertionError("Maintenance not enforced")
            except urllib.error.HTTPError as ex:
                assert ex.code==503
            Path(data,"maintenance.flag").unlink()
            assert "Actividad del despacho" in get(admin,"home")
            Path(data,"session.epoch").write_text("test-epoch-change")
            assert "Bienvenido" in get(admin,"home")
            assert "Correo de acceso" in get(customer,"portal")
            assert "Correo de acceso" in get(reception,"team")
            assert "Actividad del despacho" in post(admin,"home","login",password="Pilot-test-1234")
            assert "Actividad del despacho" in get(admin,"home")
            assert "OK: esquema" in subprocess.check_output(["php",str(ROOT/"public/index.php"),"health-check"],env=env,text=True)
            # Corrections preserve original duration and prevent unsafe automatic merging.
            assert "Registro actualizado" in post(admin,"services","service_edit",id="1",name="Consulta",duration="60",price="65,50")
            assert "65,50" in get(admin,"services")
            assert "Solicitud registrada" in post(public,"booking","public_book",time="15:00",**common,name="Cliente por verificar",email="cliente@example.invalid",phone="000000000",consent="yes")
            import sqlite3
            with sqlite3.connect(Path(data,"despacho.sqlite")) as db:
                pending=db.execute("SELECT id FROM appointments WHERE contact_name='Cliente por verificar'").fetchone()[0]
            assert "Existe una ficha con ese correo" in post(admin,"agenda","appointment_status",id=str(pending),status="Confirmada")
            assert "Confirme que ha comprobado" in post(admin,"agenda","appointment_link",id=str(pending),client="1")
            assert "Registro actualizado" in post(admin,"agenda","appointment_link",id=str(pending),client="1",verified="yes")
            assert "Estado actualizado" in post(admin,"agenda","appointment_status",id=str(pending),status="Confirmada")
            assert "Franja ocupada" in post(admin,"agenda","admin_reschedule",id=str(pending),staff="1",date=str(date),time="16:00",reason="Prueba",verified="yes")
            assert "Registro actualizado" in post(admin,"agenda","admin_reschedule",id=str(pending),staff="2",date=str(date),time="10:00",reason="Cambio de profesional",verified="yes")
            with sqlite3.connect(Path(data,"despacho.sqlite")) as db:
                original=db.execute("SELECT status FROM appointments WHERE id=?",(pending,)).fetchone()[0]
                new=db.execute("SELECT a.starts,a.ends,a.status,a.client_id FROM appointments a JOIN admin_reschedules r ON r.new_id=a.id WHERE r.old_id=?",(pending,)).fetchone()
                assert original=="Cancelada" and new==(str(date)+" 10:00",str(date)+" 11:00","Confirmada",1)
            # Administrator exports and permission checks.
            export=get(admin,"export-csv&kind=clients")
            assert "Nombre;NIF;Correo" in export and "Cliente fiscal ficticio" in export
            for kind in ["agenda","tasks","finance","contracts","margin"]:
                assert get(admin,"export-csv&kind="+kind).startswith("\ufeff")
            try:
                get(public,"export-csv&kind=clients")
                raise AssertionError("Private export accessible")
            except urllib.error.HTTPError as error:
                assert error.code==403
            assert "Doble factor del administrador" in get(admin,"security")
            # Reusable procedures: transactional creation, relative dates and duplicate guard.
            assert "Registro guardado" in post(admin,"cases","case",client="1",staff="1",title="Expediente plantilla de prueba")
            with sqlite3.connect(Path(data,"despacho.sqlite")) as db:
                proc_case=db.execute("SELECT id FROM cases WHERE title='Expediente plantilla de prueba'").fetchone()[0]
            assert "Plantilla de procedimiento actualizada" in post(admin,"procedures","procedure_new",name="Alta de cliente",description="Procedimiento interno ficticio")
            assert "Plantilla de procedimiento actualizada" in post(admin,"procedures","procedure_item",template_id="1",kind="Tarea",title="Revisión inicial",offset_days="0",priority="Alta")
            assert "Plantilla de procedimiento actualizada" in post(admin,"procedures","procedure_item",template_id="1",kind="Documento",title="Documentación de prueba",offset_days="7",priority="Normal")
            assert "Confirme los plazos" in post(admin,"procedures","procedure_apply",template_id="1",case_id=str(proc_case),base_date=str(date))
            assert "Plantilla de procedimiento actualizada" in post(admin,"procedures","procedure_apply",template_id="1",case_id=str(proc_case),base_date=str(date),confirm="yes")
            assert "La plantilla ya se aplicó" in post(admin,"procedures","procedure_apply",template_id="1",case_id=str(proc_case),base_date=str(date),confirm="yes")
            with sqlite3.connect(Path(data,"despacho.sqlite")) as db:
                assert db.execute("SELECT title,due FROM case_tasks WHERE case_id=?",(proc_case,)).fetchall()==[("Revisión inicial",str(date))]
                assert db.execute("SELECT title,due FROM document_requests WHERE case_id=?",(proc_case,)).fetchall()==[("Documentación de prueba",str(date+datetime.timedelta(days=7)))]
            assert "Acceso restringido" in post(public,"booking","procedure_new",name="No autorizado")
            # PDF access must remain private.
            for route in ["finance-pdf&id=1","case-pdf&id="+str(proc_case)]:
                try:
                    get(public,route)
                    raise AssertionError("Private PDF accessible")
                except urllib.error.HTTPError as error:
                    assert error.code==403
                with admin.open(base+"?p="+route,timeout=25) as response:
                    assert response.headers.get_content_type()=="application/pdf"
                    assert response.read().startswith(b"%PDF-")
            # Operational staff permissions: re-enable accounts after session-epoch test.
            assert "Organización actualizada" in post(admin,"staff&id=1","team_account",staff_id="1",email="staff1@example.invalid",role="Profesional",enabled="1")
            assert "Mis citas" in post(employee,"team","team_login",email="staff1@example.invalid",password="DemoStaff123!")
            assert "Agenda general" in post(reception,"team","team_login",email="staff2@example.invalid",password="DemoStaff456!")
            assert "Operación guardada" in post(employee,"team","team_record_action",case_id=str(proc_case),title="Revisión profesional propia",minutes="30",notes="Actuación ficticia")
            assert "Operación guardada" in post(employee,"team","team_case_progress",case_id=str(proc_case),status="En tramitación")
            assert "Acceso restringido" in post(reception,"team","team_record_action",case_id=str(proc_case),title="No permitido",minutes="30")
            assert "Registro guardado" in post(admin,"cases","case",client="1",staff="2",title="Expediente ajeno de prueba")
            with sqlite3.connect(Path(data,"despacho.sqlite")) as db:
                foreign_case=db.execute("SELECT id FROM cases WHERE title='Expediente ajeno de prueba'").fetchone()[0]
            assert "Expediente no disponible" in post(employee,"team","team_record_action",case_id=str(foreign_case),title="No permitido",minutes="10")
            assert "Expediente ajeno de prueba" not in get(employee,"team")
            assert "Acceso restringido" in post(employee,"team","reception_book",client="1",staff="2",service="1",date=str(date),time="11:00",mode="Presencial",verified="yes")
            assert "Operación guardada" in post(reception,"team","reception_book",client="1",staff="2",service="1",date=str(date),time="11:00",mode="Presencial",verified="yes")
            assert "Franja ocupada" in post(reception,"team","reception_book",client="1",staff="2",service="1",date=str(date),time="11:00",mode="Presencial",verified="yes")
            with sqlite3.connect(Path(data,"despacho.sqlite")) as db:
                reception_id=db.execute("SELECT id FROM appointments WHERE staff_id=2 AND starts=?",(str(date)+" 11:00",)).fetchone()[0]
                assert db.execute("SELECT staff_id,minutes FROM case_actions WHERE case_id=?",(proc_case,)).fetchall()==[(1,30)]
            assert "Operación guardada" in post(reception,"team","reception_status",appointment_id=str(reception_id),status="Cancelada",verified="yes")
            assert "Bienvenido" in get(reception,"finance")
            # Additional PDF and XLSX reports use the same administrator authorization.
            for route in ["contract-pdf&id=1","margin-pdf","payment-pdf&id=1"]:
                with admin.open(base+"?p="+route,timeout=30) as response:
                    assert response.headers.get_content_type()=="application/pdf"
                    assert response.read().startswith(b"%PDF-")
            for kind in ["clients","agenda","tasks","finance","contracts","margin"]:
                route="export-xlsx&kind="+kind
                try:
                    with admin.open(base+"?p="+route,timeout=40) as response:
                        assert response.headers.get_content_type()=="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",kind
                        assert response.read().startswith(b"PK"),kind
                except urllib.error.HTTPError as error:
                    raise AssertionError(f"XLSX {kind}: HTTP {error.code} {error.read().decode(errors='replace')}") from error
            for route in ["export-xlsx&kind=clients","contract-pdf&id=1","margin-pdf","payment-pdf&id=1"]:
                try:
                    get(public,route)
                    raise AssertionError("Private report accessible")
                except urllib.error.HTTPError as error:
                    assert error.code==403
            # Fiscal laboratory remains isolated from real issuance and accounting.
            assert "Configuración o simulación registrada" in post(admin,"fiscal","fiscal_config",issuer_name="Emisor ficticio",issuer_tax="DEMO-EMISOR",issuer_address="Domicilio de prueba",territory="Canarias")
            assert "Configuración o simulación registrada" in post(admin,"fiscal","fiscal_series",code="2026")
            assert "EMISIÓN FISCAL BLOQUEADA" in get(admin,"fiscal&doc=2")
            assert "Configuración o simulación registrada" in post(admin,"fiscal","fiscal_simulate",doc_id="2",series_id="1",confirm="yes")
            assert "SIM-2026-000001" in get(admin,"fiscal")
            assert "ya tiene una simulación" in post(admin,"fiscal","fiscal_simulate",doc_id="2",series_id="1",confirm="yes")
            assert "Seleccione un borrador de factura" in post(admin,"fiscal","fiscal_simulate",doc_id="1",series_id="1",confirm="yes")
            assert "Acceso restringido" in post(public,"booking","fiscal_series",code="NO")
            import json
            with sqlite3.connect(Path(data,"despacho.sqlite")) as db:
                payload=json.loads(db.execute("SELECT payload FROM fiscal_test_records").fetchone()[0])
                assert payload["mode"]=="SIMULACION_LOCAL_NO_FISCAL"
                assert payload["data"]["gross"]==21400 and payload["data"]["payable"]==18400
                assert db.execute("SELECT next_number FROM fiscal_test_series").fetchone()[0]==2
                assert db.execute("SELECT status FROM finance_docs WHERE id=2").fetchone()[0]=="Registrado"
            # Rectification by differences: original base 200, IGIC 14, retention 30.
            assert "Ajuste de simulación registrado" in post(admin,"fiscal-adjust","fiscal_adjust",original_id="1",kind="Diferencias",reason="Reducción ficticia",base="-50",retention="-7,50",confirm="yes")
            assert "AJ-SIM-000001" in get(admin,"fiscal-adjust")
            assert "ya tiene un ajuste" in post(admin,"fiscal-adjust","fiscal_adjust",original_id="1",kind="Anulación de registro",reason="Duplicado",confirm="yes")
            assert "Acceso restringido" in post(public,"booking","fiscal_adjust",original_id="1",kind="Anulación de registro",reason="No autorizado",confirm="yes")
            with sqlite3.connect(Path(data,"despacho.sqlite")) as db:
                p=json.loads(db.execute("SELECT payload FROM fiscal_test_adjustments WHERE id=1").fetchone()[0])
                assert p["values"]["corrected"]["base"]==15000
                assert p["values"]["corrected"]["tax"]==1050
                assert p["values"]["corrected"]["retention"]==2250
                assert p["values"]["corrected"]["payable"]==13800
                assert p["values"]["difference"]["payable"]==-4600
                assert db.execute("SELECT status FROM finance_docs WHERE id=2").fetchone()[0]=="Registrado"
                assert db.execute("SELECT count(*) FROM fiscal_test_records").fetchone()[0]==1
                try:
                    db.execute("UPDATE fiscal_test_adjustments SET reason='changed' WHERE id=1")
                    raise AssertionError("Adjustment was editable")
                except sqlite3.IntegrityError:
                    pass
            # SOAP laboratory: request stays fixed, no actual submission.
            assert "Operación local de laboratorio registrada" in post(admin,"vf-queue","vf_queue_add",confirm="yes")
            assert "ya está en la cola" in post(admin,"vf-queue","vf_queue_add",confirm="yes")
            assert "Operación local de laboratorio registrada" in post(admin,"vf-queue","vf_queue_run",queue_id="1",scenario="timeout",confirm="yes")
            assert "Sin respuesta" in get(admin,"vf-queue")
            assert "Respete el tiempo de espera" in post(admin,"vf-queue","vf_queue_run",queue_id="1",scenario="mixed",confirm="yes")
            with sqlite3.connect(Path(data,"despacho.sqlite")) as db:
                original=db.execute("SELECT digest,request_xml FROM vf_lab_queue WHERE id=1").fetchone()
                # Advance the simulated clock without sleeping; do not modify the request.
                db.execute("UPDATE vf_lab_queue SET retry_after=0 WHERE id=1")
            assert "Operación local de laboratorio registrada" in post(admin,"vf-queue","vf_queue_run",queue_id="1",scenario="mixed",confirm="yes")
            assert "AceptadoConErrores" in get(admin,"vf-queue")
            assert "Lote no disponible" in post(admin,"vf-queue","vf_queue_run",queue_id="1",scenario="correct",confirm="yes")
            assert "Solo se puede revisar el último intento final" in post(admin,"vf-queue","vf_lab_review",attempt_id="1",note="Intento no final",confirm="yes")
            assert "Revisión de laboratorio registrada" in post(admin,"vf-queue","vf_lab_review",attempt_id="2",note="Revisión ficticia de resultados",confirm="yes")
            assert "ya tiene una revisión registrada" in post(admin,"vf-queue","vf_lab_review",attempt_id="2",note="Duplicada",confirm="yes")
            assert "Acceso restringido" in post(public,"booking","vf_lab_review",attempt_id="2",note="No permitido",confirm="yes")
            assert "Aceptado con incidencias" in get(admin,"vf-queue")
            assert "Revisión ficticia de resultados" in get(admin,"vf-queue")
            with sqlite3.connect(Path(data,"despacho.sqlite")) as db:
                assert db.execute("SELECT digest,request_xml FROM vf_lab_queue WHERE id=1").fetchone()==original
                attempts=db.execute("SELECT scenario,result_json FROM vf_lab_attempts ORDER BY id").fetchall()
                assert [a[0] for a in attempts]==["timeout","mixed"]
                assert json.loads(attempts[1][1])["csv"]=="SIM-CSV-00000001"
            assert "Acceso restringido" in post(public,"booking","vf_queue_add",confirm="yes")
            try:
                get(public,"vf-queue-xml&id=1")
                raise AssertionError("Private SOAP accessible")
            except urllib.error.HTTPError as error:
                assert error.code==403
            print("OK: authentication, clients, staff, services, cases, appointments, overlap, confirmation, cancellation and public privacy.")
        finally:
            server.terminate();server.wait(timeout=5)
