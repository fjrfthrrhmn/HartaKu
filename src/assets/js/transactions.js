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

/**
 * Menghubungkan tombol pemicu dengan dialog tambah/ubah transaksi.
 *
 * @param {HTMLDialogElement} dialog Dialog transaksi.
 * @returns {void}
 */
function initTransactionDialog(dialog) {
  const supportsModal = typeof dialog.showModal === "function";
  /** @type {HTMLElement|null} */
  let activeTrigger = null;

  /**
   * Membuka dialog sebagai modal dengan fallback atribut open.
   *
   * @returns {void}
   */
  const openDialog = () => {
    if (!supportsModal) {
      dialog.setAttribute("open", "");
      return;
    }
    if (dialog.open) {
      dialog.close();
    }
    dialog.showModal();
  };

  document.querySelectorAll('[data-open-dialog="transaction-dialog"]').forEach((trigger) => {
    trigger.addEventListener("click", (event) => {
      if (!supportsModal) {
        return;
      }
      event.preventDefault();
      activeTrigger = trigger instanceof HTMLElement ? trigger : null;
      openDialog();
    });
  });

  dialog.querySelectorAll("[data-close-dialog]").forEach((button) => {
    button.addEventListener("click", () => {
      if (dialog.open) {
        dialog.close();
      }
    });
  });

  dialog.addEventListener("click", (event) => {
    if (event.target === dialog && dialog.open) {
      dialog.close();
    }
  });

  dialog.addEventListener("close", () => {
    if (activeTrigger !== null) {
      activeTrigger.focus({ preventScroll: true });
      activeTrigger = null;
    }
  });

  if (!supportsModal || dialog.dataset.autoOpen !== "true" || !dialog.open) {
    return;
  }

  // Dialog server-rendered dengan atribut open diubah menjadi modal native.
  dialog.close();
  dialog.showModal();

  const alert = dialog.querySelector(".alert");
  if (alert instanceof HTMLElement) {
    alert.setAttribute("tabindex", "-1");
    alert.focus({ preventScroll: true });
  }
}

/**
 * Menghubungkan form hapus baris dengan dialog konfirmasi hapus.
 *
 * @param {HTMLDialogElement} dialog Dialog konfirmasi hapus.
 * @returns {void}
 */
function initDeleteDialog(dialog) {
  const supportsModal = typeof dialog.showModal === "function";
  /** @type {HTMLFormElement|null} */
  let pendingForm = null;
  const target = dialog.querySelector("[data-delete-target]");
  const confirmButton = dialog.querySelector("[data-confirm-delete]");

  document.querySelectorAll("[data-delete-trigger]").forEach((trigger) => {
    const form = trigger.closest("form");
    if (!(form instanceof HTMLFormElement)) {
      return;
    }

    form.addEventListener("submit", (event) => {
      if (!supportsModal) {
        return;
      }
      event.preventDefault();
      pendingForm = form;
      const label = trigger.getAttribute("data-transaction-label") || "";
      if (target instanceof HTMLElement) {
        target.textContent = label;
      }
      if (confirmButton instanceof HTMLButtonElement) {
        confirmButton.disabled = false;
      }
      dialog.showModal();
    });
  });

  if (confirmButton instanceof HTMLButtonElement) {
    confirmButton.addEventListener("click", () => {
      if (pendingForm === null) {
        return;
      }
      const form = pendingForm;
      pendingForm = null;
      confirmButton.disabled = true;
      HTMLFormElement.prototype.submit.call(form);
      if (dialog.open) {
        dialog.close();
      }
    });
  }

  dialog.querySelectorAll("[data-close-dialog]").forEach((button) => {
    button.addEventListener("click", () => {
      pendingForm = null;
      if (dialog.open) {
        dialog.close();
      }
    });
  });

  dialog.addEventListener("click", (event) => {
    if (event.target === dialog && dialog.open) {
      pendingForm = null;
      dialog.close();
    }
  });

  dialog.addEventListener("cancel", () => {
    pendingForm = null;
  });

  dialog.addEventListener("close", () => {
    pendingForm = null;
    if (confirmButton instanceof HTMLButtonElement) {
      confirmButton.disabled = false;
    }
  });
}

const appSidebar = document.getElementById("app-sidebar");
const sidebarToggle = document.querySelector("[data-sidebar-toggle]");
if (appSidebar instanceof HTMLElement && sidebarToggle instanceof HTMLButtonElement) {
  initSidebarToggle(sidebarToggle, appSidebar);
}

if (typeof HTMLDialogElement !== "undefined") {
  const transactionDialog = document.getElementById("transaction-dialog");
  if (transactionDialog instanceof HTMLDialogElement) {
    initTransactionDialog(transactionDialog);
  }

  const deleteDialog = document.getElementById("delete-dialog");
  if (deleteDialog instanceof HTMLDialogElement) {
    initDeleteDialog(deleteDialog);
  }
}
