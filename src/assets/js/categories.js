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