import { useRef, useState } from 'react';
import { Link, Navigate, useNavigate } from 'react-router-dom';
import MessageDialog from '../components/MessageDialog.jsx';
import ThemeToggle from '../components/ThemeToggle.jsx';
import { homeFor } from '../lib/api.js';
import { useAuth } from '../auth/AuthContext.jsx';

export default function Login() {
    const { user, login, signedInElsewhere, continueSignedInElsewhere } = useAuth();
    const navigate = useNavigate();

    const [username, setUsername] = useState('');
    const [password, setPassword] = useState('');
    const [showPassword, setShowPassword] = useState(false);
    const [error, setError] = useState(null);
    const [submitting, setSubmitting] = useState(false);
    const [limitNotice, setLimitNotice] = useState(null);
    const usernameInputRef = useRef(null);
    const passwordInputRef = useRef(null);

    const MAX_LOGIN_CHARS = 30;

    function handleFieldChange(fieldLabel, setter, rawValue, targetRef) {
        if (rawValue.length > MAX_LOGIN_CHARS) {
            setter(rawValue.slice(0, MAX_LOGIN_CHARS));
            setLimitNotice({
                tone: 'warning',
                title: 'Character limit reached',
                description: `${fieldLabel} cannot exceed ${MAX_LOGIN_CHARS} characters. Only the first ${MAX_LOGIN_CHARS} characters were kept.`,
                refocusRef: targetRef,
            });
            return;
        }
        setter(rawValue);
    }

    function closeLimitNotice() {
        const refocusRef = limitNotice?.refocusRef;
        setLimitNotice(null);
        if (refocusRef?.current) {
            window.setTimeout(() => refocusRef.current?.focus(), 0);
        }
    }

    if (user) {
        return <Navigate to={user.password_setup_pending ? '/complete-account-setup' : homeFor(user)} replace />;
    }

    async function handleSubmit(event) {
        event.preventDefault();
        setError(null);
        setSubmitting(true);

        try {
            const signedIn = await login(username.trim(), password);
            navigate(signedIn.password_setup_pending ? '/complete-account-setup' : homeFor(signedIn), { replace: true });
        } catch (err) {
            setError(
                err.status === 401
                    ? 'The username or password is incorrect.'
                    : err.message || 'Unable to sign in right now.',
            );
        } finally {
            setSubmitting(false);
        }
    }

    return (
        <div className="auth-shell">
            <div className="auth-box">
                {/* Left column — brand / copy */}
                <aside className="auth-aside">
                    <Link to="/" className="brand brand-inline">
                        <span className="brand-mark">SS</span>
                        <span className="brand-text">
                            <strong>Smart-Stock</strong>
                            <small>Intelligent Inventory</small>
                        </span>
                    </Link>

                    <div className="auth-aside-copy">
                        <h2>Stock made simple.</h2>
                        <p>
                            Sign in to receive deliveries, run the counter, or review what the store needs next.
                        </p>
                    </div>

                    <ul className="auth-points">
                        <li>Admin and cashier see the right surface for their role</li>
                        <li>Live stock levels, no spreadsheet sync</li>
                        <li>Forecast suggestions built from real sales</li>
                    </ul>
                </aside>

                {/* Right column — form */}
                <main className="auth-main">
                    <div className="auth-main-topbar">
                        <Link to="/" className="brand brand-inline auth-mobile-brand" aria-label="Smart-Stock Home">
                            <span className="brand-mark">SS</span>
                            <span className="brand-text">
                                <strong>Smart-Stock</strong>
                                <small>Intelligent Inventory</small>
                            </span>
                        </Link>
                        <div className="auth-theme-toggle">
                            <ThemeToggle />
                        </div>
                    </div>
                    <header className="auth-main-head">
                        <h1>Sign in</h1>
                        <p>Use the username or email assigned by the store admin.</p>
                    </header>

                    <form onSubmit={handleSubmit} className="form" noValidate>
                        <label className="field">
                            <span>Username or email</span>
                            <div className="input-prefix-wrap has-icon">
                                <span className="input-prefix input-prefix-icon" aria-hidden="true">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                                        <circle cx="12" cy="8" r="4" />
                                        <path d="M4 21a8 8 0 0 1 16 0" />
                                    </svg>
                                </span>
                                <input
                                    type="text"
                                    ref={usernameInputRef}
                                    name="username"
                                    autoComplete="username"
                                    autoFocus
                                    value={username}
                                    onChange={(event) => handleFieldChange('Username or email', setUsername, event.target.value, usernameInputRef)}
                                    placeholder="e.g. testadmin or testadmin@gmail.com"
                                    required
                                />
                            </div>
                        </label>

                        <label className="field">
                            <span>Password</span>
                            <div className="input-with-action">
                                <input
                                    type={showPassword ? 'text' : 'password'}
                                    ref={passwordInputRef}
                                    name="password"
                                    autoComplete="current-password"
                                    value={password}
                                    onChange={(event) => handleFieldChange('Password', setPassword, event.target.value, passwordInputRef)}
                                    placeholder="••••••••"
                                    required
                                />
                                <button
                                    type="button"
                                    className="input-action"
                                    onClick={() => setShowPassword((visible) => !visible)}
                                >
                                    {showPassword ? 'Hide' : 'Show'}
                                </button>
                            </div>
                        </label>

                        <div style={{ display: 'flex', justifyContent: 'flex-end', marginTop: '-6px' }}>
                            <Link to="/forgot-password" style={{ fontSize: '13px', fontWeight: 500 }}>
                                Forgot password?
                            </Link>
                        </div>

                        {error && (
                            <p className="form-error" role="alert">
                                {error}
                            </p>
                        )}

                        <button type="submit" className="btn btn-primary btn-block btn-lg" disabled={submitting}>
                            {submitting ? 'Signing in…' : 'Sign in'}
                        </button>
                    </form>

                    <p className="auth-footnote">
                        Accounts are created by an admin. No self-registration.
                    </p>
                </main>
            </div>

            {limitNotice && (
                <MessageDialog
                    tone={limitNotice.tone}
                    title={limitNotice.title}
                    description={limitNotice.description}
                    closeLabel="OK"
                    onClose={closeLimitNotice}
                />
            )}

            {signedInElsewhere && (
                <MessageDialog
                    tone="info"
                    title="Already signed in"
                    description={`You are already signed in as ${signedInElsewhere.name || signedInElsewhere.username} (${signedInElsewhere.role === 'admin' ? 'Admin' : 'Cashier'}) in another tab. Continue to your workspace instead of signing in again.`}
                    closeLabel={signedInElsewhere.role === 'admin' ? 'Continue to dashboard' : 'Continue to POS Checkout'}
                    onClose={() => {
                        const activeUser = continueSignedInElsewhere();
                        navigate(homeFor(activeUser), { replace: true });
                    }}
                />
            )}
        </div>
    );
}
