/**
 * Menyinkronkan status buka/tutup sidebar untuk navigasi mobile.
 *
 * @param {HTMLButtonElement} button Tombol pemicu navigasi.
 * @param {HTMLElement} sidebar Elemen sidebar yang dikendalikan.
 * @returns {void}
 */
function initSidebarToggle(button, sidebar) {
  const overlay = document.querySelector("[data-sidebar-overlay]");

  /**
   * Mengatur status buka/tutup sidebar beserta atribut aksesibilitasnya.
   *
   * @param {boolean} open True untuk membuka sidebar.
   * @returns {void}
   */
  const setOpen = (open) => {
    sidebar.dataset.open = open ? "true" : "false";
    button.setAttribute("aria-expanded", open ? "true" : "false");
    button.setAttribute("aria-label", open ? "Tutup navigasi" : "Buka navigasi");
    if (overlay instanceof HTMLElement) {
      overlay.classList.toggle("hidden", !open);
    }
  };

  setOpen(false);

  button.addEventListener("click", () => {
    setOpen(sidebar.dataset.open !== "true");
  });

  document.addEventListener("click", (event) => {
    if (!(event.target instanceof Node)) {
      return;
    }
    if (sidebar.dataset.open !== "true") {
      return;
    }
    if (sidebar.contains(event.target) || button.contains(event.target)) {
      return;
    }
    setOpen(false);
  });

  document.addEventListener("keydown", (event) => {
    if (event.key === "Escape" && sidebar.dataset.open === "true") {
      setOpen(false);
      button.focus();
    }
  });
}

const appSidebar = document.getElementById("app-sidebar");
const sidebarToggle = document.querySelector("[data-sidebar-toggle]");
if (appSidebar instanceof HTMLElement && sidebarToggle instanceof HTMLButtonElement) {
  initSidebarToggle(sidebarToggle, appSidebar);
}
