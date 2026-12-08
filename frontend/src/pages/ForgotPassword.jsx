import { useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import MessageDialog from '../components/MessageDialog.jsx';
import ThemeToggle from '../components/ThemeToggle.jsx';
import { post, validationMessages } from '../lib/api.js';

export default function ForgotPassword() {
    const [email, setEmail] = useState('');
    const [submitting, setSubmitting] = useState(false);
    const [error, setError] = useState(null);
    const [result, setResult] = useState(null);
    const [notice, setNotice] = useState(null);
    const emailInputRef = useRef(null);

    const MAX_EMAIL_CHARS = 30;

    function handleEmailChange(rawValue) {
        if (rawValue.length > MAX_EMAIL_CHARS) {
            setEmail(rawValue.slice(0, MAX_EMAIL_CHARS));
            setNotice({
                tone: 'warning',
                title: 'Character limit reached',
                description: `Email address cannot exceed ${MAX_EMAIL_CHARS} characters. Only the first ${MAX_EMAIL_CHARS} characters were kept.`,
            });
            return;
        }
        setEmail(rawValue);
    }

    function closeNotice() {
        setNotice(null);
        window.setTimeout(() => emailInputRef.current?.focus(), 0);
    }

    async function handleSubmit(event) {
        event.preventDefault();
        setError(null);
        setResult(null);
        setSubmitting(true);

        try {
            const response = await post('/api/auth/forgot-password', {
                email: email.trim(),
            });
            setResult(response);
        } catch (err) {
            setError(validationMessages(err)[0] ?? err.message ?? 'Unable to process request right now.');
        } finally {
            setSubmitting(false);
        }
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
                        <h2>Recover your access.</h2>
                        <p>
                            Request a time-limited reset token using your registered email address.
                        </p>
                    </div>

                    <ul className="auth-points">
                        <li>Reset tokens expire automatically after 30 minutes</li>
                        <li>Tokens are stored hashed and cleared immediately after use</li>
                        <li>Only the account owner can set the new password from the reset link</li>
                    </ul>
                </aside>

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
                        <h1>Forgot password</h1>
                        <p>Enter your registered email address to generate a password reset link.</p>
                    </header>

                    <form onSubmit={handleSubmit} className="form">
                        <label className="field">
                            <span className="field-label">Email address</span>
                            <div className="input-prefix-wrap has-icon">
                                <span className="input-prefix input-prefix-icon" aria-hidden="true">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                                        <rect x="2" y="4" width="20" height="16" rx="2" />
                                        <path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7" />
                                    </svg>
                                </span>
                                <input
                                    ref={emailInputRef}
                                    type="email"
                                    required
                                    autoFocus
                                    autoComplete="email"
                                    value={email}
                                    onChange={(e) => handleEmailChange(e.target.value)}
                                    placeholder="e.g. testadmin@gmail.com"
                                />
                            </div>
                        </label>

                        {error && (
                            <p className="form-error" role="alert">
                                {error}
                            </p>
                        )}

                        {result && (
                            <div className="alert alert-success" role="status">
                                <div>
                                    <p style={{ margin: 0 }}>
                                        {result.email_sent
                                            ? 'A password reset link has been sent to your email, please check your inbox or spam folder.'
                                            : result.message}
                                    </p>
                                    {result.reset_url && (
                                        <p style={{ margin: '8px 0 0' }}>
                                            <Link to={result.reset_url} className="btn btn-primary btn-sm">
                                                Continue to Reset Password
                                            </Link>
                                        </p>
                                    )}
                                </div>
                            </div>
                        )}

                        <button type="submit" className="btn btn-primary btn-block btn-lg" disabled={submitting}>
                            {submitting ? 'Generating link…' : 'Send reset link'}
                        </button>
                    </form>

                    <p className="auth-footnote">
                        Remembered your password? <Link to="/login">Back to Sign in</Link>
                    </p>
                </main>
            </div>
            {notice && (
                <MessageDialog
                    tone={notice.tone}
                    title={notice.title}
                    description={notice.description}
                    closeLabel="OK"
                    onClose={closeNotice}
                />
            )}
        </div>
    );
}
