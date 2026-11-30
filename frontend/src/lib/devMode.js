import { useSyncExternalStore } from 'react';

/**
 * Dev Mode flag (per browser, persisted in localStorage).
 *
 * When ON, every "Add sample data" kebab option is shown across the admin
 * pages. When OFF, they are all hidden. Turning it ON requires the signed-in
 * admin's password (verified server-side in Settings -> Dev Mode).
 */
const KEY = 'smartstock.devMode';
const listeners = new Set();

function read() {
    try {
        return window.localStorage.getItem(KEY) === '1';
    } catch {
        return false;
    }
}

let current = read();

function syncDomAttr(on) {
    if (typeof document === 'undefined') return;
    if (on) {
        document.documentElement.setAttribute('data-dev-mode', 'on');
    } else {
        document.documentElement.removeAttribute('data-dev-mode');
    }
}

syncDomAttr(current);

export function getDevMode() {
    return current;
}

export function setDevMode(next) {
    current = Boolean(next);
    syncDomAttr(current);
    try {
        if (current) window.localStorage.setItem(KEY, '1');
        else window.localStorage.removeItem(KEY);
    } catch {
        /* storage unavailable: keep in-memory value */
    }
    listeners.forEach((listener) => listener());
}

function subscribe(listener) {
    listeners.add(listener);
    const onStorage = (event) => {
        if (event.key === KEY) {
            current = read();
            syncDomAttr(current);
            listener();
        }
    };
    window.addEventListener('storage', onStorage);
    return () => {
        listeners.delete(listener);
        window.removeEventListener('storage', onStorage);
    };
}

export function useDevMode() {
    return useSyncExternalStore(subscribe, getDevMode, () => false);
}
