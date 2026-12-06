/* Progressive enhancement of native selects. Only same-origin read-only lookups. */
document.addEventListener("DOMContentLoaded", () => {
  for (const root of document.querySelectorAll(".lookup")) {
    const select = root.querySelector("select");
    const tools = root.querySelector(".lookup-tools");
    const input = tools.querySelector("input");
    const previous = tools.querySelector(".lookup-prev");
    const next = tools.querySelector(".lookup-next");
    const search = tools.querySelector(".lookup-search");
    const status = tools.querySelector("[role=status]");
    let page = 1, term = "", busy = false, more = root.dataset.more === "1";
    tools.hidden = false;
    function buttons() {
      previous.disabled = busy || page === 1;
      next.disabled = busy || !more;
      search.disabled = busy;
    }
    function clientScope() {
      if (root.dataset.kind !== "client-cases") return root.dataset.client;
      const form = root.closest("form");
      const client = form?.querySelector('select[name="client_id"]');
      return client ? client.value : root.dataset.client;
    }
    let generation = 0;
    async function load(target, query) {
      const current = ++generation;
      busy = true; buttons(); status.textContent = "Buscando…";
      const chosen = select.value;
      const params = new URLSearchParams({p:"lookup",kind:root.dataset.kind,q:query,pg:String(target),selected:chosen,client:clientScope() || "0"});
      try {
        const response = await fetch("?" + params, {credentials:"same-origin",cache:"no-store"});
        if (!response.ok) throw new Error("lookup");
        const data = await response.json();
        if (current !== generation) return;
        if (!Array.isArray(data.items)) throw new Error("format");
        const placeholder = select.options[0].textContent;
        select.replaceChildren(new Option(placeholder,""));
        for (const item of data.items) select.add(new Option(String(item.label),String(item.id)));
        if (Array.from(select.options).some(option => option.value === chosen)) select.value = chosen;
        page = target; term = query; more = !!data.more;
        status.textContent = data.items.length ? "Página " + page + " · " + data.items.length + " opciones" : "No se encontraron resultados.";
      } catch {
        if (current === generation) status.textContent = "No se pudo buscar. Compruebe su sesión e inténtelo de nuevo.";
      } finally {
        if (current === generation) {busy = false;buttons();}
      }
    }
    search.addEventListener("click", () => load(1,input.value.trim()));
    input.addEventListener("keydown", event => {
      if(event.key === "Enter") {event.preventDefault();if(!busy)load(1,input.value.trim());}
    });
    previous.addEventListener("click", () => {if(!busy && page>1)load(page-1,term);});
    next.addEventListener("click", () => {if(!busy && more)load(page+1,term);});
    if (root.dataset.kind === "client-cases") {
      const client = root.closest("form")?.querySelector('select[name="client_id"]');
      if (client) client.addEventListener("change", () => {
        select.replaceChildren(new Option(select.options[0].textContent,""));
        input.value = "";load(1,"");
      });
    }
    buttons();
  }
});
