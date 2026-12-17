const STORAGE_KEY = 'color-scheme';

function getMeta() {
    return document.querySelector('meta[name="color-scheme"]');
}

function getSystemScheme() {
    return window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
}

function getStoredScheme() {
    try {
        const value = localStorage.getItem(STORAGE_KEY);
        return value === 'light' || value === 'dark' ? value : null;
    } catch {
        return null;
    }
}

function getEffectiveScheme() {
    return getStoredScheme() ?? getSystemScheme();
}

function applyScheme(stored) {
    const meta = getMeta();
    if (meta) {
        meta.content = stored ?? 'light dark';
    }
}

window.toggleColorScheme = function toggleColorScheme() {
    const current = getEffectiveScheme();
    const target = current === 'dark' ? 'light' : 'dark';
    const system = getSystemScheme();

    try {
        if (target === system) {
            localStorage.removeItem(STORAGE_KEY);
            applyScheme(null);
        } else {
            localStorage.setItem(STORAGE_KEY, target);
            applyScheme(target);
        }
    } catch {
        applyScheme(target);
    }
};

window.addEventListener('storage', (event) => {
    if (event.key === STORAGE_KEY) {
        applyScheme(getStoredScheme());
    }
});
