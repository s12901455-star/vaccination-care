/**
 * Vaccination Management System - Core JS
 */
document.addEventListener('DOMContentLoaded', function () {
    // Sidebar toggle (mobile / tablet)
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('sidebarOverlay');
    const toggleBtn = document.getElementById('sidebarToggle');
    const closeBtn = document.getElementById('sidebarClose');

    function openSidebar() {
        if (!sidebar) return;
        sidebar.classList.add('show');
        if (overlay) overlay.classList.add('show');
        document.body.classList.add('sidebar-open');
        if (toggleBtn) toggleBtn.setAttribute('aria-expanded', 'true');
        // slight delay so transition is visible before focus
        setTimeout(function () {
            if (closeBtn) closeBtn.focus();
        }, 50);
    }

    function closeSidebar() {
        const wasOpen = sidebar && sidebar.classList.contains('show');
        if (sidebar) sidebar.classList.remove('show');
        if (overlay) overlay.classList.remove('show');
        document.body.classList.remove('sidebar-open');
        if (toggleBtn) toggleBtn.setAttribute('aria-expanded', 'false');
        if (wasOpen && toggleBtn) toggleBtn.focus();
    }

    if (toggleBtn) {
        toggleBtn.addEventListener('click', function (e) {
            e.preventDefault();
            if (sidebar && sidebar.classList.contains('show')) {
                closeSidebar();
            } else {
                openSidebar();
            }
        });
    }
    if (closeBtn) closeBtn.addEventListener('click', closeSidebar);
    if (overlay) overlay.addEventListener('click', closeSidebar);

    // Escape key closes sidebar
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && sidebar && sidebar.classList.contains('show')) {
            closeSidebar();
        }
    });

    // Close sidebar when resizing to desktop
    window.addEventListener('resize', function () {
        if (window.innerWidth >= 992 && sidebar && sidebar.classList.contains('show')) {
            closeSidebar();
        }
    });

    // Close sidebar when a nav link is clicked on mobile
    if (sidebar) {
        sidebar.querySelectorAll('.nav-link').forEach(function (link) {
            link.addEventListener('click', function () {
                if (window.innerWidth < 992) {
                    closeSidebar();
                }
            });
        });
    }

    // Mark all notifications as read
    document.querySelectorAll('.mark-all-read').forEach(function (btn) {
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            const role = this.dataset.role || 'parent';
            fetch('../' + role + '/mark_notifications.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'action=mark_all'
            }).then(() => location.reload());
        });
    });

    // Confirm delete / action with SweetAlert
    document.querySelectorAll('[data-confirm]').forEach(function (el) {
        el.addEventListener('click', function (e) {
            e.preventDefault();
            const message = this.dataset.confirm || 'Are you sure?';
            const href = this.getAttribute('href') || this.dataset.href;
            const form = this.closest('form');

            Swal.fire({
                title: 'Confirm Action',
                text: message,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#10B981',
                cancelButtonColor: '#6B7280',
                confirmButtonText: 'Yes, proceed'
            }).then((result) => {
                if (result.isConfirmed) {
                    if (form) form.submit();
                    else if (href) window.location.href = href;
                }
            });
        });
    });

    // Live countdown timers
    initCountdowns();
});

/**
 * Initialize all countdown timers on page
 * Elements with data-target-date="YYYY-MM-DD" and class .js-countdown
 */
function initCountdowns() {
    const timers = document.querySelectorAll('.js-countdown');
    if (!timers.length) return;

    function updateAll() {
        const now = new Date();
        timers.forEach(function (el) {
            const targetEpoch = Number(el.dataset.targetEpoch);
            if (!Number.isFinite(targetEpoch) || targetEpoch <= 0) return;
            const target = new Date(targetEpoch * 1000);
            const completed = el.dataset.completed === '1';

            if (completed) {
                el.innerHTML = '<span class="status-badge status-completed"><i class="fas fa-check-circle"></i> Completed</span>';
                return;
            }

            const diff = target - now;
            const daysEl = el.querySelector('[data-days]');
            const hoursEl = el.querySelector('[data-hours]');
            const minsEl = el.querySelector('[data-mins]');
            const statusEl = el.querySelector('[data-status]');

            if (diff <= 0) {
                // Overdue
                if (daysEl) daysEl.textContent = '0';
                if (hoursEl) hoursEl.textContent = '0';
                if (minsEl) minsEl.textContent = '0';
                if (statusEl) {
                    statusEl.className = 'status-badge status-overdue';
                    statusEl.innerHTML = '<i class="fas fa-exclamation-triangle"></i> Overdue';
                }
                return;
            }

            const days = Math.floor(diff / (1000 * 60 * 60 * 24));
            const hours = Math.floor((diff % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
            const mins = Math.floor((diff % (1000 * 60 * 60)) / (1000 * 60));

            if (daysEl) daysEl.textContent = days;
            if (hoursEl) hoursEl.textContent = hours;
            if (minsEl) minsEl.textContent = mins;

            if (statusEl) {
                let statusClass = 'status-upcoming';
                let label = 'Upcoming';
                if (days === 0) {
                    statusClass = 'status-today';
                    label = 'Today';
                } else if (days === 1) {
                    statusClass = 'status-tomorrow';
                    label = 'Tomorrow';
                } else if (days <= 7) {
                    statusClass = 'status-approaching';
                    label = 'Approaching';
                }
                statusEl.className = 'status-badge ' + statusClass;
                statusEl.innerHTML = '<i class="fas fa-clock"></i> ' + label;
            }
        });
    }

    updateAll();
    setInterval(updateAll, 60000); // update every minute
}

/**
 * Show success/error toast
 */
function showToast(message, type = 'success') {
    Swal.fire({
        toast: true,
        position: 'top-end',
        icon: type,
        title: message,
        showConfirmButton: false,
        timer: 3000,
        timerProgressBar: true
    });
}

document.addEventListener('DOMContentLoaded', function () {
    document.documentElement.classList.add('js-ready');
    const themeButtons = document.querySelectorAll('.theme-toggle');
    function updateThemeButtons() {
        const dark = document.documentElement.dataset.theme === 'dark';
        themeButtons.forEach(function (button) {
            button.setAttribute('aria-pressed', String(dark));
            button.setAttribute('aria-label', dark ? 'Switch to light theme' : 'Switch to dark theme');
            const icon = button.querySelector('i');
            if (icon) icon.className = dark ? 'fa-regular fa-sun' : 'fa-regular fa-moon';
        });
    }
    const savedTheme = document.documentElement.dataset.theme;
    if (!savedTheme) {
        let initialTheme = 'light';
        try { initialTheme = localStorage.getItem('vaxcare-theme') === 'dark' ? 'dark' : 'light'; } catch (error) {}
        document.documentElement.dataset.theme = initialTheme;
    }
    updateThemeButtons();
    themeButtons.forEach(function (button) {
        button.addEventListener('click', function () {
            const next = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
            document.documentElement.dataset.theme = next;
            try { localStorage.setItem('vaxcare-theme', next); } catch (error) {}
            updateThemeButtons();
        });
    });

    const menuButton = document.querySelector('.landing-menu-toggle');
    const menu = document.getElementById('landing-nav');
    function setMenu(open) {
        if (!menuButton || !menu) return;
        menu.classList.toggle('is-open', open);
        menu.classList.toggle('open', open);
        menuButton.setAttribute('aria-expanded', String(open));
        menuButton.setAttribute('aria-label', open ? 'Close navigation' : 'Open navigation');
        const icon = menuButton.querySelector('i');
        if (icon) icon.className = open ? 'fa-solid fa-xmark' : 'fa-solid fa-bars';
    }
    if (menuButton && menu) {
        menuButton.addEventListener('click', function (event) {
            event.preventDefault();
            setMenu(!menu.classList.contains('is-open'));
        });
        menu.querySelectorAll('a').forEach(function (link) {
            link.addEventListener('click', function () { setMenu(false); });
        });
        document.addEventListener('click', function (event) {
            if (!menu.classList.contains('is-open')) return;
            if (!menu.contains(event.target) && !menuButton.contains(event.target)) setMenu(false);
        });
        window.addEventListener('resize', function () {
            if (window.innerWidth > 767) setMenu(false);
        });
    }
    document.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape') return;
        if (menu && menu.classList.contains('is-open')) {
            setMenu(false);
            menuButton.focus();
        }
        const sidebar = document.getElementById('sidebar');
        const sidebarClose = document.getElementById('sidebarClose');
        if (sidebar && sidebar.classList.contains('show') && sidebarClose) sidebarClose.click();
    });

    const carousel = document.querySelector('[data-carousel]');
    if (!carousel) return;
    const slides = Array.from(carousel.querySelectorAll('[data-slide]'));
    const dots = Array.from(carousel.querySelectorAll('[data-slide-to]'));
    const previous = carousel.querySelector('[data-carousel-prev]');
    const next = carousel.querySelector('[data-carousel-next]');
    const pause = carousel.querySelector('[data-carousel-pause]');
    const counter = carousel.querySelector('.slide-counter');
    const motion = window.matchMedia('(prefers-reduced-motion: reduce)');
    let current = 0;
    let paused = motion.matches;
    let timer = null;
    let hovering = false;
    let focused = false;

    function showSlide(index, manual) {
        current = (index + slides.length) % slides.length;
        slides.forEach(function (slide, i) { slide.hidden = i !== current; });
        dots.forEach(function (dot, i) { dot.setAttribute('aria-pressed', String(i === current)); });
        if (counter) {
            counter.setAttribute('aria-live', manual ? 'polite' : 'off');
            counter.textContent = String(current + 1).padStart(2, '0') + ' / ' + String(slides.length).padStart(2, '0');
        }
    }
    function updatePause() {
        pause.setAttribute('aria-pressed', String(paused));
        pause.setAttribute('aria-label', 'Pause slideshow');
        const icon = pause.querySelector('i');
        if (icon) icon.className = paused ? 'fa-solid fa-play' : 'fa-solid fa-pause';
    }
    function schedule() {
        clearInterval(timer);
        if (!paused && !hovering && !focused && !document.hidden) {
            timer = setInterval(function () { showSlide(current + 1, false); }, 7000);
        }
    }
    previous.addEventListener('click', function () { showSlide(current - 1, true); schedule(); });
    next.addEventListener('click', function () { showSlide(current + 1, true); schedule(); });
    dots.forEach(function (dot) {
        dot.addEventListener('click', function () { showSlide(Number(dot.dataset.slideTo), true); schedule(); });
    });
    pause.addEventListener('click', function () { paused = !paused; updatePause(); schedule(); });
    carousel.addEventListener('mouseenter', function () { hovering = true; schedule(); });
    carousel.addEventListener('mouseleave', function () { hovering = false; schedule(); });
    carousel.addEventListener('focusin', function () { focused = true; schedule(); });
    carousel.addEventListener('focusout', function (event) {
        if (!carousel.contains(event.relatedTarget)) { focused = false; schedule(); }
    });
    document.addEventListener('visibilitychange', schedule);
    if (motion.addEventListener) motion.addEventListener('change', function (event) {
        if (event.matches) { paused = true; updatePause(); schedule(); }
    });
    updatePause();
    showSlide(0, false);
    schedule();
});