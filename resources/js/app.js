// Accessible progressive-enhancement interactions for Dekolife (no extra frameworks).

function initDrawers() {
    const triggers = document.querySelectorAll('[data-drawer-open]');
    triggers.forEach((trigger) => {
        const targetId = trigger.getAttribute('data-drawer-open');
        const drawer = targetId ? document.getElementById(targetId) : null;
        if (!drawer) return;

        const open = () => {
            drawer.hidden = false;
            trigger.setAttribute('aria-expanded', 'true');
            document.body.style.overflow = 'hidden';
            const firstFocusable = drawer.querySelector('a, button, input, select, textarea');
            if (firstFocusable instanceof HTMLElement) {
                firstFocusable.focus();
            }
        };

        const close = () => {
            drawer.hidden = true;
            trigger.setAttribute('aria-expanded', 'false');
            document.body.style.overflow = '';
            if (trigger instanceof HTMLElement) {
                trigger.focus();
            }
        };

        trigger.addEventListener('click', open);

        drawer.querySelectorAll('[data-drawer-close]').forEach((closer) => {
            closer.addEventListener('click', close);
        });

        drawer.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                close();
            }
        });
    });
}

function initHeroCarousel() {
    const carousel = document.querySelector('[data-hero-carousel]');
    if (!carousel) return;

    const slides = Array.from(carousel.querySelectorAll('[data-hero-slide]'));
    const dots = Array.from(carousel.querySelectorAll('[data-hero-dot]'));
    const prev = carousel.querySelector('[data-hero-prev]');
    const next = carousel.querySelector('[data-hero-next]');
    if (slides.length <= 1) return;

    let index = 0;
    let paused = false;
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    const render = (nextIndex) => {
        index = (nextIndex + slides.length) % slides.length;
        slides.forEach((slide, i) => {
            const active = i === index;
            slide.hidden = !active;
            slide.setAttribute('aria-hidden', active ? 'false' : 'true');
        });
        dots.forEach((dot, i) => {
            dot.setAttribute('aria-current', i === index ? 'true' : 'false');
        });
    };

    prev?.addEventListener('click', () => render(index - 1));
    next?.addEventListener('click', () => render(index + 1));
    dots.forEach((dot, i) => dot.addEventListener('click', () => render(i)));

    carousel.addEventListener('mouseenter', () => { paused = true; });
    carousel.addEventListener('mouseleave', () => { paused = false; });
    carousel.addEventListener('focusin', () => { paused = true; });
    carousel.addEventListener('focusout', () => { paused = false; });

    if (!reducedMotion) {
        window.setInterval(() => {
            if (!paused && !document.hidden) {
                render(index + 1);
            }
        }, 7000);
    }
}

function initCopyButtons() {
    document.querySelectorAll('[data-copy-target]').forEach((button) => {
        button.addEventListener('click', async () => {
            const id = button.getAttribute('data-copy-target');
            const input = id ? document.getElementById(id) : null;
            const text = input instanceof HTMLInputElement || input instanceof HTMLTextAreaElement
                ? input.value
                : button.getAttribute('data-copy-text') || '';
            if (!text) return;

            try {
                await navigator.clipboard.writeText(text);
                const label = button.querySelector('[data-copy-label]');
                if (label) {
                    const orig = label.textContent;
                    label.textContent = 'کپی شد';
                    window.setTimeout(() => { label.textContent = orig; }, 1800);
                }
            } catch {
                if (input instanceof HTMLInputElement) {
                    input.select();
                }
            }
        });
    });
}

function initQuantitySteppers() {
    document.querySelectorAll('[data-stepper]').forEach((wrapper) => {
        const input = wrapper.querySelector('input[type="number"]');
        const dec = wrapper.querySelector('[data-step-dec]');
        const inc = wrapper.querySelector('[data-step-inc]');
        if (!(input instanceof HTMLInputElement)) return;

        const min = input.min !== '' ? Number(input.min) : 0;
        const max = input.max !== '' ? Number(input.max) : 9999;

        dec?.addEventListener('click', () => {
            const current = Number(input.value || 0);
            input.value = String(Math.max(min, current - 1));
            input.dispatchEvent(new Event('change', { bubbles: true }));
        });
        inc?.addEventListener('click', () => {
            const current = Number(input.value || 0);
            input.value = String(Math.min(max, current + 1));
            input.dispatchEvent(new Event('change', { bubbles: true }));
        });
    });
}

function initPasswordToggles() {
    document.querySelectorAll('[data-password-toggle]').forEach((button) => {
        const targetId = button.getAttribute('data-password-toggle');
        const input = targetId ? document.getElementById(targetId) : null;
        if (!(input instanceof HTMLInputElement)) return;

        button.addEventListener('click', () => {
            const showing = input.type === 'text';
            input.type = showing ? 'password' : 'text';
            button.setAttribute('aria-pressed', showing ? 'false' : 'true');
            button.setAttribute('aria-label', showing ? 'نمایش گذرواژه' : 'پنهان‌کردن گذرواژه');
        });
    });
}

document.addEventListener('DOMContentLoaded', () => {
    initDrawers();
    initHeroCarousel();
    initCopyButtons();
    initQuantitySteppers();
    initPasswordToggles();
});
