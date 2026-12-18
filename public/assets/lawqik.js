const menu = document.querySelector('[data-menu]');
const nav = document.getElementById('main-navigation');
const dropdowns = [...document.querySelectorAll('.nav-drop')];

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
