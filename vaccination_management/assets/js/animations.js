/**
 * VaxCare animations — performance-first
 * Heavy effects only on desktop + fine pointer + motion OK
 */
(function () {
    'use strict';

    var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var coarsePointer = window.matchMedia && window.matchMedia('(pointer: coarse)').matches;
    var isNarrow = window.matchMedia && window.matchMedia('(max-width: 991.98px)').matches;
    var allowHeavy = !reduceMotion && !coarsePointer && !isNarrow;

    /* Inject minimal motion styles only when needed */
    function injectBaseStyles() {
        if (document.getElementById('vx-anim-base')) return;
        var style = document.createElement('style');
        style.id = 'vx-anim-base';
        style.textContent = [
            'html{scroll-behavior:smooth}',
            '@media(prefers-reduced-motion:reduce){html{scroll-behavior:auto!important}}',
            '.vx-reveal{opacity:0;transform:translate3d(0,18px,0);transition:opacity.55s ease,transform.55s ease}',
            '.vx-reveal.vx-visible{opacity:1;transform:none}',
            '.vx-ripple{position:relative;overflow:hidden;isolation:isolate}',
            '.vx-ripple-wave{position:absolute;border-radius:50%;pointer-events:none;background:rgba(255,255,255,.28);transform:scale(0);animation:vx-ripple.5s ease-out forwards;z-index:2}',
            '@keyframes vx-ripple{to{transform:scale(1);opacity:0}}',
            '.vx-scroll-progress{position:fixed;top:0;left:0;width:0;height:2px;z-index:2000;pointer-events:none;background:linear-gradient(90deg,#2878D0,#17AFA1);transition:width.08s linear}'
        ].join('');
        document.head.appendChild(style);
    }

    function initReveal() {
        if (reduceMotion) return;
        var nodes = document.querySelectorAll(
            '.content-area .card, .content-area .stat-card, .landing-section, .impact-card, .service-card'
        );
        if (!nodes.length) return;

        if (!('IntersectionObserver' in window)) {
            nodes.forEach(function (n) { n.classList.add('vx-visible'); });
            return;
        }

        var io = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting) {
                    entry.target.classList.add('vx-visible');
                    io.unobserve(entry.target);
                }
            });
        }, { threshold: 0.12, rootMargin: '0px 0px -8% 0px' });

        nodes.forEach(function (node, i) {
            if (node.classList.contains('vx-reveal')) return;
            node.classList.add('vx-reveal');
            if (!isNarrow) node.style.transitionDelay = (i % 4) * 40 + 'ms';
            io.observe(node);
        });
    }

    function initCountUps() {
        if (reduceMotion) {
            document.querySelectorAll('[data-count]').forEach(function (el) {
                el.textContent = el.getAttribute('data-count') || el.textContent;
            });
            return;
        }
        var counters = document.querySelectorAll('[data-count]');
        if (!counters.length) return;

        function animate(el) {
            var target = parseInt(el.getAttribute('data-count'), 10) || 0;
            var start = 0;
            var duration = isNarrow ? 600 : 900;
            var startTime = null;
            function frame(ts) {
                if (!startTime) startTime = ts;
                var p = Math.min((ts - startTime) / duration, 1);
                var eased = 1 - Math.pow(1 - p, 3);
                el.textContent = Math.round(start + (target - start) * eased);
                if (p < 1) requestAnimationFrame(frame);
            }
            requestAnimationFrame(frame);
        }

        if (!('IntersectionObserver' in window)) {
            counters.forEach(animate);
            return;
        }
        var io = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting) {
                    animate(entry.target);
                    io.unobserve(entry.target);
                }
            });
        }, { threshold: 0.4 });
        counters.forEach(function (el) { io.observe(el); });
    }

    function initScrollProgress() {
        if (reduceMotion || isNarrow) return;
        if (document.querySelector('.vx-scroll-progress')) return;
        var bar = document.createElement('div');
        bar.className = 'vx-scroll-progress';
        bar.setAttribute('aria-hidden', 'true');
        document.body.appendChild(bar);
        var ticking = false;
        function update() {
            var root = document.documentElement;
            var max = root.scrollHeight - window.innerHeight;
            var progress = max > 0 ? (window.scrollY / max) * 100 : 0;
            bar.style.width = Math.min(100, Math.max(0, progress)) + '%';
            ticking = false;
        }
        window.addEventListener('scroll', function () {
            if (!ticking) {
                requestAnimationFrame(update);
                ticking = true;
            }
        }, { passive: true });
        update();
    }

    function initHeaderScroll() {
        var header = document.querySelector('.landing-header');
        if (!header) return;
        var ticking = false;
        function onScroll() {
            if (window.scrollY > 20) header.classList.add('is-scrolled');
            else header.classList.remove('is-scrolled');
            ticking = false;
        }
        window.addEventListener('scroll', function () {
            if (!ticking) {
                requestAnimationFrame(onScroll);
                ticking = true;
            }
        }, { passive: true });
        onScroll();
    }

    function initSmoothAnchors() {
        document.querySelectorAll('a[href^="#"]').forEach(function (a) {
            a.addEventListener('click', function (e) {
                var id = a.getAttribute('href');
                if (!id || id === '#') return;
                var el = document.querySelector(id);
                if (!el) return;
                e.preventDefault();
                el.scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth', block: 'start' });
            });
        });
    }

    /* Lightweight ripple — desktop only */
    function initRipples() {
        if (!allowHeavy) return;
        document.querySelectorAll('.btn-primary, .landing-button').forEach(function (el) {
            if (el.dataset.rippleInit) return;
            el.dataset.rippleInit = '1';
            el.classList.add('vx-ripple');
            el.addEventListener('click', function (e) {
                var rect = el.getBoundingClientRect();
                var size = Math.max(rect.width, rect.height) * 1.4;
                var wave = document.createElement('span');
                wave.className = 'vx-ripple-wave';
                wave.style.width = wave.style.height = size + 'px';
                wave.style.left = (e.clientX - rect.left - size / 2) + 'px';
                wave.style.top = (e.clientY - rect.top - size / 2) + 'px';
                el.appendChild(wave);
                setTimeout(function () { wave.remove(); }, 520);
            });
        });
    }

    /* Desktop-only tilt (cheap, no continuous RAF) */
    function initTilt() {
        if (!allowHeavy) return;
        document.querySelectorAll('.stat-card').forEach(function (card) {
            if (card.dataset.tiltInit) return;
            card.dataset.tiltInit = '1';
            card.addEventListener('mousemove', function (e) {
                var rect = card.getBoundingClientRect();
                var x = (e.clientX - rect.left) / rect.width;
                var y = (e.clientY - rect.top) / rect.height;
                card.style.transform = 'perspective(800px) rotateX(' + ((y - 0.5) * -4) + 'deg) rotateY(' + ((x - 0.5) * 4) + 'deg)';
            });
            card.addEventListener('mouseleave', function () {
                card.style.transform = '';
            });
        });
    }

    function boot() {
        injectBaseStyles();
        document.body.classList.add('vx-motion-ready');
        initReveal();
        initCountUps();
        initHeaderScroll();
        initSmoothAnchors();
        initScrollProgress();
        initRipples();
        initTilt();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot, { once: true });
    } else {
        boot();
    }
})();
