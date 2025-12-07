/* theme-toggle.js  – unified class + cookie + localStorage */
const STORAGE_KEY = "theme_mode";
const BODY_CLASS = "dark-mode"; // <-- match CSS

function applyTheme(mode) {
  document.body.classList.toggle(BODY_CLASS, mode === "dark");
  const icon = document.querySelector(".theme-icon");
  if (icon) {
    // swap FontAwesome icons
    icon.classList.toggle("fa-sun", mode !== "dark");
    icon.classList.toggle("fa-moon", mode === "dark");
  }
  localStorage.setItem(STORAGE_KEY, mode);
  document.cookie = `${STORAGE_KEY}=${mode};path=/;max-age=2592000`;
}

/* read initial preference */
const stored =
  localStorage.getItem(STORAGE_KEY) ||
  (matchMedia("(prefers-color-scheme: dark)").matches ? "dark" : "light");
applyTheme(stored);

/* button click */
addEventListener("DOMContentLoaded", () => {
  document.getElementById("theme-toggle")?.addEventListener("click", () => {
    const current = document.body.classList.contains(BODY_CLASS)
      ? "dark"
      : "light";
    applyTheme(current === "dark" ? "light" : "dark");
  });
});
