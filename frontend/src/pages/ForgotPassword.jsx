import { useRef, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import MessageDialog from '../components/MessageDialog.jsx';
import ThemeToggle from '../components/ThemeToggle.jsx';
import { post, validationMessages } from '../lib/api.js';

export default function ForgotPassword() {
    const navigate = useNavigate();
    const [email, setEmail] = useState('');
    const [submitting, setSubmitting] = useState(false);
    const [notice, setNotice] = useState(null);
    const emailInputRef = useRef(null);
    const noticeOpenRef = useRef(false);

    const MAX_EMAIL_CHARS = 30;
    const EMOJI_REGEX = /\p{Extended_Pictographic}|\uFE0F|\u200D/u;
    const EMOJI_STRIP_REGEX = /\p{Extended_Pictographic}|\uFE0F|\u200D/gu;

    function openNotice(payload) {
        noticeOpenRef.current = true;
        setNotice(payload);
    }

    function showEmojiNotice() {
        openNotice({
            tone: 'info',
            title: 'Emojis are not allowed',
            description: 'Email address cannot contain emojis. Please use standard letters, numbers, and symbols only.',
            refocus: true,
        });
    }

    function handleEmojiGuard(text) {
        if (typeof text === 'string' && EMOJI_REGEX.test(text)) {
            showEmojiNotice();
            return true;
        }
        return false;
    }

    function isInvalidGmail(value) {
        const trimmed = value.trim();
        return trimmed.length > 0 && !/^[^@\s]+@gmail\.com$/i.test(trimmed);
    }

    function handleEmailChange(rawValue) {
        if (EMOJI_REGEX.test(rawValue)) {
            setEmail(rawValue.replace(EMOJI_STRIP_REGEX, '').slice(0, MAX_EMAIL_CHARS));
            showEmojiNotice();
            return;
        }
        if ((rawValue.match(/@/g) || []).length > 1) {
            const firstAt = rawValue.indexOf('@');
            const cleaned = (rawValue.slice(0, firstAt + 1) + rawValue.slice(firstAt + 1).replace(/@/g, '')).slice(0, MAX_EMAIL_CHARS);
            setEmail(cleaned);
            openNotice({
                tone: 'info',
                title: 'Invalid email format',
                description: 'Only one "@" symbol is allowed. Please enter a valid @gmail.com email address.',
                refocus: true,
            });
            return;
        }
        if (rawValue.length > MAX_EMAIL_CHARS) {
            setEmail(rawValue.slice(0, MAX_EMAIL_CHARS));
            openNotice({
                tone: 'warning',
                title: 'Character limit reached',
                description: `Email address cannot exceed ${MAX_EMAIL_CHARS} characters. Only the first ${MAX_EMAIL_CHARS} characters were kept.`,
                refocus: true,
            });
            return;
        }
        setEmail(rawValue);
    }

    function handleEmailBlur() {
        if (noticeOpenRef.current) return;
        if (isInvalidGmail(email)) {
            openNotice({
                tone: 'info',
                title: 'Gmail address required',
                description: 'Only @gmail.com email addresses are accepted. Please enter a valid @gmail.com email address.',
                refocus: true,
                select: true,
            });
        }
    }

    function closeNotice() {
        const shouldRefocus = Boolean(notice?.refocus);
        const shouldSelect = Boolean(notice?.select);
        const redirectTo = notice?.redirectTo ?? null;
        noticeOpenRef.current = false;
        setNotice(null);
        if (redirectTo) {
            navigate(redirectTo);
            return;
        }
        if (shouldRefocus) {
            window.setTimeout(() => {
                emailInputRef.current?.focus();
                if (shouldSelect) {
                    emailInputRef.current?.select();
                }
            }, 0);
        }
    }

    async function handleSubmit(event) {
        event.preventDefault();

        if (!email.trim()) {
            openNotice({
                tone: 'info',
                title: 'Email address required',
                description: 'Please enter your registered @gmail.com email address.',
                refocus: true,
            });
            return;
        }

        if (isInvalidGmail(email)) {
            openNotice({
                tone: 'info',
                title: 'Gmail address required',
                description: 'Only @gmail.com email addresses are accepted. Please enter a valid @gmail.com email address.',
                refocus: true,
                select: true,
            });
            return;
        }

        setSubmitting(true);

        try {
            const response = await post('/api/auth/forgot-password', {
                email: email.trim(),
            });
            openNotice({
                tone: 'success',
                title: 'Reset link sent',
                description: response?.email_sent
                    ? 'A password reset link has been sent to your email, please check your inbox or spam folder.'
                    : (response?.message || 'A password reset link has been generated for your account.'),
                closeLabel: response?.reset_url ? 'Continue to Reset Password' : 'OK',
                redirectTo: response?.reset_url ?? null,
            });
        } catch (err) {
            if (err.status === 404) {
                openNotice({
                    tone: 'warning',
                    title: 'Account not found',
                    description: err.message || 'No account found with that email address. Please check the email and try again.',
                    refocus: true,
                    select: true,
                });
            } else if (err.status === 403) {
                openNotice({
                    tone: 'warning',
                    title: 'Account inactive',
                    description: err.message || 'This account is inactive. Please contact an administrator.',
                    refocus: true,
                });
            } else if (err.status === 429) {
                openNotice({
                    tone: 'warning',
                    title: 'Too many requests',
                    description: 'Too many password reset requests. Please wait a moment before trying again.',
                    refocus: true,
                });
            } else {
                openNotice({
                    tone: 'warning',
                    title: 'Unable to process request',
                    description: validationMessages(err)[0] ?? err.message ?? 'Unable to process request right now.',
                    refocus: true,
                });
            }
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

                    <form onSubmit={handleSubmit} className="form" noValidate>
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
                                    onBeforeInput={(e) => handleEmojiGuard(e.data)}
                                    onPaste={(e) => handleEmojiGuard(e.clipboardData?.getData('text/plain') ?? '')}
                                    onChange={(e) => handleEmailChange(e.target.value)}
                                    onBlur={handleEmailBlur}
                                    placeholder="e.g. testadmin@gmail.com"
                                />
                            </div>
                        </label>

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
                    closeLabel={notice.closeLabel ?? 'OK'}
                    onClose={closeNotice}
                />
            )}
        </div>
    );
}
