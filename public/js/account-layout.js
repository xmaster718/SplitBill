import { createLayout, stagger } from "https://esm.sh/animejs";

const container = document.querySelector(".account-layout");
const controls = document.querySelector(".account-layout-controls");
const reduceMotion = window.matchMedia("(prefers-reduced-motion: reduce)").matches;

if (container && controls) {
  const layout = createLayout(container);

  controls.addEventListener("click", (event) => {
    const button = event.target.closest("button[data-layout]");
    if (!button || button.dataset.layout === container.dataset.grid) return;

    controls.querySelectorAll("button[data-layout]").forEach((choice) => {
      const active = choice === button;
      choice.classList.toggle("is-active", active);
      choice.setAttribute("aria-pressed", String(active));
    });

    layout.update(({ root }) => {
      root.dataset.grid = button.dataset.layout;
    }, {
      duration: reduceMotion ? 1 : 850,
      delay: reduceMotion ? 0 : stagger(90),
    });
  });
}
