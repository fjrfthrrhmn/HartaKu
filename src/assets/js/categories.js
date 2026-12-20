/**
 * Menghubungkan tombol pemicu dengan dialog tambah/ubah kategori.
 * Bila dialog dirender otomatis (mode ubah atau error form), menutup dialog
 * mengembalikan halaman ke daftar kategori lewat data-reset-url.
 *
 * @param {HTMLDialogElement} dialog Dialog kategori.
 * @returns {void}
 */
function initCategoryDialog(dialog) {
  const supportsModal = typeof dialog.showModal === "function";
  const resetUrl = dialog.dataset.resetUrl || "";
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
    if (!dialog.open) {
      dialog.showModal();
    }
  };

  document.querySelectorAll('[data-open-dialog="category-dialog"]').forEach((trigger) => {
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

  dialog.addEventListener("cancel", (event) => {
    event.preventDefault();
    dialog.close();
  });

  dialog.addEventListener("close", () => {
    if (resetUrl !== "") {
      window.location.assign(resetUrl);
      return;
    }
    if (activeTrigger !== null) {
      activeTrigger.focus({ preventScroll: true });
      activeTrigger = null;
    }
  });

  if (dialog.dataset.autoOpen !== "true") {
    return;
  }

  // Dialog dari server dibuka sebagai modal native.
  openDialog();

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
function initCategoryDeleteDialog(dialog) {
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
      const label = trigger.getAttribute("data-category-label") || "";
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

function initCategoryMenus() {
  const closeAll = (except) => {
    document.querySelectorAll("[data-menu-toggle]").forEach((button) => {
      const menu = button.nextElementSibling;
      if (!(menu instanceof HTMLElement) || menu === except) return;
      menu.classList.remove("show");
      button.setAttribute("aria-expanded", "false");
    });
  };

  document.querySelectorAll("[data-menu-toggle]").forEach((button) => {
    const menu = button.nextElementSibling;
    if (!(menu instanceof HTMLElement)) return;
    button.addEventListener("click", (event) => {
      event.preventDefault();
      const willOpen = !menu.classList.contains("show");
      closeAll();
      menu.classList.toggle("show", willOpen);
      button.setAttribute("aria-expanded", willOpen ? "true" : "false");
    });
  });

  document.addEventListener("click", (event) => {
    if (!(event.target instanceof Element)) return;
    if (event.target.closest("[data-menu-toggle]") || event.target.closest(".menu")) return;
    closeAll();
  });

  document.addEventListener("keydown", (event) => {
    if (event.key === "Escape") closeAll();
  });
}

function initCategorySearch() {
  const input = document.getElementById("category-search");
  const grid = document.getElementById("categories-grid");
  const empty = document.getElementById("category-search-empty");
  if (!(input instanceof HTMLInputElement) || !(grid instanceof HTMLElement)) return;

  const apply = () => {
    const q = input.value.trim().toLowerCase();
    let shown = 0;
    grid.querySelectorAll("[data-name]").forEach((card) => {
      const match = q === "" || (card.getAttribute("data-name") || "").includes(q);
      card.classList.toggle("hidden", !match);
      if (match) shown += 1;
    });
    if (empty instanceof HTMLElement) {
      empty.classList.toggle("hidden", shown !== 0);
    }
  };

  input.addEventListener("input", apply);
}

if (typeof HTMLDialogElement !== "undefined") {
  const categoryDialog = document.getElementById("category-dialog");
  if (categoryDialog instanceof HTMLDialogElement) {
    initCategoryDialog(categoryDialog);
  }

  const categoryDeleteDialog = document.getElementById("delete-dialog");
  if (categoryDeleteDialog instanceof HTMLDialogElement) {
    initCategoryDeleteDialog(categoryDeleteDialog);
  }
}

initCategoryMenus();
initCategorySearch();
