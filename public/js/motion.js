"use strict";
/* Декоративные переходы между страницами. Этот файл не меняет данные приложения. */
(function () {
  const reduceMotion = window.matchMedia("(prefers-reduced-motion: reduce)");

  document.addEventListener("click", (event) => {
    if (reduceMotion.matches || event.defaultPrevented || event.button !== 0 ||
        event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;

    const target = event.target instanceof Element ? event.target : null;
    const link = target?.closest("a[href]");
    if (!link || link.target || link.hasAttribute("download")) return;

    const next = new URL(link.href, window.location.href);
    if (next.origin !== window.location.origin ||
        (next.pathname === window.location.pathname && next.search === window.location.search)) return;

    event.preventDefault();
    document.body.classList.add("page-leaving");
    window.setTimeout(() => window.location.assign(next.href), 180);
  });
})();
