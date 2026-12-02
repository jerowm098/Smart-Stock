export function loadSavedPlaceholder(storageKey, fallback) {
    try {
        const raw = localStorage.getItem(storageKey);
        if (raw) {
            const parsed = JSON.parse(raw);
            if (parsed && typeof parsed === 'object' && parsed.name) {
                return parsed;
            }
        }
    } catch {
        // Ignore storage errors and use fallback.
    }
    return fallback;
}

export function savePlaceholder(storageKey, sample) {
    try {
        localStorage.setItem(storageKey, JSON.stringify(sample));
    } catch {
        // Ignore storage errors (private browsing / quota).
    }
}
