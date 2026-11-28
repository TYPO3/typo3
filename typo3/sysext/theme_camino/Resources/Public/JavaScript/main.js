const BREAKPOINT = 1280;

const body         = document.body;
const header       = document.querySelector('.header');
const menuButtons  = document.querySelectorAll('.JS_header-menu-button');
const nav          = document.getElementById('navigation');
const navItems     = document.querySelectorAll('.JS_header-nav-list-item');
const subnavToggles = document.querySelectorAll('.JS_header-subnav-toggle');
const languageDropdowns = document.querySelectorAll('.JS_header-language-dropdown');

if (menuButtons.length && nav) {
  const closeLanguageDropdown = languageDropdown => {
    const button = languageDropdown.querySelector('.JS_header-language-button');
    const menu = languageDropdown.querySelector('.JS_header-language-menu');

    languageDropdown.classList.remove('header__language-dropdown--open');

    if (button instanceof HTMLButtonElement) {
      button.setAttribute('aria-expanded', 'false');
    }

    if (menu instanceof HTMLElement) {
      menu.setAttribute('aria-hidden', 'true');
    }
  };

  const openLanguageDropdown = languageDropdown => {
    const button = languageDropdown.querySelector('.JS_header-language-button');
    const menu = languageDropdown.querySelector('.JS_header-language-menu');

    languageDropdown.classList.add('header__language-dropdown--open');

    if (button instanceof HTMLButtonElement) {
      button.setAttribute('aria-expanded', 'true');
    }

    if (menu instanceof HTMLElement) {
      menu.setAttribute('aria-hidden', 'false');
    }
  };

  const closeAllLanguageDropdowns = () => {
    languageDropdowns.forEach(closeLanguageDropdown);
  };

  languageDropdowns.forEach(languageDropdown => {
    const button = languageDropdown.querySelector('.JS_header-language-button');
    const menu = languageDropdown.querySelector('.JS_header-language-menu');

    if (!(button instanceof HTMLButtonElement) || !(menu instanceof HTMLElement)) {
      return;
    }

    button.addEventListener('click', event => {
      event.preventDefault();

      const isOpen = languageDropdown.classList.contains('header__language-dropdown--open');
      closeAllLanguageDropdowns();

      if (!isOpen) {
        openLanguageDropdown(languageDropdown);
      }
    });

    languageDropdown.addEventListener('focusout', event => {
      const nextTarget = event.relatedTarget;
      if (!(nextTarget instanceof Node) || !languageDropdown.contains(nextTarget)) {
        closeLanguageDropdown(languageDropdown);
      }
    });
  });

  const isMobile = () => window.innerWidth < BREAKPOINT;

  // main menu (mobile)
  let inertElements = [];

  const setPageInert = inert => {
    inertElements.forEach(element => {
      element.inert = false;
    });
    inertElements = [];

    if (!inert || !header) {
      return;
    }

    for (let element = header; element && element !== body; element = element.parentElement) {
      Array.from(element.parentElement?.children ?? []).forEach(sibling => {
        if (sibling !== element && !sibling.inert && !['SCRIPT', 'STYLE', 'LINK'].includes(sibling.tagName)) {
          sibling.inert = true;
          inertElements.push(sibling);
        }
      });
    }
  };

  const isMenuOpen = () => nav.classList.contains('header__menu--open');

  const setMenuOpen = open => {
    nav.classList.toggle('header__menu--open', open);
    body.classList.toggle('body--menu-open', open);
    body.style.overflow = open ? 'hidden' : '';
    setPageInert(open);

    menuButtons.forEach(menuButton => {
      menuButton.classList.toggle('header__menu-button--open', open);
      menuButton.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
  };

  menuButtons.forEach(menuButton => {
    menuButton.addEventListener('click', event => {
      if (!isMobile()) return;
      event.preventDefault();
      setMenuOpen(!isMenuOpen());
    });
  });

  // subnavigation
  const getSubnav = toggle => document.getElementById(toggle.getAttribute('aria-controls') ?? '');

  const getSubnavLinks = subnav => Array.from(subnav.querySelectorAll('a[href]'));

  const isSubnavOpen = toggle => toggle.getAttribute('aria-expanded') === 'true';

  const setSubnavOpen = (toggle, open) => {
    const subnav = getSubnav(toggle);
    if (!subnav) return;

    subnav.classList.toggle('header__subnav--active', open);
    toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
  };

  const closeAllSubnavs = except => {
    subnavToggles.forEach(toggle => {
      if (toggle !== except) {
        setSubnavOpen(toggle, false);
      }
    });
  };

  const openSubnavAndFocus = (toggle, position) => {
    const subnav = getSubnav(toggle);
    if (!subnav) return;

    if (!isMobile()) {
      closeAllSubnavs(toggle);
    }
    setSubnavOpen(toggle, true);

    const links = getSubnavLinks(subnav);
    (position === 'last' ? links.at(-1) : links[0])?.focus();
  };

  subnavToggles.forEach(toggle => {
    const listItem = toggle.closest('.JS_header-nav-list-item');
    const subnav = getSubnav(toggle);

    toggle.addEventListener('click', () => {
      const open = !isSubnavOpen(toggle);
      if (!isMobile()) {
        closeAllSubnavs(toggle);
      }
      setSubnavOpen(toggle, open);
    });

    toggle.addEventListener('keydown', event => {
      if (event.key === 'ArrowDown') {
        event.preventDefault();
        openSubnavAndFocus(toggle, 'first');
      } else if (event.key === 'ArrowUp') {
        event.preventDefault();
        openSubnavAndFocus(toggle, 'last');
      }
    });

    subnav?.addEventListener('keydown', event => {
      const links = getSubnavLinks(subnav);
      const index = links.indexOf(document.activeElement);
      if (index === -1) return;

      let next;
      switch (event.key) {
        case 'ArrowDown':
          next = links[(index + 1) % links.length];
          break;
        case 'ArrowUp':
          next = links[(index - 1 + links.length) % links.length];
          break;
        case 'Home':
          next = links[0];
          break;
        case 'End':
          next = links.at(-1);
          break;
        default:
          return;
      }

      event.preventDefault();
      event.stopPropagation();
      next.focus();
    });

    if (!listItem) return;

    listItem.addEventListener('focusout', event => {
      if (isMobile()) return;

      const nextTarget = event.relatedTarget;
      if (!(nextTarget instanceof Node) || !listItem.contains(nextTarget)) {
        setSubnavOpen(toggle, false);
      }
    });

    listItem.addEventListener('pointerenter', event => {
      if (event.pointerType === 'mouse' && !isMobile()) {
        closeAllSubnavs(toggle);
      }
    });
  });

  // arrow keys between the top level entries
  navItems.forEach(navItem => {
    navItem.addEventListener('keydown', event => {
      if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;

      const topLevelControls = Array.from(navItems).flatMap(item =>
        Array.from(item.querySelectorAll(':scope > .JS_header-nav-item, :scope > .JS_header-subnav-toggle'))
      );
      const index = topLevelControls.indexOf(document.activeElement);
      if (index === -1) return;

      let next;
      switch (event.key) {
        case 'ArrowRight':
          next = topLevelControls[(index + 1) % topLevelControls.length];
          break;
        case 'ArrowLeft':
          next = topLevelControls[(index - 1 + topLevelControls.length) % topLevelControls.length];
          break;
        case 'Home':
          next = topLevelControls[0];
          break;
        case 'End':
          next = topLevelControls.at(-1);
          break;
      }

      event.preventDefault();
      next.focus();
    });
  });

  document.addEventListener('click', event => {
    const clickTarget = event.target;
    if (!(clickTarget instanceof Node)) {
      return;
    }

    languageDropdowns.forEach(languageDropdown => {
      if (!languageDropdown.contains(clickTarget)) {
        closeLanguageDropdown(languageDropdown);
      }
    });

    if (!isMobile()) {
      subnavToggles.forEach(toggle => {
        if (!toggle.closest('.JS_header-nav-list-item')?.contains(clickTarget)) {
          setSubnavOpen(toggle, false);
        }
      });
    }
  });

  document.addEventListener('keydown', event => {
    if (event.key !== 'Escape') {
      return;
    }

    const focused = document.activeElement;

    const focusedLanguageDropdown = Array.from(languageDropdowns).find(languageDropdown =>
      languageDropdown.classList.contains('header__language-dropdown--open') && languageDropdown.contains(focused)
    );
    if (focusedLanguageDropdown) {
      closeLanguageDropdown(focusedLanguageDropdown);
      focusedLanguageDropdown.querySelector('.JS_header-language-button')?.focus();
      return;
    }
    closeAllLanguageDropdowns();

    const focusedSubnavToggle = Array.from(subnavToggles).find(toggle =>
      isSubnavOpen(toggle) && toggle.closest('.JS_header-nav-list-item')?.contains(focused)
    );
    if (focusedSubnavToggle) {
      setSubnavOpen(focusedSubnavToggle, false);
      focusedSubnavToggle.focus();
      return;
    }
    if (!isMobile()) {
      closeAllSubnavs();
    }

    if (isMobile() && isMenuOpen()) {
      setMenuOpen(false);
      menuButtons[0].focus();
    }
  });

  // Reset at desktop viewport
  window.addEventListener('resize', () => {
    if (!isMobile()) {
      closeAllLanguageDropdowns();
      closeAllSubnavs();
      if (isMenuOpen()) {
        setMenuOpen(false);
      }
    }
  });
}
