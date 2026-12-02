import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState } from 'react';
import { api } from '../lib/api.js';

const AuthContext = createContext(null);

/**
 * Last known signed-in user (shape: id / name / username / email / role — no
 * tokens). Read synchronously on first render so the landing page paints the
 * correct CTA immediately instead of waiting for the /api/auth/user round trip.
 * Display-only: every protected route still re-validates against the backend.
 */
const STORAGE_KEY = 'smartstock.auth.user';
const LOGOUT_EVENT_KEY = 'smartstock.auth.logout_at';
const LOGIN_EVENT_KEY = 'smartstock.auth.login_at';

function readStoredUser() {
    try {
        const raw = window.localStorage.getItem(STORAGE_KEY);

        return raw ? JSON.parse(raw) : null;
    } catch {
        return null;
    }
}

export function AuthProvider({ children }) {
    const [user, setUser] = useState(readStoredUser);
    const [loading, setLoading] = useState(true);
    const [signedOutElsewhere, setSignedOutElsewhere] = useState(false);
    const [signedInElsewhere, setSignedInElsewhere] = useState(null);
    const [accountSwitchedElsewhere, setAccountSwitchedElsewhere] = useState(null);
    const userRef = useRef(user);
    userRef.current = user;

    const refresh = useCallback(async () => {
        try {
            const data = await api('/api/auth/user');
            setUser(data.user);
            setSignedOutElsewhere(false);
            setSignedInElsewhere(null);
            setAccountSwitchedElsewhere(null);
        } catch {
            setUser(null);
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => {
        refresh();
    }, [refresh]);

    /* Mirror the resolved user into storage so the next load starts informed. */
    useEffect(() => {
        if (signedOutElsewhere || signedInElsewhere || accountSwitchedElsewhere) return;
        try {
            if (user) {
                window.localStorage.setItem(STORAGE_KEY, JSON.stringify(user));
            } else {
                window.localStorage.removeItem(STORAGE_KEY);
            }
        } catch {
            /* Private mode / storage disabled — the cache is only an optimisation. */
        }
    }, [user, signedOutElsewhere, signedInElsewhere, accountSwitchedElsewhere]);

    /* Cross-tab auth sync (Admin & Cashier):
       - If signed in here and another tab logs out -> show signed-out notice.
       - If signed in here and another tab signs into a different account -> show session-changed notice.
       - If signed out here (e.g. on /login) and another tab signs in -> show already-signed-in notice. */
    useEffect(() => {
        const syncFromStorage = () => {
            const stored = readStoredUser();
            if (userRef.current && !stored) {
                setAccountSwitchedElsewhere(null);
                setSignedOutElsewhere(true);
            } else if (userRef.current && stored && stored.id !== userRef.current.id) {
                setSignedOutElsewhere(false);
                setAccountSwitchedElsewhere(stored);
            } else if (!userRef.current && stored) {
                setSignedInElsewhere(stored);
            }
        };

        const onStorage = (event) => {
            if (
                userRef.current
                && (event.key === LOGOUT_EVENT_KEY || (event.key === STORAGE_KEY && event.newValue === null))
            ) {
                setAccountSwitchedElsewhere(null);
                setSignedOutElsewhere(true);
                return;
            }

            if (event.key === LOGIN_EVENT_KEY || (event.key === STORAGE_KEY && event.newValue)) {
                const stored = readStoredUser();
                if (!stored) return;

                if (!userRef.current) {
                    setSignedInElsewhere(stored);
                } else if (stored.id !== userRef.current.id) {
                    setSignedOutElsewhere(false);
                    setAccountSwitchedElsewhere(stored);
                }
            }
        };

        const onVisibilityChange = () => {
            if (document.visibilityState === 'visible') {
                syncFromStorage();
            }
        };

        window.addEventListener('storage', onStorage);
        window.addEventListener('focus', syncFromStorage);
        document.addEventListener('visibilitychange', onVisibilityChange);

        return () => {
            window.removeEventListener('storage', onStorage);
            window.removeEventListener('focus', syncFromStorage);
            document.removeEventListener('visibilitychange', onVisibilityChange);
        };
    }, []);

    const login = useCallback(async (username, password) => {
        const data = await api('/api/auth/login', {
            method: 'POST',
            body: { username, password },
        });

        setSignedOutElsewhere(false);
        setSignedInElsewhere(null);
        setAccountSwitchedElsewhere(null);
        setUser(data.user);
        try {
            window.localStorage.setItem(STORAGE_KEY, JSON.stringify(data.user));
            window.localStorage.setItem(LOGIN_EVENT_KEY, String(Date.now()));
        } catch {
            // Ignore storage errors.
        }

        return data.user;
    }, []);

    const logout = useCallback(async () => {
        try {
            await api('/api/auth/logout', { method: 'POST' });
        } finally {
            setSignedOutElsewhere(false);
            setSignedInElsewhere(null);
            setAccountSwitchedElsewhere(null);
            setUser(null);
            try {
                window.localStorage.removeItem(STORAGE_KEY);
                window.localStorage.setItem(LOGOUT_EVENT_KEY, String(Date.now()));
            } catch {
                // Ignore storage errors.
            }
        }
    }, []);

    const acknowledgeSignedOutElsewhere = useCallback(() => {
        setSignedOutElsewhere(false);
        setAccountSwitchedElsewhere(null);
        setUser(null);
        try {
            window.localStorage.removeItem(STORAGE_KEY);
        } catch {
            // Ignore storage errors.
        }
    }, []);

    const continueSignedInElsewhere = useCallback(() => {
        const nextUser = signedInElsewhere ?? accountSwitchedElsewhere ?? readStoredUser();
        setSignedInElsewhere(null);
        setAccountSwitchedElsewhere(null);
        setSignedOutElsewhere(false);
        if (nextUser) {
            setUser(nextUser);
        }
        return nextUser;
    }, [signedInElsewhere, accountSwitchedElsewhere]);

    const value = useMemo(
        () => ({
            user,
            loading,
            signedOutElsewhere,
            signedInElsewhere,
            accountSwitchedElsewhere,
            login,
            logout,
            refresh,
            acknowledgeSignedOutElsewhere,
            continueSignedInElsewhere,
        }),
        [
            user,
            loading,
            signedOutElsewhere,
            signedInElsewhere,
            accountSwitchedElsewhere,
            login,
            logout,
            refresh,
            acknowledgeSignedOutElsewhere,
            continueSignedInElsewhere,
        ],
    );

    return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth() {
    const context = useContext(AuthContext);

    if (!context) {
        throw new Error('useAuth must be used inside <AuthProvider>.');
    }

    return context;
}
