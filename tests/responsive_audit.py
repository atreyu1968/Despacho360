"""Responsive browser checks against the same disposable fixture as capture_screens.py."""
import json
from pathlib import Path
from playwright.sync_api import Page
ADMIN_ROUTES=["home","agenda","agenda&view=day","agenda&view=month","availability","clients","clients&id=1&tab=data","staff","staff&id=1","organization","branding","services","cases","cases&id=1","tasks","procedures","documents&client=1","portal-admin&client=1","mail","assistant","finance","finance&id=1","contracts","reports","fiscal","fiscal-adjust","vf-technical","vf-queue","security","audit","readiness"]
PORTAL_ROUTES=["portal","portal&tab=appointments","portal&tab=cases","portal&tab=documents","portal&tab=finance","portal&tab=password"]
SIZES=[("desktop",1440,900),("portatil13",1280,720),("tableta",768,1024),("movil",390,844),("movil-estrecho",360,800)]
def audit_layout(admin:Page,public:Page,client:Page,reception:Page,direction:Page,url:str,output:Path):
    metrics=[]
    problems=[]
    def save():
        (output.parent.parent/"responsive-results.json").write_text(json.dumps({"checks":len(metrics),"overflows":problems,"results":metrics},ensure_ascii=False,indent=2))
    # No content is hidden to pass: only intentional table/calendar scroll containers.
    for name,w,h in SIZES:
        for actor,pg,routes in [("admin",admin,ADMIN_ROUTES),("public",public,["booking","help"]),("cliente",client,PORTAL_ROUTES),("recepcion",reception,["team"]),("direccion",direction,["team"])]:
            pg.set_viewport_size({"width":w,"height":h})
            for route in routes:
                res=pg.goto(url+"?p="+route,wait_until="domcontentloaded")
                pg.wait_for_function("document.readyState === 'complete'")
                assert res and res.ok,(actor,route,res.status if res else None)
                data=pg.evaluate("""() => ({
                  viewport:document.documentElement.clientWidth,
                  scroll:document.documentElement.scrollWidth,
                  title:document.querySelector('main h1')?.textContent || '',
                  mainWidth:document.querySelector('main')?.getBoundingClientRect().width || 0,
                  regions:[...document.querySelectorAll('.table,.calendar-scroll')].filter(e=>e.scrollWidth>e.clientWidth+2).length,
                  offenders:[...document.querySelectorAll('main *')].filter(e=>{
                    if(e.closest('.table,.calendar-scroll')||!e.getClientRects().length)return false;
                    const b=e.getBoundingClientRect();return b.right>innerWidth+3 && b.width>0;
                  }).slice(0,5).map(e=>e.tagName+'.'+String(e.className).slice(0,80))
                })""")
                data.update(actor=actor,route=route,size=name)
                metrics.append(data)
                if data["scroll"]>data["viewport"]+2:
                    problems.append(data)
                save()
                if actor=="admin":
                    assert "Bienvenido a Despacho360" not in data["title"],(actor,route,"session lost")
                    if w<=640:
                        assert pg.locator(".mobile-menu-toggle").is_visible(),(actor,route,name,"menu missing")
                        assert pg.locator("#sidebar-content").is_hidden(),(actor,route,name,"menu not collapsed")
            # Capture only representative viewport, no giant full-page image.
        if name in ["portatil13","tableta","movil","movil-estrecho"]:
            admin.goto(url+"?p=home")
            admin.screenshot(path=str(output/f"76-panel-{name}.png"),animations="disabled")
            admin.goto(url+"?p=agenda")
            admin.screenshot(path=str(output/f"77-agenda-{name}.png"),animations="disabled")
            if name=="movil":
                toggle=admin.locator(".mobile-menu-toggle")
                toggle.click()
                assert toggle.get_attribute("aria-expanded")=="true"
                assert admin.locator("#sidebar-content").is_visible()
                admin.locator("nav summary").filter(has_text="Trabajo profesional").click()
                admin.locator('nav a[href="?p=cases"]').click()
                assert admin.locator("main h1").inner_text()=="Expedientes"
                assert admin.locator("#sidebar-content").is_hidden()
                admin.goto(url+"?p=home")
                admin.locator(".mobile-menu-toggle").click()
                admin.screenshot(path=str(output/"78-menu-movil.png"),animations="disabled")
                admin.locator(".mobile-menu-toggle").click()
                client.goto(url+"?p=portal&tab=appointments")
                client.screenshot(path=str(output/"79-portal-movil.png"),animations="disabled")
                public.goto(url+"?p=booking")
                public.screenshot(path=str(output/"80-reservas-movil.png"),animations="disabled")
    (output.parent.parent/"responsive-results.json").write_text(json.dumps({"checks":len(metrics),"overflows":problems,"results":metrics},ensure_ascii=False,indent=2))
    print("RESPONSIVE:",len(metrics),"page/viewport checks;",len(problems),"document overflows")
    if problems:
        print(json.dumps(problems,ensure_ascii=False,indent=2))
        raise AssertionError("Unexpected horizontal document overflow")
    admin.set_viewport_size({"width":1440,"height":900})
