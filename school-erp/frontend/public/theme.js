// Runs before first paint so a dark-theme user never sees a white flash. A file, because the CSP forbids inline scripts.
(function () {
  var choice = null;
  try { choice = localStorage.getItem('erp.theme'); } catch { /* storage may be blocked */ }
  var dark = choice ? choice === 'dark' : matchMedia('(prefers-color-scheme: dark)').matches;
  document.documentElement.dataset.theme = dark ? 'dark' : 'light';
})();
