import { useEffect, useRef } from 'react';
import InfoTip from './InfoTip.jsx';

const SKIP_AUTO_SPAN = [
    'modal-receive-wide',
    'modal-confirm',
    'modal-message',
    'modal-activity',
    'modal-detail-wide',
    'modal-receipt',
    'modal-sample-data',
    'modal-system-settings',
    'modal-gcash-wide',
];

let measureCtx = null;
function measureTextPx(text, font) {
    if (!text) return 0;
    if (!measureCtx && typeof document !== 'undefined') {
        const canvas = document.createElement('canvas');
        measureCtx = canvas.getContext('2d');
    }
    if (!measureCtx) return text.length * 8;
    measureCtx.font = font || '14px Inter, "Segoe UI", sans-serif';
    return measureCtx.measureText(String(text)).width;
}

export const MODAL_INFO_ICON = (
    <span className="modal-title-icon" aria-hidden="true">
        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
            <circle cx="12" cy="12" r="9" />
            <path d="M12 11v5M12 8h.01" />
        </svg>
    </span>
);

export default function Modal({ title, description, titleTip, titleIcon, ariaLabel, onClose, children, footer, wide = false, bare = false, noClose = true, className = '', loading = false }) {
    const modalRef = useRef(null);

    useEffect(() => {
        const onKey = (event) => {
            if (event.key === 'Escape') {
                onClose?.();
            }
        };

        document.addEventListener('keydown', onKey);
        document.body.style.overflow = 'hidden';

        return () => {
            document.removeEventListener('keydown', onKey);
            document.body.style.overflow = '';
        };
    }, [onClose]);

    // Global dashboard form modal auto-span: stretches a .field across Columns 1 & 2
    // ONLY when its actual text, placeholder, or dropdown option exceeds 1 column width
    // (preserving Column 3 VIP space and keeping short fields compact at 1 column).
    useEffect(() => {
        const modalEl = modalRef.current;
        if (!modalEl || !document.querySelector('.app-shell')) return;
        if (SKIP_AUTO_SPAN.some((cls) => modalEl.classList.contains(cls))) return;

        const formEl = modalEl.querySelector('.form');
        if (!formEl || formEl.querySelector('.receive-modal-grid')) return;

        const syncSpans = () => {
            const fields = formEl.querySelectorAll('.field');
            fields.forEach((field) => {
                if (field.querySelector('textarea, input[type="checkbox"], .table-shell')) {
                    field.classList.add('field-span-2');
                    return;
                }

                let maxTextWidth = 0;
                let threshold = 215;

                const select = field.querySelector('select');
                if (select) {
                    threshold = 205; // leaves room for dropdown chevron + padding
                    const font = getComputedStyle(select).font;
                    const opts = Array.from(select.options || []);
                    opts.forEach((opt) => {
                        const txt = (opt.textContent || '').trim();
                        if (txt) maxTextWidth = Math.max(maxTextWidth, measureTextPx(txt, font));
                    });
                }

                const input = field.querySelector('input:not([type="checkbox"]):not([type="radio"]):not([type="hidden"])');
                if (input) {
                    const font = getComputedStyle(input).font;
                    const ph = (input.getAttribute('placeholder') || '').trim();
                    const val = (input.value || '').trim();
                    if (ph) maxTextWidth = Math.max(maxTextWidth, measureTextPx(ph, font));
                    if (val) maxTextWidth = Math.max(maxTextWidth, measureTextPx(val, font));
                }

                const ro = field.querySelector('.readonly-field, .readonly-value');
                if (ro) {
                    const font = getComputedStyle(ro).font;
                    const txt = (ro.textContent || '').trim();
                    if (txt) maxTextWidth = Math.max(maxTextWidth, measureTextPx(txt, font));
                }

                field.classList.toggle('field-span-2', maxTextWidth > threshold);
            });
        };

        syncSpans();
        const observer = new MutationObserver(syncSpans);
        observer.observe(formEl, { childList: true, subtree: true, attributes: true, attributeFilter: ['placeholder'] });
        formEl.addEventListener('input', syncSpans);
        formEl.addEventListener('change', syncSpans);

        return () => {
            observer.disconnect();
            formEl.removeEventListener('input', syncSpans);
            formEl.removeEventListener('change', syncSpans);
        };
    }, [children]);

    return (
        <div
            className="modal-overlay"
            onMouseDown={(event) => {
                if (event.target === event.currentTarget) {
                    onClose?.();
                }
            }}
        >
            <div ref={modalRef} className={`modal${wide ? ' modal-wide' : ''}${bare ? ' modal-bare' : ''}${className ? ` ${className}` : ''}`} role="dialog" aria-modal="true" aria-label={ariaLabel ?? title}>
                {bare ? (
                    !noClose && (
                        <button type="button" className="icon-btn modal-bare-close" onClick={onClose} aria-label="Close">
                            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round">
                                <path d="M6 6l12 12M18 6L6 18" />
                            </svg>
                        </button>
                    )
                ) : (
                    <header className="modal-head">
                        <div className="modal-head-text">
                            <h3>
                                {titleIcon}
                                {title}
                                {titleTip && <InfoTip text={titleTip} />}
                            </h3>
                            {description && <p className="modal-desc">{description}</p>}
                        </div>
                        {!noClose && (
                            <button type="button" className="icon-btn" onClick={onClose} aria-label="Close">
                                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round">
                                    <path d="M6 6l12 12M18 6L6 18" />
                                </svg>
                            </button>
                        )}
                    </header>
                )}
                <div className="modal-body">{children}</div>
                {footer && <footer className="modal-foot">{footer}</footer>}
                <div className={`modal-loadbar${loading ? ' is-active' : ''}`} aria-hidden="true" />
            </div>
        </div>
    );
}
