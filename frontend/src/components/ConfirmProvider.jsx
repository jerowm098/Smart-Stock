import { createContext, useCallback, useContext, useLayoutEffect, useMemo, useRef, useState } from 'react';
import ConfirmDialog from './ConfirmDialog.jsx';

/**
 * App-wide confirmation helper so every create / edit / refund / delete style
 * action asks "Are you sure?" before it runs, using the shared ConfirmDialog.
 *
 *   const { confirmBefore, askConfirm } = useConfirm();
 *
 *   // Form submit: confirm first, then run the original handler.
 *   <form onSubmit={confirmBefore({ title: 'Add product?', confirmLabel: 'Add' }, handleAdd)}>
 *
 *   // Button / custom flow:
 *   askConfirm({ tone: 'warning', title: 'Run backup?' }, () => runBackup());
 */

const ConfirmContext = createContext(null);
const ConfirmBusyContext = createContext(false);

const SILENT_EVENT = { preventDefault() {}, stopPropagation() {} };

function deriveLoadingLabel(confirmLabel) {
    const label = String(confirmLabel ?? '').trim();
    const lower = label.toLowerCase();
    if (lower.startsWith('save')) return 'Saving…';
    if (lower.startsWith('add')) return 'Adding…';
    if (lower.startsWith('create')) return 'Creating…';
    if (lower.startsWith('receive')) return 'Receiving…';
    if (lower.startsWith('apply')) return 'Applying…';
    if (lower.startsWith('refund')) return 'Refunding…';
    if (lower.startsWith('delete') || lower.startsWith('remove')) return 'Deleting…';
    return 'Processing…';
}

export function ConfirmProvider({ children }) {
    const [pending, setPending] = useState(null);
    const [busy, setBusy] = useState(false);
    const busyRef = useRef(false);

    useLayoutEffect(() => {
        if (typeof document === 'undefined') return undefined;
        const overlays = Array.from(document.querySelectorAll('.modal-overlay'));
        const confirmLayer = document.querySelector('.confirm-provider-layer');
        const hasUnderlying = Boolean(
            pending && overlays.some((el) => !confirmLayer?.contains(el)),
        );
        document.body.classList.toggle('confirm-over-modal', hasUnderlying);
        return () => {
            document.body.classList.remove('confirm-over-modal');
        };
    }, [pending]);

    const askConfirm = useCallback((config, handler) => {
        setPending({ config: config ?? {}, handler });
    }, []);

    const confirmBefore = useCallback((config, handler, validate) => (event) => {
        event?.preventDefault?.();
        const form = event?.currentTarget;
        if (form instanceof HTMLFormElement && !form.noValidate && !form.checkValidity()) {
            form.reportValidity();
            return;
        }
        if (typeof validate === 'function' && validate(event) === false) {
            return;
        }
        const resolved = typeof config === 'function' ? config() : config;
        setPending({ config: resolved ?? {}, handler });
    }, []);

    const close = useCallback(() => {
        if (busyRef.current) return;
        setPending(null);
    }, []);

    const run = useCallback(async () => {
        if (!pending || busyRef.current) return;
        busyRef.current = true;
        setBusy(true);
        try {
            await pending.handler?.(SILENT_EVENT);
        } finally {
            busyRef.current = false;
            setBusy(false);
            setPending(null);
        }
    }, [pending]);

    const value = useMemo(() => ({ askConfirm, confirmBefore }), [askConfirm, confirmBefore]);
    const cfg = pending?.config ?? {};

    return (
        <ConfirmContext.Provider value={value}>
            <ConfirmBusyContext.Provider value={busy}>
                {children}
                {pending && (
                    <div className="confirm-provider-layer">
                        <ConfirmDialog
                            tone={cfg.tone ?? 'info'}
                            title={cfg.title ?? 'Are you sure?'}
                            description={cfg.description}
                            confirmLabel={cfg.confirmLabel ?? 'Confirm'}
                            cancelLabel={cfg.cancelLabel ?? 'Cancel'}
                            loadingLabel={cfg.loadingLabel ?? deriveLoadingLabel(cfg.confirmLabel)}
                            loading={busy}
                            onConfirm={run}
                            onCancel={close}
                        />
                    </div>
                )}
            </ConfirmBusyContext.Provider>
        </ConfirmContext.Provider>
    );
}

export function useConfirmBusy() {
    return useContext(ConfirmBusyContext);
}

export function useConfirm() {
    const ctx = useContext(ConfirmContext);
    if (!ctx) {
        throw new Error('useConfirm must be used inside <ConfirmProvider>.');
    }
    return ctx;
}
