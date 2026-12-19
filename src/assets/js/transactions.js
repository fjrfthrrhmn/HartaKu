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
