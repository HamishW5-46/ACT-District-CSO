document.addEventListener("click", (event) => {
  if (!(event.target instanceof Element)) return;

  const backLink = event.target.closest(
    ".aa-error-back .wp-block-button__link"
  );

  if (!backLink) return;

  if (
    event.ctrlKey ||
    event.metaKey ||
    event.shiftKey ||
    event.altKey
  ) {
    return;
  }

  if (!document.referrer || window.history.length <= 1) {
    return;
  }

  try {
    const referrer = new URL(document.referrer);

    if (referrer.origin === window.location.origin) {
      event.preventDefault();
      window.history.back();
    }
  } catch {
    // Retain the homepage fallback.
  }
});
