/* Responsive controls, progressive enhancement, no external scripts. */
document.addEventListener("DOMContentLoaded", () => {
  const button = document.querySelector(".mobile-menu-toggle");
  const content = document.getElementById("sidebar-content");
  if (button && content) {
    const mobile = matchMedia("(max-width: 640px)");
    let expanded = false;
    function sync() {
      button.hidden = !mobile.matches;
      content.hidden = mobile.matches && !expanded;
      button.setAttribute("aria-expanded", String(!content.hidden));
      button.textContent = expanded ? "Cerrar menú de gestión" : "Menú de gestión";
    }
    button.addEventListener("click", () => { expanded = !expanded; sync(); });
    mobile.addEventListener("change", () => { expanded = false; sync(); });
    sync();
  }
  // Focusable scroll regions only if horizontal scrolling is actually needed.
  const regions = document.querySelectorAll(".table, .calendar-scroll");
  function markRegions() {
    for (const region of regions) {
      const overflow = region.scrollWidth > region.clientWidth + 2;
      if (overflow) {
        region.tabIndex = 0;
        region.setAttribute("role", "region");
        region.setAttribute("aria-label", region.classList.contains("calendar-scroll") ? "Calendario, desplazamiento horizontal" : "Tabla, desplazamiento horizontal");
        region.classList.add("scrollable-region");
      } else {
        region.removeAttribute("tabindex");
        region.removeAttribute("role");
        region.removeAttribute("aria-label");
        region.classList.remove("scrollable-region");
      }
    }
  }
  markRegions();
  window.addEventListener("resize", markRegions);
});