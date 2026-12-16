/* ============================================================================
   SIP Admin Shell — Bootstrap 5.3.0
   ----------------------------------------------------------------------------
   Perilaku shell yang dulu disediakan AdminLTE 3.2 (adminlte.js), ditulis ulang
   tanpa jQuery dan tanpa plugin: toggle sidebar (desktop terlipat / mobile
   off-canvas), treeview menu, pencarian menu, dan tombol layar penuh.

   Kelas body dipertahankan kompatibel (`sidebar-collapse`, `sidebar-open`)
   karena beberapa aturan CSS halaman sudah memakainya.
   ========================================================================== */
(function () {
    'use strict';

    var MOBILE_MAX = 991.98;
    var STORAGE_KEY = 'sip:sidebar-collapsed';

    var body = document.body;
    var isMobile = function () {
        return window.matchMedia('(max-width: ' + MOBILE_MAX + 'px)').matches;
    };

    /* ------------------------------------------------------------ overlay */
    function ensureOverlay() {
        var overlay = document.querySelector('.sip-sidebar-overlay');
        if (!overlay) {
            overlay = document.createElement('div');
            overlay.className = 'sip-sidebar-overlay';
            overlay.addEventListener('click', function () {
                body.classList.remove('sidebar-open');
            });
            document.querySelector('.wrapper').appendChild(overlay);
        }
        return overlay;
    }

    /* ------------------------------------------------------------- toggle */
    function toggleToggles(expanded) {
        document.querySelectorAll('[data-widget="pushmenu"]').forEach(function (el) {
            el.setAttribute('aria-expanded', expanded ? 'true' : 'false');
        });
    }

    function syncToggleState() {
        if (isMobile()) {
            toggleToggles(body.classList.contains('sidebar-open'));
        } else {
            toggleToggles(!body.classList.contains('sidebar-collapse'));
        }
    }

    function bindPushMenu() {
        document.querySelectorAll('[data-widget="pushmenu"]').forEach(function (el) {
            el.addEventListener('click', function (event) {
                event.preventDefault();

                if (isMobile()) {
                    ensureOverlay();
                    body.classList.toggle('sidebar-open');
                } else {
                    body.classList.toggle('sidebar-collapse');
                    try {
                        localStorage.setItem(STORAGE_KEY, body.classList.contains('sidebar-collapse') ? '1' : '0');
                    } catch (e) { /* localStorage bisa diblokir; abaikan */ }
                }

                syncToggleState();
            });
        });
    }

    function restoreState() {
        if (isMobile()) {
            return;
        }
        var stored;
        try {
            stored = localStorage.getItem(STORAGE_KEY);
        } catch (e) {
            stored = null;
        }
        // Default (belum pernah memilih) = terlipat: kelas `sidebar-collapse` dari HTML dibiarkan.
        if (stored === '0') {
            body.classList.remove('sidebar-collapse');
        } else if (stored === '1') {
            body.classList.add('sidebar-collapse');
        }
        syncToggleState();
    }

    /* ----------------------------------------------------------- treeview */
    function bindTreeview() {
        document.querySelectorAll('.nav-sidebar .nav-item').forEach(function (item) {
            var link = item.querySelector(':scope > .nav-link');
            var tree = item.querySelector(':scope > .nav-treeview');
            if (!link || !tree) {
                return;
            }

            link.addEventListener('click', function (event) {
                var href = link.getAttribute('href');
                var placeholder = !href || href === '#' || href === 'javascript:void(0)';
                if (!placeholder) {
                    return; // tautan asli: biarkan navigasi berjalan
                }
                event.preventDefault();
                item.classList.toggle('menu-open');
                link.setAttribute('aria-expanded', item.classList.contains('menu-open') ? 'true' : 'false');
            });
        });
    }

    /* ------------------------------------------------------------- search */
    function bindSidebarSearch() {
        var input = document.querySelector('[data-widget="sidebar-search"] input');
        if (!input) {
            return;
        }
        input.addEventListener('input', function () {
            var term = input.value.trim().toLowerCase();
            document.querySelectorAll('.nav-sidebar .nav-item').forEach(function (item) {
                var label = (item.textContent || '').toLowerCase();
                var match = term === '' || label.indexOf(term) !== -1;
                item.style.display = match ? '' : 'none';
                if (match && term !== '') {
                    item.classList.add('menu-open');
                }
            });
        });
    }

    /* ---------------------------------------------------------- fullscreen */
    function bindFullscreen() {
        document.querySelectorAll('[data-widget="fullscreen"]').forEach(function (el) {
            el.addEventListener('click', function (event) {
                event.preventDefault();
                if (!document.fullscreenElement) {
                    var target = document.documentElement;
                    (target.requestFullscreen || target.webkitRequestFullscreen || function () {}).call(target);
                } else {
                    (document.exitFullscreen || document.webkitExitFullscreen || function () {}).call(document);
                }
            });
        });
    }

    /* ------------------------------------------------------------- resize */
    function bindResize() {
        var last = isMobile();
        window.addEventListener('resize', function () {
            var now = isMobile();
            if (last && !now) {
                body.classList.remove('sidebar-open');
                restoreState();
            } else if (!last && now) {
                syncToggleState();
            }
            last = now;
        });
    }


    /* --------------------------------------------------- wadah gulir tabel */
    /* Tabel lebar di layar sempit bisa digulir; tanpa tabindex pemakai keyboard
       tidak dapat menggulirnya (SC 2.1.1). Ditandai hanya saat benar-benar meluap. */
    function markScrollRegions() {
        document.querySelectorAll('.table-responsive, .dt-scroll').forEach(function (el) {
            var overflows = el.scrollWidth > el.clientWidth + 1;
            if (overflows && !el.hasAttribute('tabindex')) {
                el.setAttribute('tabindex', '0');
                el.setAttribute('role', 'region');
                var card = el.closest('.card');
                var title = card && card.querySelector('.card-title');
                el.setAttribute('aria-label', (title ? title.textContent.trim() : 'Tabel data') + ' (dapat digulir)');
            } else if (!overflows && el.hasAttribute('tabindex')) {
                el.removeAttribute('tabindex');
                el.removeAttribute('role');
                el.removeAttribute('aria-label');
            }
        });
    }

    function bindScrollRegions() {
        markScrollRegions();
        var timer = null;
        window.addEventListener('resize', function () {
            clearTimeout(timer);
            timer = setTimeout(markScrollRegions, 150);
        });
    }

    function init() {
        ensureOverlay();
        bindPushMenu();
        bindTreeview();
        bindSidebarSearch();
        bindFullscreen();
        bindResize();
        bindScrollRegions();
        restoreState();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
