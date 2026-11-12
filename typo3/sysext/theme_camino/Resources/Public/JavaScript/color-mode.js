/**
 * Applies the color mode (light, system, dark) the visitor has chosen and
 * wires up the color mode toggle in the page header.
 *
 * This is a classic script loaded in the document head, so the color mode is
 * set before the page is painted for the first time.
 */
(function () {
  const STORAGE_KEY = 'camino-color-mode';
  const root = document.documentElement;
  const configuredModes = (document.currentScript?.dataset.modes ?? '').split(',').filter(Boolean);
  const modes = configuredModes.length > 1 ? configuredModes : ['light', 'system', 'dark'];
  const prefersDark = window.matchMedia('(prefers-color-scheme: dark)');

  const readStoredMode = () => {
    try {
      return localStorage.getItem(STORAGE_KEY);
    } catch {
      return null;
    }
  };

  const storeMode = mode => {
    try {
      localStorage.setItem(STORAGE_KEY, mode);
    } catch {
      // The choice is then only kept for the current page.
    }
  };

  const resolveMode = mode => {
    if (modes.includes(mode)) {
      return mode;
    }
    if (modes.includes('system')) {
      return 'system';
    }
    return prefersDark.matches ? 'dark' : 'light';
  };

  const applyMode = mode => {
    root.dataset.colorMode = mode;
    document.querySelectorAll('.JS_color-mode-button[data-color-mode]').forEach(button => {
      button.setAttribute('aria-pressed', button.dataset.colorMode === mode ? 'true' : 'false');
    });
  };

  applyMode(resolveMode(readStoredMode()));

  prefersDark.addEventListener('change', () => {
    if (readStoredMode() === null) {
      applyMode(resolveMode(null));
    }
  });

  document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.JS_color-mode-toggle').forEach(toggle => {
      toggle.hidden = false;
    });
    applyMode(root.dataset.colorMode);

    document.addEventListener('click', event => {
      const button = event.target instanceof Element ? event.target.closest('.JS_color-mode-button') : null;
      if (button === null) {
        return;
      }
      const currentMode = root.dataset.colorMode;
      const mode = button.dataset.colorMode ?? modes[(modes.indexOf(currentMode) + 1) % modes.length];
      storeMode(mode);
      applyMode(mode);
    });
  });
})();
