import { useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import ThemeToggle from '../components/ThemeToggle.jsx';
import ConfirmDialog from '../components/ConfirmDialog.jsx';
import { post, validationMessages } from '../lib/api.js';
import { evaluatePassword } from '../lib/passwordStrength.js';

export default function ResetPassword() {
    const [params] = useSearchParams();
    const urlToken = (params.get('token') ?? '').trim();
    const hasUrlToken = urlToken.length > 0;
    const [token, setToken] = useState(urlToken);
    const maskedToken = token.length > 4
        ? `${token.slice(0, 4)}${'•'.repeat(Math.min(token.length - 4, 24))}`
        : token;
    const [password, setPassword] = useState('');
    const [confirm, setConfirm] = useState('');
    const [showPassword, setShowPassword] = useState(false);
    const [showConfirm, setShowConfirm] = useState(false);
    const [submitting, setSubmitting] = useState(false);
    const [error, setError] = useState(null);
    const [doneMessage, setDoneMessage] = useState(null);
    const [resetEmail, setResetEmail] = useState('');
    const [strengthConfirm, setStrengthConfirm] = useState(null);

    const {
        rules: passwordRules,
        score: strengthScore,
        meta: strengthMeta,
        warning: strengthWarning,
    } = evaluatePassword(password);
    const hasConfirm = confirm.length > 0;
    const passwordsMatch = hasConfirm && password === confirm;

    async function submitReset() {
        setStrengthConfirm(null);
        setSubmitting(true);
        try {
            const response = await post('/api/auth/reset-password', {
                token: token.trim(),
                password,
                password_confirmation: confirm,
            });
            setResetEmail(response?.email ?? '');
            setDoneMessage(response?.message ?? 'Your password has been reset.');
        } catch (err) {
            setError(validationMessages(err)[0] ?? err.message ?? 'Could not reset your password.');
        } finally {
            setSubmitting(false);
        }
    }

    async function handleSubmit(event) {
        event.preventDefault();
        setError(null);

        if (password.length < 6) {
            setError('Password must be at least 6 characters.');
            return;
        }
        if (password !== confirm) {
            setError('Passwords do not match.');
            return;
        }

        if (strengthWarning) {
            setStrengthConfirm(strengthWarning);
            return;
        }

        await submitReset();
    }

    return (
        <div className="auth-shell">
            <div className="auth-box">
                <aside className="auth-aside">
                    <Link to="/" className="brand brand-inline">
                        <span className="brand-mark">SS</span>
                        <span className="brand-text">
                            <strong>Smart-Stock</strong>
                            <small>Intelligent Inventory</small>
                        </span>
                    </Link>

                    <div className="auth-aside-copy">
                        <h2>Set a new password.</h2>
                        <p>
                            Choose a new password with at least 6 characters to regain access to your account.
                        </p>
                    </div>

                    <ul className="auth-points">
                        <li>Your reset token can only be used once</li>
                        <li>Expired tokens are automatically rejected</li>
                        <li>Sign in immediately once updated</li>
                    </ul>
                </aside>

                <main className="auth-main">
                    <div className="auth-theme-toggle">
                        <ThemeToggle />
                    </div>
                    <header className="auth-main-head">
                        <h1>{doneMessage ? 'Password reset' : 'Reset password'}</h1>
                        {!doneMessage && (
                            <p>
                                {hasUrlToken
                                    ? 'Choose a new password for your account.'
                                    : 'Enter your reset token and choose a new password.'}
                            </p>
                        )}
                    </header>

                    {doneMessage ? (
                        <div className="form">
                            {resetEmail && (
                                <label className="field">
                                    <span className="field-label">Email address</span>
                                    <div className="input-prefix-wrap has-icon input-with-status">
                                        <span className="input-prefix input-prefix-icon" aria-hidden="true">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                                                <rect x="2" y="4" width="20" height="16" rx="2" />
                                                <path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7" />
                                            </svg>
                                        </span>
                                        <input
                                            type="email"
                                            value={resetEmail}
                                            readOnly
                                            disabled
                                        />
                                        <span className="input-status-check" aria-label="Password reset verified">
                                            <svg viewBox="0 0 12 12" fill="none">
                                                <path d="M2.5 6.2 4.9 8.6 9.5 3.6" />
                                            </svg>
                                        </span>
                                    </div>
                                </label>
                            )}
                            <div className="alert alert-success" role="status">
                                <span>{doneMessage}</span>
                            </div>
                            <Link to="/login" className="btn btn-primary btn-block btn-lg">
                                Sign in with new password
                            </Link>
                        </div>
                    ) : (
                        <form onSubmit={handleSubmit} className="form">
                            <label className="field">
                                <span className="field-label">Reset token</span>
                                <input
                                    type="text"
                                    required
                                    readOnly={hasUrlToken}
                                    disabled={hasUrlToken}
                                    className="mono"
                                    value={hasUrlToken ? maskedToken : token}
                                    onChange={(e) => {
                                        if (!hasUrlToken) {
                                            setToken(e.target.value);
                                        }
                                    }}
                                    placeholder="Paste your reset token"
                                />
                            </label>

                            <label className="field">
                                <span className="field-label">New password</span>
                                <div className="input-with-action">
                                    <input
                                        type={showPassword ? 'text' : 'password'}
                                        required
                                        autoFocus={hasUrlToken}
                                        minLength={6}
                                        autoComplete="new-password"
                                        placeholder="******"
                                        value={password}
                                        onChange={(e) => setPassword(e.target.value)}
                                    />
                                    <button
                                        type="button"
                                        className="input-action"
                                        onClick={() => setShowPassword((v) => !v)}
                                    >
                                        {showPassword ? 'Hide' : 'Show'}
                                    </button>
                                </div>
                                <div className="pw-strength" aria-live="polite">
                                    <div className="pw-meter-row">
                                        <div className="pw-meter" aria-hidden="true">
                                            {[1, 2, 3].map((step) => (
                                                <span
                                                    key={step}
                                                    className={`pw-meter-seg${
                                                        strengthScore >= step && strengthMeta
                                                            ? ` is-${strengthMeta.tone}`
                                                            : ''
                                                    }`}
                                                />
                                            ))}
                                        </div>
                                        {password.length > 0 && strengthMeta && (
                                            <span className={`pw-meter-label is-${strengthMeta.tone}`}>
                                                {strengthMeta.label}
                                            </span>
                                        )}
                                    </div>
                                    <ul className="pw-rules">
                                        {passwordRules.map((rule) => (
                                            <li key={rule.key} className={`pw-rule${rule.met ? ' is-met' : ''}`}>
                                                <span className="pw-check-dot" aria-hidden="true">
                                                    {rule.met && (
                                                        <svg viewBox="0 0 12 12" fill="none">
                                                            <path d="M2.5 6.2 4.9 8.6 9.5 3.6" />
                                                        </svg>
                                                    )}
                                                </span>
                                                <span>{rule.label}</span>
                                            </li>
                                        ))}
                                    </ul>
                                </div>
                            </label>

                            <label className="field">
                                <span className="field-label">Confirm new password</span>
                                <div className="input-with-action">
                                    <input
                                        type={showConfirm ? 'text' : 'password'}
                                        required
                                        minLength={6}
                                        autoComplete="new-password"
                                        placeholder="******"
                                        value={confirm}
                                        onChange={(e) => setConfirm(e.target.value)}
                                    />
                                    <button
                                        type="button"
                                        className="input-action"
                                        onClick={() => setShowConfirm((v) => !v)}
                                    >
                                        {showConfirm ? 'Hide' : 'Show'}
                                    </button>
                                </div>
                                <div
                                    className={`pw-match${
                                        passwordsMatch ? ' is-met' : hasConfirm ? ' is-mismatch' : ''
                                    }`}
                                    aria-live="polite"
                                >
                                    <span className="pw-check-dot" aria-hidden="true">
                                        {passwordsMatch && (
                                            <svg viewBox="0 0 12 12" fill="none">
                                                <path d="M2.5 6.2 4.9 8.6 9.5 3.6" />
                                            </svg>
                                        )}
                                        {hasConfirm && !passwordsMatch && (
                                            <svg viewBox="0 0 12 12" fill="none">
                                                <path d="M3.5 3.5 8.5 8.5M8.5 3.5 3.5 8.5" />
                                            </svg>
                                        )}
                                    </span>
                                    <span>
                                        {hasConfirm && !passwordsMatch
                                            ? 'Passwords do not match'
                                            : 'Passwords match'}
                                    </span>
                                </div>
                            </label>

                            {error && (
                                <p className="form-error" role="alert">
                                    {error}
                                </p>
                            )}

                            <button type="submit" className="btn btn-primary btn-block btn-lg" disabled={submitting}>
                                {submitting ? 'Resetting…' : 'Reset password'}
                            </button>
                        </form>
                    )}

                    {!doneMessage && (
                        <p className="auth-footnote">
                            Remembered your password? <Link to="/login">Back to Sign in</Link>
                        </p>
                    )}
                </main>
            </div>
            {strengthConfirm && (
                <ConfirmDialog
                    tone={strengthConfirm.tone}
                    title={strengthConfirm.title}
                    description={strengthConfirm.description}
                    confirmLabel={strengthConfirm.confirmLabel}
                    cancelLabel="Cancel"
                    loading={submitting}
                    onCancel={() => setStrengthConfirm(null)}
                    onConfirm={submitReset}
                />
            )}
        </div>
    );
}
