import { useEffect, useRef, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { useAuth } from '../auth/AuthContext.jsx';
import { titleCaseName } from '../lib/format.js';
import { clearAllNavBadges } from '../lib/navBadges.js';
import SystemDialog from './SystemDialog.jsx';
import { Toast } from './Feedback.jsx';

const FLASH_TOAST_KEY = 'smart-stock-flash-toast';

/**
 * Topbar account menu — replaces the old sidebar-footer user box.
 *
 * Trigger pill (avatar + name + chevron) on the right side of the topbar,
 * next to the theme toggle. Opens a dropdown with the account identity
 * (name, @username, role), an "Account" action that edits the CURRENTLY USING
 * account in a modal (the Users page only handles the other accounts) and a
 * Sign out action. Same open/close behaviour as the notification bell:
 * outside click and Escape close it.
 */
export default function UserMenu() {
    const { user, logout } = useAuth();
    const navigate = useNavigate();
    const [open, setOpen] = useState(false);
    const [busy, setBusy] = useState(false);
    const [systemOpen, setSystemOpen] = useState(false);
    const [toast, setToast] = useState(() => {
        try {
            const msg = sessionStorage.getItem(FLASH_TOAST_KEY);
            if (msg) {
                sessionStorage.removeItem(FLASH_TOAST_KEY);
                return msg;
            }
        } catch {
            // Ignore storage errors.
        }
        return null;
    });
    const wrapRef = useRef(null);

    useEffect(() => {
        if (!open) {
            return;
        }

        const onDown = (event) => {
            if (wrapRef.current && !wrapRef.current.contains(event.target)) {
                setOpen(false);
            }
        };

        const onKey = (event) => {
            if (event.key === 'Escape') {
                setOpen(false);
            }
        };

        document.addEventListener('mousedown', onDown);
        document.addEventListener('keydown', onKey);

        return () => {
            document.removeEventListener('mousedown', onDown);
            document.removeEventListener('keydown', onKey);
        };
    }, [open]);

    async function handleSignOut() {
        if (busy) {
            return;
        }

        setBusy(true);

        try {
            await logout();
            navigate('/login', { replace: true });
        } finally {
            setBusy(false);
        }
    }

    return (
        <div className="user-menu" ref={wrapRef}>
            {toast && <Toast tone="success" onClose={() => setToast(null)}>{toast}</Toast>}
            <button
                type="button"
                className={`user-menu-btn${open ? ' is-open' : ''}`}
                onClick={() => setOpen((value) => !value)}
                aria-haspopup="menu"
                aria-expanded={open}
                aria-label="Account menu"
            >
                <span className="avatar">{(user?.name ?? '?').charAt(0).toUpperCase()}</span>
                <span className="user-menu-who">
                    <strong>{titleCaseName(user?.name)}</strong>
                    <small>{user?.email}</small>
                </span>
            </button>

            {open && (
                <div className="user-menu-panel" role="menu" aria-label="Account">
                    <div className="user-menu-id">
                        <span className="avatar">{(user?.name ?? '?').charAt(0).toUpperCase()}</span>
                        <div className="user-menu-id-text">
                            <strong>{titleCaseName(user?.name)}</strong>
                            <small>@{user?.username}</small>
                        </div>
                        <span className={`pill ${user?.role === 'admin' ? 'pill-warn' : 'pill-neutral'}`}>
                            {user?.role}
                        </span>
                    </div>

                    <div className="user-menu-sep" aria-hidden="true" />

                    <button
                        type="button"
                        className="user-menu-item"
                        role="menuitem"
                        onClick={() => {
                            setOpen(false);
                            setSystemOpen(true);
                        }}
                    >
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                            <circle cx="12" cy="12" r="3" />
                            <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9c.26.604.852.997 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1Z" />
                        </svg>
                        <span>Settings</span>
                    </button>

                    <button
                        type="button"
                        className="user-menu-item user-menu-signout"
                        role="menuitem"
                        disabled={busy}
                        onClick={handleSignOut}
                    >
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                            <path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4" />
                            <path d="M16 17l5-5-5-5M21 12H9" />
                        </svg>
                        <span>{busy ? 'Signing out…' : 'Sign out'}</span>
                    </button>
                </div>
            )}

            {systemOpen && (
                <SystemDialog
                    onClose={() => setSystemOpen(false)}
                    onDevModeChanged={(message) => setToast(message)}
                    onSaved={(message) => {
                        setSystemOpen(false);
                        setToast(message);
                    }}
                    onCleared={(message) => {
                        setSystemOpen(false);
                        clearAllNavBadges();
                        try {
                            sessionStorage.setItem(FLASH_TOAST_KEY, message);
                        } catch {
                            // Ignore storage errors.
                        }
                        window.location.reload();
                    }}
                />
            )}
        </div>
    );
}
