const menu = document.querySelector('[data-menu]');
const nav = document.getElementById('main-navigation');
const dropdowns = [...document.querySelectorAll('.nav-drop')];
const advocateCarousel = document.querySelector('[data-live-advocates]');

if (advocateCarousel) {
    const controls = () => {
        const track = advocateCarousel.querySelector('[data-advocate-track]');
        const buttons = advocateCarousel.querySelector('[data-carousel-controls]');
        if (track && buttons) buttons.hidden = track.scrollWidth <= track.clientWidth + 2;
    };
    const sizeObserver = new ResizeObserver(controls);
    sizeObserver.observe(advocateCarousel);
    controls();
    advocateCarousel.addEventListener('click', (event) => {
        const button = event.target.closest('[data-carousel-step]');
        const track = advocateCarousel.querySelector('[data-advocate-track]');
        if (!button || !track) return;
        track.scrollBy({
            left: Number(button.dataset.carouselStep) * track.clientWidth,
            behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth',
        });
    });
    let refreshing = false;
    setInterval(async () => {
        if (document.hidden || refreshing || advocateCarousel.contains(document.activeElement) || advocateCarousel.matches(':hover')) return;
        refreshing = true;
        try {
            const response = await fetch(advocateCarousel.dataset.liveAdvocates, { cache: 'no-store' });
            if (!response.ok) return;
            const html = await response.text();
            if (advocateCarousel.contains(document.activeElement) || advocateCarousel.matches(':hover')) return;
            const offset = advocateCarousel.querySelector('[data-advocate-track]')?.scrollLeft ?? 0;
            advocateCarousel.innerHTML = html;
            const track = advocateCarousel.querySelector('[data-advocate-track]');
            if (track) track.scrollLeft = offset;
            controls();
        } catch {
            // Keep the last successful directory response during a connection failure.
        } finally {
            refreshing = false;
        }
    }, 30_000);
}

function closeDropdowns(except) {
    dropdowns.forEach((dropdown) => {
        if (dropdown !== except) dropdown.open = false;
    });
}

dropdowns.forEach((dropdown) => {
    dropdown.addEventListener('toggle', () => {
        if (dropdown.open) closeDropdowns(dropdown);
    });
});

if (menu && nav) {
    const setMenu = (isOpen) => {
        menu.setAttribute('aria-expanded', String(isOpen));
        if (!isOpen) closeDropdowns();
    };

    menu.addEventListener('click', () => setMenu(menu.getAttribute('aria-expanded') === 'false'));
    nav.addEventListener('click', (event) => {
        if (event.target.closest('a')) setMenu(false);
    });
    document.addEventListener('click', (event) => {
        if (!nav.contains(event.target) && !menu.contains(event.target)) setMenu(false);
    });
    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') return;
        const openDropdown = dropdowns.find((dropdown) => dropdown.open);
        if (openDropdown) {
            openDropdown.open = false;
            openDropdown.querySelector('summary').focus();
        } else if (menu.getAttribute('aria-expanded') === 'true') {
            setMenu(false);
            menu.focus();
        }
    });
}

const saveLawyer = document.querySelector('[data-save-lawyer]');
saveLawyer?.addEventListener('click', async () => {
    const feedback = document.querySelector('[data-save-feedback]');
    const saved = saveLawyer.getAttribute('aria-pressed') === 'true';
    saveLawyer.disabled = true;
    feedback.textContent = '';
    try {
        const response = await fetch(saveLawyer.dataset.saveLawyer, {
            method: 'PUT',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            },
            body: JSON.stringify({ saved: !saved }),
        });
        if (!response.ok) throw new Error('Unable to update your saved lawyers. Sign in again if your session expired.');
        saveLawyer.setAttribute('aria-pressed', String(!saved));
        saveLawyer.textContent = saved ? 'Save lawyer' : 'Lawyer saved';
    } catch (error) {
        feedback.textContent = error.message;
    } finally {
        saveLawyer.disabled = false;
    }
});
