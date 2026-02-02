// theme.js — dark default + light option (robust, no bugs)
(() => {
  const root = document.documentElement;
  const btn = document.getElementById('themeToggle');
  const icon = document.getElementById('themeIcon');

  function setTheme(theme) {
    root.setAttribute('data-theme', theme);
    try { localStorage.setItem('neutral_theme', theme); } catch(e) {}
    if (icon) icon.textContent = theme === 'light' ? '🌙' : '☀️';
    // keep browser UI color consistent
    const meta = document.querySelector('meta[name="theme-color"]');
    if (meta) meta.setAttribute('content', theme === 'light' ? '#f6f7fb' : '#0b1020');
  }

  function getInitialTheme() {
    try {
      const stored = localStorage.getItem('neutral_theme');
      if (stored === 'light' || stored === 'dark') return stored;
    } catch(e) {}
    // default dark, but respect OS preference if user never chose
    const prefersLight = window.matchMedia && window.matchMedia('(prefers-color-scheme: light)').matches;
    return prefersLight ? 'light' : 'dark';
  }

  function toggle() {
    const current = root.getAttribute('data-theme') || 'dark';
    setTheme(current === 'dark' ? 'light' : 'dark');
  }

  // init
  setTheme(getInitialTheme());

  if (btn) {
    btn.addEventListener('click', (e) => {
      e.preventDefault();
      toggle();
    });
  }
})();
