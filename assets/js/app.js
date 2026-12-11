/* ============================================================
   SwiftStore - Perilaku shell (tema & sidebar)
   ============================================================ */

(function () {
    'use strict';

    // JavaScript aktif: matikan mode tanpa-JS.
    document.documentElement.classList.remove('no-js');

    var body = document.body;
    var sidebar = document.getElementById('sidebar');
    var overlay = document.getElementById('sidebarOverlay');
    var handle = document.getElementById('sidebarHandle');
    var backBtn = document.getElementById('backBtn');
    var themeToggle = document.getElementById('themeToggle');

    var THEME_KEY = 'swiftstore.theme';
    var desktop = window.matchMedia('(min-width: 981px)');

    function isDesktop() {
        return desktop.matches;
    }

    // localStorage bisa diblokir (mode privat / kebijakan browser): jangan sampai
    // satu error kecil mematikan seluruh perilaku halaman.
    function storageGet(key) {
        try {
            return window.localStorage.getItem(key);
        } catch (e) {
            return null;
        }
    }

    function storageSet(key, value) {
        try {
            window.localStorage.setItem(key, value);
        } catch (e) {
            /* abaikan */
        }
    }

    /* --------------------------------------------------------
       Tema gelap / terang
       -------------------------------------------------------- */

    function currentTheme() {
        return document.documentElement.getAttribute('data-theme') === 'light' ? 'light' : 'dark';
    }

    function syncThemeUi() {
        if (!themeToggle) return;

        var dark = currentTheme() === 'dark';
        var label = dark ? themeToggle.getAttribute('data-label-light') : themeToggle.getAttribute('data-label-dark');

        themeToggle.setAttribute('aria-pressed', dark ? 'true' : 'false');
        if (label) {
            themeToggle.setAttribute('aria-label', label);
            themeToggle.setAttribute('title', label);
        }

        var meta = document.querySelector('meta[name="theme-color"]');
        if (meta) {
            meta.setAttribute('content', dark ? '#0B1220' : '#F5F8FC');
        }
    }

    function setTheme(theme, persist) {
        var next = theme === 'light' ? 'light' : 'dark';
        document.documentElement.setAttribute('data-theme', next);
        if (persist) storageSet(THEME_KEY, next);
        syncThemeUi();
    }

    if (themeToggle) {
        syncThemeUi();
        themeToggle.addEventListener('click', function () {
            setTheme(currentTheme() === 'dark' ? 'light' : 'dark', true);
        });
    }

    /* --------------------------------------------------------
       Sidebar mobile (handle di tepi kiri)
       -------------------------------------------------------- */

    // Saat off-canvas tertutup, sidebar harus tidak bisa difokus/dibaca
    // screen reader. Di desktop selalu aktif.
    function setSidebarInert(inert) {
        if (!sidebar) return;
        if (inert) {
            sidebar.setAttribute('inert', '');
            sidebar.setAttribute('aria-hidden', 'true');
        } else {
            sidebar.removeAttribute('inert');
            sidebar.removeAttribute('aria-hidden');
        }
    }

    function closeMobile(returnFocus) {
        if (!sidebar) return;

        var wasOpen = sidebar.classList.contains('open');
        sidebar.classList.remove('open');
        if (overlay) overlay.classList.remove('show');
        body.style.overflow = '';
        if (!isDesktop()) setSidebarInert(true);
        if (handle) handle.setAttribute('aria-expanded', 'false');
        if (wasOpen && returnFocus && handle) handle.focus();
    }

    function openMobile() {
        if (!sidebar) return;

        setSidebarInert(false);
        sidebar.classList.add('open');
        if (overlay) overlay.classList.add('show');
        body.style.overflow = 'hidden';
        if (handle) handle.setAttribute('aria-expanded', 'true');

        var firstLink = sidebar.querySelector('a');
        if (firstLink) {
            window.requestAnimationFrame(function () { firstLink.focus(); });
        }
    }

    if (sidebar) {
        if (isDesktop()) {
            setSidebarInert(false);
        } else {
            setSidebarInert(true);
            if (handle) handle.setAttribute('aria-expanded', 'false');
        }

        if (handle) {
            handle.addEventListener('click', function () {
                if (sidebar.classList.contains('open')) {
                    closeMobile(true);
                } else {
                    openMobile();
                }
            });
        }

        if (overlay) {
            overlay.addEventListener('click', function () { closeMobile(true); });
        }

        // Tutup sidebar setelah memilih menu (hanya di mode mobile).
        sidebar.querySelectorAll('a').forEach(function (link) {
            link.addEventListener('click', function () {
                if (!isDesktop()) closeMobile(false);
            });
        });

        document.addEventListener('keydown', function (ev) {
            if (ev.key === 'Escape' && sidebar.classList.contains('open')) {
                closeMobile(true);
            }
        });

        var onBreakpoint = function () {
            if (isDesktop()) {
                if (overlay) overlay.classList.remove('show');
                sidebar.classList.remove('open');
                body.style.overflow = '';
                setSidebarInert(false);
                if (handle) handle.setAttribute('aria-expanded', 'false');
            } else {
                sidebar.classList.remove('open');
                if (overlay) overlay.classList.remove('show');
                body.style.overflow = '';
                setSidebarInert(true);
                if (handle) handle.setAttribute('aria-expanded', 'false');
            }
        };

        if (typeof desktop.addEventListener === 'function') {
            desktop.addEventListener('change', onBreakpoint);
        } else if (typeof desktop.addListener === 'function') {
            desktop.addListener(onBreakpoint);
        }
    }

    /* --------------------------------------------------------
       Tombol kembali di header
       -------------------------------------------------------- */

    if (backBtn) {
        backBtn.addEventListener('click', function () {
            if (window.history.length > 1) {
                window.history.back();
            } else {
                window.location.href = (body.dataset.home || 'index.php');
            }
        });
    }
})();
