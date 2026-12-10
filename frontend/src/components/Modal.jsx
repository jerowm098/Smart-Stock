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
    'modal-backup-unified',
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

    // Global dashboard form modal proportional sizing (25 / 50 / 75 / 100 scale
    // based on Receive New Stock's 860px reference) + automatic .field-span-2:
    // - Computes effective content weight to assign data-form-tier="25|50|75|100"
    //   so small forms stay compact & fitted (zero excess whitespace) while
    //   larger forms scale up proportionally without wrapping or clipping.
    // - On multi-column tiers (50/75/100), measures label/placeholder/value/option
    //   widths via Canvas and spans fields across 2 columns whenever needed.
    useEffect(() => {
        const modalEl = modalRef.current;
        if (!modalEl || !document.querySelector('.app-shell')) return;
        if (SKIP_AUTO_SPAN.some((cls) => modalEl.classList.contains(cls))) return;

        const formEl = modalEl.querySelector('.form');
        if (!formEl || formEl.querySelector('.receive-modal-grid')) return;

        const syncLayout = () => {
            const fields = Array.from(formEl.querySelectorAll('.field'));

            // Compute effective content weight from visible fields + tall blocks
            let weight = fields.length;
            fields.forEach((field) => {
                if (field.querySelector('textarea')) weight += 1;
                if (field.querySelector('.choice-list, .cat-desc-list, .cat-desc-card, .table-shell')) weight += 2;
            });
            const extraCards = formEl.querySelectorAll(':scope > .supplier-contact-card, :scope > .choice-list, :scope > .dev-switch-row');
            weight += extraCards.length;

            let tier = '25';
            if (weight >= 11) {
                tier = '100';
            } else if (weight >= 7) {
                tier = '75';
            } else if (weight >= 4) {
                tier = '50';
            }
            modalEl.dataset.formTier = tier;

            // Single-column tier (25) already gives every field full modal width (~400px)
            if (tier === '25') {
                fields.forEach((field) => field.classList.remove('field-span-2'));
                return;
            }

            // Threshold per column width:
            // tier 50 (480px -> ~212px/col), tier 75 (620px -> ~282px/col), tier 100 (860px -> ~261px/col)
            const inputThreshold = tier === '75' ? 240 : tier === '100' ? 215 : 175;
            const selectThreshold = tier === '75' ? 225 : tier === '100' ? 200 : 160;
            const labelThreshold = tier === '75' ? 250 : tier === '100' ? 225 : 185;

            fields.forEach((field, index) => {
                // First field (Product / Supplier / Category / User name, etc.) always spans full row
                // so modals keep a balanced square proportion instead of a flat horizontal strip.
                if (index === 0) {
                    field.classList.add('field-span-2');
                    return;
                }

                if (field.querySelector('textarea, input[type="checkbox"], .choice-list, .cat-desc-list, .cat-desc-card, .table-shell')) {
                    field.classList.add('field-span-2');
                    return;
                }

                let shouldSpan = false;

                const labelEl = field.querySelector(':scope > span:first-child:not(.sr-only), :scope > label:first-child');
                if (labelEl) {
                    const txt = (labelEl.textContent || '').trim();
                    if (txt && measureTextPx(txt, getComputedStyle(labelEl).font) > labelThreshold) {
                        shouldSpan = true;
                    }
                }

                const select = field.querySelector('select');
                if (!shouldSpan && select) {
                    const font = getComputedStyle(select).font;
                    const opts = Array.from(select.options || []);
                    for (const opt of opts) {
                        const txt = (opt.textContent || '').trim();
                        if (txt && measureTextPx(txt, font) > selectThreshold) {
                            shouldSpan = true;
                            break;
                        }
                    }
                }

                const input = field.querySelector('input:not([type="checkbox"]):not([type="radio"]):not([type="hidden"])');
                if (!shouldSpan && input) {
                    const font = getComputedStyle(input).font;
                    const ph = (input.getAttribute('placeholder') || '').trim();
                    const val = (input.value || '').trim();
                    const maxW = Math.max(
                        ph ? measureTextPx(ph, font) : 0,
                        val ? measureTextPx(val, font) : 0,
                    );
                    if (maxW > inputThreshold) {
                        shouldSpan = true;
                    }
                }

                const ro = field.querySelector('.readonly-field, .readonly-value');
                if (!shouldSpan && ro) {
                    const txt = (ro.textContent || '').trim();
                    if (txt && measureTextPx(txt, getComputedStyle(ro).font) > inputThreshold) {
                        shouldSpan = true;
                    }
                }

                field.classList.toggle('field-span-2', shouldSpan);
            });

            // On 2-column tiers (50 / 75), prevent an awkward half-empty bottom row:
            // if the final run of single-column fields has an odd count, expand the last field full-width.
            if ((tier === '50' || tier === '75') && fields.length > 1) {
                let trailingSingles = 0;
                for (let i = fields.length - 1; i >= 0; i -= 1) {
                    if (fields[i].classList.contains('field-span-2')) {
                        break;
                    }
                    trailingSingles += 1;
                }
                if (trailingSingles % 2 === 1) {
                    fields[fields.length - 1].classList.add('field-span-2');
                }
            }
        };

        syncLayout();
        const observer = new MutationObserver(syncLayout);
        observer.observe(formEl, { childList: true, subtree: true, attributes: true, attributeFilter: ['placeholder'] });
        formEl.addEventListener('input', syncLayout);
        formEl.addEventListener('change', syncLayout);

        return () => {
            observer.disconnect();
            formEl.removeEventListener('input', syncLayout);
            formEl.removeEventListener('change', syncLayout);
            delete modalEl.dataset.formTier;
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
