/**
 * Mengaktifkan tombol tampil/sembunyi kata sandi.
 *
 * @param {HTMLButtonElement} button Tombol toggle kata sandi.
 * @param {HTMLInputElement} input Field kata sandi yang dikendalikan.
 * @returns {void}
 */
function initPasswordToggle(button, input) {
  const iconShow = button.querySelector("[data-icon-show]");
  const iconHide = button.querySelector("[data-icon-hide]");

  button.addEventListener("click", () => {
    const reveal = input.type === "password";
    input.type = reveal ? "text" : "password";
    button.setAttribute("aria-pressed", String(reveal));
    button.setAttribute("aria-label", reveal ? "Sembunyikan kata sandi" : "Tampilkan kata sandi");
    // Ikon yang terlihat disesuaikan dengan jenis input, mengikuti pola screen/auth.php.
    iconShow?.classList.toggle("hidden", reveal);
    iconHide?.classList.toggle("hidden", !reveal);
    input.focus({ preventScroll: true });
  });
}

function initToasts() {
  document.querySelectorAll(".toast").forEach((toast) => {
    window.setTimeout(() => {
      toast.classList.add("is-leaving");
      window.setTimeout(() => toast.remove(), 200);
    }, 2600);
  });
}

document.querySelectorAll("[data-password-toggle]").forEach((button) => {
  const wrap = button.closest(".relative") || button.parentElement;
  const input = wrap ? wrap.querySelector("[data-password-input]") : null;
  if (button instanceof HTMLButtonElement && input instanceof HTMLInputElement) {
    initPasswordToggle(button, input);
  }
});

initToasts();
