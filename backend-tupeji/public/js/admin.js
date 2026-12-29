(() => {
  'use strict';

  const SCROLL_KEY = 'tupeji.admin.scrollY';
  const FOCUS_KEY = 'tupeji.admin.focusId';
  const THEME_KEY = 'tupeji.admin.theme';
  const LISTING_REGION = '[data-listing-region]';
  const LISTING_CONTENT = '[data-listing]';

  // El tema sigue al sistema por defecto; el switch guarda la elección del usuario.
  const systemTheme = () => (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
  const readStoredTheme = () => {
    try {
      const value = localStorage.getItem(THEME_KEY);
      return value === 'light' || value === 'dark' ? value : null;
    } catch (_) {
      return null;
    }
  };

  const applyTheme = (theme) => {
    document.documentElement.dataset.theme = theme;
    const label = theme === 'dark' ? 'Cambiar a tema claro' : 'Cambiar a tema oscuro';
    document.querySelectorAll('[data-theme-switch]').forEach((button) => {
      button.setAttribute('aria-label', label);
      button.setAttribute('title', label);
      button.setAttribute('aria-pressed', String(theme === 'dark'));
    });
  };

  const storedTheme = readStoredTheme();
  applyTheme(storedTheme || systemTheme());

  document.querySelectorAll('[data-theme-switch]').forEach((button) => {
    button.addEventListener('click', () => {
      const next = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
      applyTheme(next);
      try {
        localStorage.setItem(THEME_KEY, next);
      } catch (_) {
        // Almacenamiento bloqueado: el tema aplica solo durante esta visita.
      }
    });
  });

  if (!storedTheme && window.matchMedia) {
    const media = window.matchMedia('(prefers-color-scheme: dark)');
    const onSystemChange = (event) => applyTheme(event.matches ? 'dark' : 'light');
    if (typeof media.addEventListener === 'function') {
      media.addEventListener('change', onSystemChange);
    } else if (typeof media.addListener === 'function') {
      media.addListener(onSystemChange);
    }
  }

  if ('scrollRestoration' in history) {
    history.scrollRestoration = 'manual';
  }

  const rememberPosition = () => {
    try {
      if (sessionStorage.getItem(SCROLL_KEY) !== null) {
        return;
      }
      sessionStorage.setItem(SCROLL_KEY, String(window.scrollY));
      const active = document.activeElement;
      if (active instanceof HTMLElement && active.id) {
        sessionStorage.setItem(FOCUS_KEY, active.id);
      }
    } catch (_) {
      // sessionStorage puede estar bloqueado; se navega con normalidad.
    }
  };

  const restorePosition = () => {
    let savedScroll = null;
    let savedFocus = null;
    try {
      savedScroll = sessionStorage.getItem(SCROLL_KEY);
      savedFocus = sessionStorage.getItem(FOCUS_KEY);
      sessionStorage.removeItem(SCROLL_KEY);
      sessionStorage.removeItem(FOCUS_KEY);
    } catch (_) {
      return;
    }

    const y = Number(savedScroll);
    if (Number.isFinite(y) && y >= 0) {
      requestAnimationFrame(() => window.scrollTo(0, y));
    }

    if (savedFocus) {
      const target = document.getElementById(savedFocus);
      if (target instanceof HTMLElement) {
        target.focus({ preventScroll: true });
      }
    }
  };

  // Navegación completa (crear/editar/volver): conserva scroll y foco al regresar al listado.
  document.addEventListener('click', (event) => {
    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
      return;
    }
    if (!document.querySelector(LISTING_REGION)) {
      return;
    }
    if (event.target.closest(LISTING_REGION)) {
      return;
    }
    if (event.target.closest('a[href]')) {
      rememberPosition();
    }
  });

  const region = document.querySelector(LISTING_REGION);

  if (region) {
    const content = region.querySelector(LISTING_CONTENT);
    const form = document.querySelector('form[data-auto-search]');
    const configuredDelay = Number(document.body.dataset.searchDelay);
    const configuredInterval = Number(document.body.dataset.searchMinInterval);
    const debounceMs = Number.isFinite(configuredDelay) ? Math.max(0, configuredDelay) : 350;
    const minIntervalMs = Number.isFinite(configuredInterval) ? Math.max(0, configuredInterval) : 400;

    let controller = null;
    let debounceTimer = null;
    let throttleTimer = null;
    let pending = null;
    let lastRequestAt = 0;
    let sequence = 0;

    const execute = async (url, historyMode) => {
      if (controller) {
        controller.abort();
      }
      controller = new AbortController();
      const currentController = controller;
      const currentSequence = ++sequence;
      lastRequestAt = Date.now();

      try {
        const response = await fetch(url, {
          method: 'GET',
          credentials: 'same-origin',
          headers: {
            'X-Requested-With': 'XMLHttpRequest',
            Accept: 'text/html',
          },
          signal: currentController.signal,
        });

        // Si expiró la sesión, se responde con redirect a /login.
        if (response.redirected && new URL(response.url).pathname === '/login') {
          window.location.assign(response.url);
          return;
        }

        if (!response.ok) {
          window.location.assign(url);
          return;
        }

        const html = await response.text();
        if (currentSequence !== sequence) {
          return;
        }

        const doc = new DOMParser().parseFromString(html, 'text/html');
        const next = doc.querySelector(LISTING_CONTENT);
        if (!next || !content) {
          window.location.assign(url);
          return;
        }

        content.innerHTML = next.innerHTML;

        if (historyMode === 'push') {
          history.pushState({ listing: true }, '', url);
        } else if (historyMode === 'replace') {
          history.replaceState({ listing: true }, '', url);
        }
      } catch (error) {
        if (error && error.name === 'AbortError') {
          return;
        }
        window.location.assign(url);
      } finally {
        if (controller === currentController) {
          controller = null;
        }
      }
    };

    // Cancela la petición en curso de inmediato y espacia el envío como mínimo minIntervalMs.
    const load = (url, historyMode = 'replace') => {
      if (controller) {
        controller.abort();
        controller = null;
      }
      sequence++;
      clearTimeout(throttleTimer);
      clearTimeout(debounceTimer);

      const wait = Math.max(0, minIntervalMs - (Date.now() - lastRequestAt));
      if (wait > 0) {
        pending = { url, historyMode };
        throttleTimer = setTimeout(() => {
          throttleTimer = null;
          const next = pending;
          pending = null;
          if (next) {
            execute(next.url, next.historyMode);
          }
        }, wait);
        return;
      }

      pending = null;
      execute(url, historyMode);
    };

    const formUrl = () => {
      const url = new URL(form.action, window.location.href);
      const params = new URLSearchParams(new FormData(form));
      params.set('page', '1');
      url.search = params.toString();
      return url.toString();
    };

    const syncFormFromUrl = (urlString) => {
      const params = new URL(urlString, window.location.href).searchParams;
      form.querySelectorAll('input[name], select[name]').forEach((field) => {
        const value = params.get(field.name);
        if (value !== null) {
          field.value = value;
        } else if (field.dataset.defaultValue !== undefined) {
          field.value = field.dataset.defaultValue;
        } else if (field.type === 'hidden') {
          field.value = field.defaultValue;
        } else {
          field.value = '';
        }
      });
    };

    if (form) {
      const scheduleSearch = () => {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(() => {
          debounceTimer = null;
          load(formUrl(), 'replace');
        }, debounceMs);
      };

      form.querySelectorAll('input[type="text"], input[type="search"]').forEach((input) => {
        input.addEventListener('input', scheduleSearch);
      });

      form.querySelectorAll('select[data-auto-submit]').forEach((select) => {
        select.addEventListener('change', () => {
          load(formUrl(), 'replace');
        });
      });

      form.addEventListener('submit', (event) => {
        event.preventDefault();
        load(formUrl(), 'replace');
      });

      form.querySelectorAll('a.btn-ghost').forEach((clearLink) => {
        clearLink.addEventListener('click', (event) => {
          event.preventDefault();
          load(clearLink.href, 'replace');
          syncFormFromUrl(clearLink.href);
        });
      });
    }

    if (content) {
      // Paginación y enlaces del listado: solo se reemplaza el contenido de la tabla.
      content.addEventListener('click', (event) => {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
          return;
        }
        const link = event.target.closest('nav[aria-label="Paginación"] a[href]');
        if (!link) {
          return;
        }
        const url = new URL(link.href, window.location.href);
        if (url.origin !== window.location.origin) {
          return;
        }
        event.preventDefault();
        load(url.toString(), 'push');
      });
    }

    window.addEventListener('popstate', () => {
      if (form) {
        syncFormFromUrl(window.location.href);
      }
      load(window.location.href, 'none');
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', restorePosition, { once: true });
  } else {
    restorePosition();
  }

  // Menú adaptable para pantallas pequeñas.
  const toggle = document.querySelector('.nav-toggle');
  const menu = document.getElementById('nav-menu');

  if (toggle && menu) {
    const close = () => {
      toggle.setAttribute('aria-expanded', 'false');
      menu.classList.remove('is-open');
    };

    toggle.addEventListener('click', () => {
      const open = toggle.getAttribute('aria-expanded') !== 'true';
      toggle.setAttribute('aria-expanded', String(open));
      menu.classList.toggle('is-open', open);
    });

    menu.addEventListener('click', (event) => {
      if (event.target.closest('a')) {
        close();
      }
    });

    document.addEventListener('keydown', (event) => {
      if (event.key === 'Escape') {
        close();
      }
    });

    document.addEventListener('click', (event) => {
      if (!event.target.closest('.admin-nav')) {
        close();
      }
    });
  }
})();
