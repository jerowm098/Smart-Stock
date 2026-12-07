import { useEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import Modal from './Modal.jsx';
import InfoTip from './InfoTip.jsx';
import ConfirmDialog from './ConfirmDialog.jsx';
import MessageDialog from './MessageDialog.jsx';
import { get, post, put, validationMessages } from '../lib/api.js';
import { useAuth } from '../auth/AuthContext.jsx';
import { setDevMode, useDevMode } from '../lib/devMode.js';
import { evaluatePassword } from '../lib/passwordStrength.js';

const sanitizeName = (value) => value.replace(/[^A-Za-zÑñ ]/g, '');

const SYSTEM_DATA_PAGES = [
    { key: 'products', label: 'Stock Inventory & Products' },
    { key: 'categories', label: 'Categories' },
    { key: 'suppliers', label: 'Suppliers' },
    { key: 'transactions', label: 'Transactions' },
    { key: 'order_suggestions', label: 'Order Suggestions' },
    { key: 'users', label: 'Users' },
    { key: 'backups', label: 'Backups' },
    { key: 'audit_logs', label: 'Audit Logs' },
];

const ALL_DATA_PAGE_KEYS = SYSTEM_DATA_PAGES.map((p) => p.key);

const DATASET_SOURCES = [
    {
        key: 'catalog',
        label: 'Latest_Included_Not_Moving_Priced.xlsx',
        description: '269 hardware products (name, size, unit, price, stock quantity, native SKU, dataset code), 13 categories, and 1 default supplier.',
        details: [
            { label: 'Products', value: '269 hardware items (name, size, unit, price, quantity, native SKU, dataset code)' },
            { label: 'Categories', value: '13 hardware and paint categories' },
            { label: 'Supplier', value: '1 default hardware supply partner' },
        ],
    },
    {
        key: 'transactions',
        label: 'Paint_and_Hardware_Materials_Transcription-v8.xlsx',
        description: '323 sales receipts (681 line items over the last 33 days) and auto-computed Order Suggestions.',
        details: [
            { label: 'Transactions', value: '323 sales receipts (681 line items, last 33 days)' },
            { label: 'Order Suggestions', value: 'Auto-computed from 30-day sales history and current stock' },
        ],
    },
];

const ALL_DATASET_SOURCE_KEYS = DATASET_SOURCES.map((s) => s.key);

function DatasetChecklist({ selected, onChange, disabled, label }) {
    const selectAllRef = useRef(null);
    const allSelected = selected.length === DATASET_SOURCES.length;
    const someSelected = selected.length > 0 && !allSelected;

    useEffect(() => {
        if (selectAllRef.current) {
            selectAllRef.current.indeterminate = someSelected;
        }
    }, [someSelected]);

    function toggleAll() {
        onChange(allSelected ? [] : [...ALL_DATASET_SOURCE_KEYS]);
    }

    function toggleOne(key) {
        onChange(
            selected.includes(key)
                ? selected.filter((k) => k !== key)
                : [...selected, key],
        );
    }

    return (
        <div className="field">
            {label && <span className="field-label">{label}</span>}
            <div className="sample-select-toolbar">
                <label className="sample-select-all">
                    <input
                        ref={selectAllRef}
                        type="checkbox"
                        className="sample-checkbox"
                        checked={allSelected}
                        disabled={disabled}
                        onChange={toggleAll}
                    />
                    <span>Select all ({DATASET_SOURCES.length})</span>
                </label>
                <span className="muted sample-select-count">
                    {selected.length} of {DATASET_SOURCES.length} selected
                </span>
            </div>

            <div className="table-shell sample-preview-shell">
                <div className="table-wrap">
                    <table className="table sample-preview-table settings-page-checklist">
                        <tbody>
                            {DATASET_SOURCES.map((src) => {
                                const checked = selected.includes(src.key);
                                return (
                                    <tr
                                        key={src.key}
                                        className={`row-clickable${checked ? ' is-selected' : ''}`}
                                        onClick={() => {
                                            if (!disabled) toggleOne(src.key);
                                        }}
                                    >
                                        <td
                                            className="sample-check-col"
                                            onClick={(e) => e.stopPropagation()}
                                        >
                                            <input
                                                type="checkbox"
                                                className="sample-checkbox"
                                                checked={checked}
                                                disabled={disabled}
                                                aria-label={`Select ${src.label}`}
                                                onChange={() => toggleOne(src.key)}
                                            />
                                        </td>
                                        <td>
                                            <div style={{ display: 'flex', flexDirection: 'column', gap: '3px', padding: '2px 0' }}>
                                                <strong>{src.label}</strong>
                                                <span className="muted" style={{ fontSize: '0.82rem', lineHeight: 1.4 }}>
                                                    {src.description}
                                                </span>
                                            </div>
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    );
}

function PageChecklist({ selected, onChange, disabled, label }) {
    const selectAllRef = useRef(null);
    const allSelected = selected.length === SYSTEM_DATA_PAGES.length;
    const someSelected = selected.length > 0 && !allSelected;

    useEffect(() => {
        if (selectAllRef.current) {
            selectAllRef.current.indeterminate = someSelected;
        }
    }, [someSelected]);

    function toggleAll() {
        onChange(allSelected ? [] : [...ALL_DATA_PAGE_KEYS]);
    }

    function toggleOne(key) {
        onChange(
            selected.includes(key)
                ? selected.filter((k) => k !== key)
                : [...selected, key],
        );
    }

    return (
        <div className="field">
            {label && <span className="field-label">{label}</span>}
            <div className="sample-select-toolbar">
                <label className="sample-select-all">
                    <input
                        ref={selectAllRef}
                        type="checkbox"
                        className="sample-checkbox"
                        checked={allSelected}
                        disabled={disabled}
                        onChange={toggleAll}
                    />
                    <span>Select all ({SYSTEM_DATA_PAGES.length})</span>
                </label>
                <span className="muted sample-select-count">
                    {selected.length} of {SYSTEM_DATA_PAGES.length} selected
                </span>
            </div>

            <div className="table-shell sample-preview-shell">
                <div className="table-wrap">
                    <table className="table sample-preview-table settings-page-checklist">
                        <tbody>
                            {SYSTEM_DATA_PAGES.map((pageItem) => {
                                const checked = selected.includes(pageItem.key);
                                return (
                                    <tr
                                        key={pageItem.key}
                                        className={`row-clickable${checked ? ' is-selected' : ''}`}
                                        onClick={() => {
                                            if (!disabled) toggleOne(pageItem.key);
                                        }}
                                    >
                                        <td
                                            className="sample-check-col"
                                            onClick={(e) => e.stopPropagation()}
                                        >
                                            <input
                                                type="checkbox"
                                                className="sample-checkbox"
                                                checked={checked}
                                                disabled={disabled}
                                                aria-label={`Select ${pageItem.label}`}
                                                onChange={() => toggleOne(pageItem.key)}
                                            />
                                        </td>
                                        <td>{pageItem.label}</td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    );
}

/**
 * Unified System Settings modal (vertical-tab / split-pane settings dialog).
 *
 * Left navigation rail with a vertical separator line switches between:
 *  - Account: edit the currently signed-in user's details & password
 *  - Clear All Data (Admin only): password-confirmed overall system data reset
 *
 * Portaled to <body> so the overlay escapes the topbar's stacking context.
 */
export default function SystemDialog({ onClose, onSaved, onCleared, onDevModeChanged }) {
    const { user, refresh } = useAuth();
    const isAdmin = user?.role === 'admin';

    const [activeTab, setActiveTab] = useState('account');
    const [accountSubTab, setAccountSubTab] = useState('admin'); // 'admin' | 'cashier'

    // Account tab state (Admin Default / signed-in user)
    const [form, setForm] = useState({
        name: user?.name ?? '',
        username: user?.username ?? '',
        email: user?.email ?? '',
        password: '',
        password_confirmation: '',
    });
    // Default Cashier account state (Admin-only inner tab)
    const [cashierForm, setCashierForm] = useState({
        name: '',
        username: '',
        email: '',
        password: '',
        password_confirmation: '',
    });
    const [cashierLoaded, setCashierLoaded] = useState(!isAdmin);
    const [cashierExists, setCashierExists] = useState(false);

    const [saving, setSaving] = useState(false);
    const [accountError, setAccountError] = useState(null);
    const [showPassword, setShowPassword] = useState(false);
    const [showConfirm, setShowConfirm] = useState(false);
    const [strengthConfirm, setStrengthConfirm] = useState(null);

    useEffect(() => {
        if (!isAdmin) return undefined;
        let cancelled = false;
        get('/api/account/default-cashier')
            .then((res) => {
                if (cancelled) return;
                const c = res?.cashier ?? null;
                setCashierExists(Boolean(c));
                if (c) {
                    setCashierForm({
                        name: c.name ?? '',
                        username: c.username ?? '',
                        email: c.email ?? '',
                        password: '',
                        password_confirmation: '',
                    });
                }
            })
            .catch(() => {})
            .finally(() => {
                if (!cancelled) setCashierLoaded(true);
            });
        return () => {
            cancelled = true;
        };
    }, [isAdmin]);

    // Clear All Data tab state (2-step wizard: 1 = verify password, 2 = select pages)
    const [clearStep, setClearStep] = useState(1);
    const [clearPages, setClearPages] = useState([...ALL_DATA_PAGE_KEYS]);
    const [clearPassword, setClearPassword] = useState('');
    const [showClearPassword, setShowClearPassword] = useState(false);
    const [clearVerifying, setClearVerifying] = useState(false);
    const [clearing, setClearing] = useState(false);
    const [clearError, setClearError] = useState(null);
    const [clearEmptyNotice, setClearEmptyNotice] = useState(null);

    // Restore Backup tab state (password-first wizard)
    const [restoreStep, setRestoreStep] = useState(1);
    const [restoreFile, setRestoreFile] = useState(null);
    const [restorePassword, setRestorePassword] = useState('');
    const [showRestorePassword, setShowRestorePassword] = useState(false);
    const [restoreVerifying, setRestoreVerifying] = useState(false);
    const [restoring, setRestoring] = useState(false);
    const [restoreError, setRestoreError] = useState(null);
    const [restoreConfirm, setRestoreConfirm] = useState(false);

    // Import Dataset tab state (3-step wizard: 1 = verify password, 2 = select files, 3 = preview & confirm)
    const [datasetStep, setDatasetStep] = useState(1);
    const [datasetSources, setDatasetSources] = useState([...ALL_DATASET_SOURCE_KEYS]);
    const [datasetPassword, setDatasetPassword] = useState('');
    const [showDatasetPassword, setShowDatasetPassword] = useState(false);
    const [datasetVerifying, setDatasetVerifying] = useState(false);
    const [datasetImporting, setDatasetImporting] = useState(false);
    const [datasetError, setDatasetError] = useState(null);
    const [datasetConfirm, setDatasetConfirm] = useState(false);

    // Dev Mode tab state (password-first wizard)
    const devMode = useDevMode();
    const [devStep, setDevStep] = useState(1);
    const [devPassword, setDevPassword] = useState('');
    const [showDevPassword, setShowDevPassword] = useState(false);
    const [devVerifying, setDevVerifying] = useState(false);
    const [devError, setDevError] = useState(null);
    const [seedPages, setSeedPages] = useState([...ALL_DATA_PAGE_KEYS]);
    const [seedingAll, setSeedingAll] = useState(false);
    const [seedError, setSeedError] = useState(null);

    const busy = saving || clearing || clearVerifying || restoreVerifying || datasetVerifying || datasetImporting || devVerifying || seedingAll || restoring;

    useEffect(() => {
        if (activeTab !== 'clear-all') {
            setClearStep(1);
            setClearError(null);
        }
        if (activeTab !== 'restore') {
            setRestoreStep(1);
            setRestoreError(null);
        }
        if (activeTab !== 'import-dataset') {
            setDatasetStep(1);
            setDatasetError(null);
        }
        if (activeTab !== 'dev-mode') {
            setDevStep(1);
            setDevError(null);
            setSeedError(null);
        }
    }, [activeTab]);

    async function handleDatasetPasswordNext(event) {
        event.preventDefault();
        setDatasetError(null);

        if (!datasetPassword.trim()) {
            setDatasetError('Please enter your current password to confirm.');
            return;
        }

        setDatasetVerifying(true);
        try {
            await post('/api/system/dev-mode/verify', { password: datasetPassword });
            setDatasetStep(2);
        } catch (err) {
            setDatasetError(validationMessages(err)[0] ?? err.message ?? 'The password you entered is incorrect.');
        } finally {
            setDatasetVerifying(false);
        }
    }

    async function handleDatasetImportSubmit() {
        setDatasetError(null);

        if (datasetSources.length === 0) {
            setDatasetStep(2);
            setDatasetError('Please select at least one dataset file to import.');
            return;
        }

        if (!datasetPassword.trim()) {
            setDatasetStep(1);
            setDatasetError('Please enter your current password to confirm.');
            return;
        }

        setDatasetImporting(true);
        try {
            const response = await post('/api/system/import-dataset', {
                password: datasetPassword,
                sources: datasetSources,
            });
            onCleared?.(response?.message ?? 'Dataset imported successfully.');
        } catch (err) {
            setDatasetError(validationMessages(err)[0] ?? err.message ?? 'Could not import the dataset.');
        } finally {
            setDatasetImporting(false);
        }
    }

    async function handleRestorePasswordNext(event) {
        event.preventDefault();
        setRestoreError(null);

        if (!restorePassword.trim()) {
            setRestoreError('Please enter your current password to confirm.');
            return;
        }

        setRestoreVerifying(true);
        try {
            await post('/api/system/dev-mode/verify', { password: restorePassword });
            setRestoreStep(2);
        } catch (err) {
            setRestoreError(validationMessages(err)[0] ?? err.message ?? 'The password you entered is incorrect.');
        } finally {
            setRestoreVerifying(false);
        }
    }

    async function handleRestoreSubmit(event) {
        event.preventDefault();
        setRestoreError(null);

        if (!restoreFile) {
            setRestoreError('Please choose a backup file (.json) to restore.');
            return;
        }
        if (!restorePassword.trim()) {
            setRestoreStep(1);
            setRestoreError('Please enter your current password to confirm.');
            return;
        }

        setRestoring(true);
        try {
            const body = new FormData();
            body.append('backup', restoreFile);
            body.append('password', restorePassword);
            const response = await post('/api/system/restore-backup', body);
            onCleared?.(response?.message ?? 'Backup restored successfully.');
        } catch (err) {
            setRestoreError(validationMessages(err)[0] ?? err.message ?? 'Could not restore the backup.');
        } finally {
            setRestoring(false);
        }
    }

    async function handleDevPasswordNext(event) {
        event.preventDefault();
        setDevError(null);

        if (!devPassword.trim()) {
            setDevError('Please enter your current password to confirm.');
            return;
        }

        setDevVerifying(true);
        try {
            await post('/api/system/dev-mode/verify', { password: devPassword });
            if (!devMode) {
                setDevMode(true);
                onDevModeChanged?.('Dev Mode is ON. Sample data options are now visible.');
            }
            setDevStep(3);
        } catch (err) {
            setDevError(validationMessages(err)[0] ?? err.message ?? 'The password you entered is incorrect.');
        } finally {
            setDevVerifying(false);
        }
    }

    function handleDevToggle() {
        setDevError(null);
        setSeedError(null);
        if (devMode) {
            setDevMode(false);
            setDevStep(1);
            onDevModeChanged?.('Dev Mode is OFF. Sample data options are now hidden.');
            return;
        }
        // Turning ON goes to the password confirmation view first.
        setDevPassword('');
        setShowDevPassword(false);
        setDevStep(2);
    }

    const isCashierSubTab = isAdmin && accountSubTab === 'cashier';
    const currentForm = isCashierSubTab ? cashierForm : form;

    const setField = (key) => (event) => {
        const value = key === 'name' ? sanitizeName(event.target.value) : event.target.value;
        if (isCashierSubTab) {
            setCashierForm((current) => ({ ...current, [key]: value }));
        } else {
            setForm((current) => ({ ...current, [key]: value }));
        }
        setAccountError(null);
    };

    const passwordTouched = currentForm.password.length > 0 || currentForm.password_confirmation.length > 0;
    const {
        rules: passwordRules,
        score: strengthScore,
        meta: strengthMeta,
        warning: strengthWarning,
    } = evaluatePassword(currentForm.password);
    const hasConfirm = currentForm.password_confirmation.length > 0;
    const passwordsMatch = hasConfirm && currentForm.password === currentForm.password_confirmation;

    async function submitAccountUpdate() {
        setStrengthConfirm(null);
        setSaving(true);
        try {
            const payload = {
                name: currentForm.name,
                username: currentForm.username,
                email: currentForm.email,
            };
            if (passwordTouched) {
                payload.password = currentForm.password;
                payload.password_confirmation = currentForm.password_confirmation;
            }

            if (isCashierSubTab) {
                const response = await put('/api/account/default-cashier', payload);
                const updated = response?.cashier;
                if (updated) {
                    setCashierExists(true);
                    setCashierForm({
                        name: updated.name ?? '',
                        username: updated.username ?? '',
                        email: updated.email ?? '',
                        password: '',
                        password_confirmation: '',
                    });
                }
                onSaved?.(response?.message ?? 'Default cashier account updated successfully.');
            } else {
                const response = await put('/api/account', payload);
                await refresh();
                onSaved?.(response?.message ?? 'Account updated successfully.');
            }
        } catch (err) {
            setAccountError(validationMessages(err)[0] ?? err.message ?? 'Could not update the account.');
        } finally {
            setSaving(false);
        }
    }

    async function handleAccountSubmit(event) {
        event.preventDefault();
        setAccountError(null);

        if (isCashierSubTab && !cashierExists && !passwordTouched) {
            setAccountError('Please set a password to create the default cashier account.');
            return;
        }

        if (passwordTouched) {
            if (currentForm.password.length < 6) {
                setAccountError('The new password must be at least 6 characters.');
                return;
            }
            if (currentForm.password !== currentForm.password_confirmation) {
                setAccountError('The password confirmation does not match.');
                return;
            }
            if (strengthWarning) {
                setStrengthConfirm(strengthWarning);
                return;
            }
        }

        await submitAccountUpdate();
    }

    async function handleSeedAllSubmit() {
        setSeedError(null);
        if (seedPages.length === 0) {
            setSeedError('Please select at least one page to add sample data.');
            return;
        }

        setSeedingAll(true);
        try {
            const response = await post('/api/system/seed-all', { pages: seedPages });
            onCleared?.(response?.message ?? 'Sample data added successfully.');
        } catch (err) {
            setSeedError(validationMessages(err)[0] ?? err.message ?? 'Could not add sample data.');
        } finally {
            setSeedingAll(false);
        }
    }

    async function handleClearPasswordNext(event) {
        event.preventDefault();
        setClearError(null);

        if (!clearPassword.trim()) {
            setClearError('Please enter your current password to confirm.');
            return;
        }

        setClearVerifying(true);
        try {
            await post('/api/system/dev-mode/verify', { password: clearPassword });
            setClearStep(2);
        } catch (err) {
            setClearError(validationMessages(err)[0] ?? err.message ?? 'The password you entered is incorrect.');
        } finally {
            setClearVerifying(false);
        }
    }

    async function handleClearAllSubmit(event) {
        event.preventDefault();
        setClearError(null);

        if (clearPages.length === 0) {
            setClearError('Please select at least one page to clear.');
            return;
        }

        if (!clearPassword.trim()) {
            setClearStep(1);
            setClearError('Please enter your current password to confirm.');
            return;
        }

        setClearing(true);
        try {
            const response = await post('/api/system/clear-all', {
                password: clearPassword,
                pages: clearPages,
            });
            if (response?.nothing_to_clear) {
                setClearEmptyNotice({
                    title: 'No data to clear',
                    description: response?.message ?? 'There is no data to clear on the selected pages.',
                });
                return;
            }
            onCleared?.(response?.message ?? 'All system data has been cleared.');
        } catch (err) {
            setClearError(validationMessages(err)[0] ?? err.message ?? 'Could not clear system data.');
        } finally {
            setClearing(false);
        }
    }

    return createPortal(
        <>
            <Modal
                bare
                noClose
                ariaLabel="Settings"
                className="modal-system-settings"
                loading={busy}
                onClose={() => {
                    if (!busy && !strengthConfirm && !clearEmptyNotice) onClose?.();
                }}
            >
            <div className="settings-modal">
                {/* Left vertical tab navigation rail */}
                <aside className="settings-nav" aria-label="Settings sections">
                    <div className="settings-nav-head">
                        <span className="modal-title-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                                <circle cx="12" cy="12" r="3" />
                                <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9c.26.604.852.997 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1Z" />
                            </svg>
                        </span>
                        <h3>Settings</h3>
                    </div>

                    <nav className="settings-tabs" role="tablist" aria-orientation="vertical">
                        <button
                            type="button"
                            role="tab"
                            aria-selected={activeTab === 'account'}
                            className={`settings-tab${activeTab === 'account' ? ' is-active' : ''}`}
                            disabled={busy}
                            onClick={() => setActiveTab('account')}
                        >
                            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" strokeWidth="1.9" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                                <circle cx="12" cy="8" r="4" />
                                <path d="M4 21a8 8 0 0 1 16 0" />
                            </svg>
                            <span>Account</span>
                        </button>

                        {isAdmin && (
                            <button
                                type="button"
                                role="tab"
                                aria-selected={activeTab === 'restore'}
                                className={`settings-tab${activeTab === 'restore' ? ' is-active' : ''}`}
                                disabled={busy}
                                onClick={() => setActiveTab('restore')}
                            >
                                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" strokeWidth="1.9" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
                                    <path d="m17 8-5-5-5 5" />
                                    <path d="M12 3v12" />
                                </svg>
                                <span>Restore Backup</span>
                            </button>
                        )}

                        {isAdmin && (
                            <button
                                type="button"
                                role="tab"
                                aria-selected={activeTab === 'import-dataset'}
                                className={`settings-tab${activeTab === 'import-dataset' ? ' is-active' : ''}`}
                                disabled={busy}
                                onClick={() => setActiveTab('import-dataset')}
                            >
                                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" strokeWidth="1.9" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                                    <ellipse cx="12" cy="5" rx="9" ry="3" />
                                    <path d="M3 5v14a9 3 0 0 0 18 0V5" />
                                    <path d="M3 12a9 3 0 0 0 18 0" />
                                </svg>
                                <span>Import Seed Dataset</span>
                            </button>
                        )}

                        {isAdmin && (
                            <button
                                type="button"
                                role="tab"
                                aria-selected={activeTab === 'dev-mode'}
                                className={`settings-tab${activeTab === 'dev-mode' ? ' is-active' : ''}`}
                                disabled={busy}
                                onClick={() => setActiveTab('dev-mode')}
                            >
                                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" strokeWidth="1.9" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                                    <path d="m16 18 6-6-6-6" />
                                    <path d="m8 6-6 6 6 6" />
                                </svg>
                                <span>Dev Mode</span>
                            </button>
                        )}

                        {isAdmin && (
                            <button
                                type="button"
                                role="tab"
                                aria-selected={activeTab === 'clear-all'}
                                className={`settings-tab settings-tab-danger${activeTab === 'clear-all' ? ' is-active' : ''}`}
                                disabled={busy}
                                onClick={() => setActiveTab('clear-all')}
                            >
                                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" strokeWidth="1.9" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                                    <path d="M3 6h18" />
                                    <path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2" />
                                    <path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6" />
                                    <path d="M10 11v6M14 11v6" />
                                </svg>
                                <span>Clear All Data</span>
                            </button>
                        )}
                    </nav>
                </aside>

                {/* Right active-tab content pane */}
                <div className="settings-content">
                    {activeTab === 'account' && (
                        <div className="settings-pane" role="tabpanel" aria-label="Account">
                            <header className="settings-pane-head">
                                <h4>Account</h4>
                                <p className="muted">
                                    {isCashierSubTab
                                        ? 'Manage the protected default cashier login account.'
                                        : 'Update the details of the account you are currently using.'}
                                </p>
                            </header>

                            {isAdmin && (
                                <div className="payment-mode-tabs" role="tablist" aria-label="Default accounts" style={{ marginBottom: '12px' }}>
                                    <button
                                        type="button"
                                        role="tab"
                                        aria-selected={accountSubTab === 'admin'}
                                        className={`payment-mode-tab${accountSubTab === 'admin' ? ' is-active' : ''}`}
                                        disabled={saving}
                                        onClick={() => {
                                            setAccountSubTab('admin');
                                            setAccountError(null);
                                            setShowPassword(false);
                                            setShowConfirm(false);
                                        }}
                                    >
                                        Admin Default
                                    </button>
                                    <button
                                        type="button"
                                        role="tab"
                                        aria-selected={accountSubTab === 'cashier'}
                                        className={`payment-mode-tab${accountSubTab === 'cashier' ? ' is-active' : ''}`}
                                        disabled={saving}
                                        onClick={() => {
                                            setAccountSubTab('cashier');
                                            setAccountError(null);
                                            setShowPassword(false);
                                            setShowConfirm(false);
                                        }}
                                    >
                                        Cashier Default
                                    </button>
                                </div>
                            )}

                            <form className="form" onSubmit={handleAccountSubmit}>
                                <div className="field-row">
                                    <label className="field">
                                        <span className="field-label">Full name *</span>
                                        <div className="input-prefix-wrap has-icon">
                                            <span className="input-prefix input-prefix-icon" aria-hidden="true">
                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                                                    <circle cx="12" cy="8" r="4" />
                                                    <path d="M4 21a8 8 0 0 1 16 0" />
                                                </svg>
                                            </span>
                                            <input
                                                type="text"
                                                required
                                                maxLength={100}
                                                placeholder="e.g. Juan Dela Cruz"
                                                value={currentForm.name}
                                                onChange={setField('name')}
                                                disabled={saving || (isCashierSubTab && !cashierLoaded)}
                                            />
                                        </div>
                                    </label>
                                    <label className="field">
                                        <span className="field-label">Username *</span>
                                        <div className="input-prefix-wrap has-icon">
                                            <span className="input-prefix input-prefix-icon" aria-hidden="true">
                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                                                    <circle cx="12" cy="8" r="4" />
                                                    <path d="M4 21a8 8 0 0 1 16 0" />
                                                </svg>
                                            </span>
                                            <input
                                                type="text"
                                                required
                                                minLength={3}
                                                maxLength={255}
                                                pattern="[A-Za-z0-9]+"
                                                title="Letters and numbers only"
                                                value={currentForm.username}
                                                onChange={setField('username')}
                                                disabled={saving || (isCashierSubTab && !cashierLoaded)}
                                            />
                                        </div>
                                    </label>
                                </div>

                                <div className="field-row">
                                    <label className="field">
                                        <span className="field-label">Email *</span>
                                        <div className="input-prefix-wrap has-icon">
                                            <span className="input-prefix input-prefix-icon" aria-hidden="true">
                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                                                    <rect x="2" y="4" width="20" height="16" rx="2" />
                                                    <path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7" />
                                                </svg>
                                            </span>
                                            <input
                                                type="email"
                                                required
                                                maxLength={255}
                                                placeholder="e.g. jdelacruz123@gmail.com"
                                                value={currentForm.email}
                                                onChange={setField('email')}
                                                disabled={saving || (isCashierSubTab && !cashierLoaded)}
                                            />
                                        </div>
                                    </label>
                                    <div className="field">
                                        <span className="field-label">Role</span>
                                        <div className="readonly-field">
                                            {isCashierSubTab
                                                ? 'Cashier'
                                                : (user?.role === 'admin' ? 'Store Admin' : (user?.role ?? '—'))}
                                        </div>
                                    </div>
                                </div>

                                <div className="account-section">
                                    <div className="account-section-title">
                                        <span>Change password</span>
                                        <small className="muted">
                                            {isCashierSubTab && !cashierExists
                                                ? 'Required when creating the default cashier account.'
                                                : 'Optional. Leave both fields blank to keep the current password.'}
                                        </small>
                                    </div>

                                    <div className="field-row" style={{ alignItems: 'start' }}>
                                        <label className="field">
                                            <span className="field-label">
                                                New password
                                                <InfoTip text="Minimum 6 characters, with a number and special character." />
                                            </span>
                                            <div className="input-with-action">
                                                <input
                                                    type={showPassword ? 'text' : 'password'}
                                                    minLength={6}
                                                    maxLength={30}
                                                    autoComplete="new-password"
                                                    placeholder="******"
                                                    value={currentForm.password}
                                                    onChange={setField('password')}
                                                    disabled={saving || (isCashierSubTab && !cashierLoaded)}
                                                />
                                                <button
                                                    type="button"
                                                    className="input-action"
                                                    onClick={() => setShowPassword((visible) => !visible)}
                                                    disabled={saving}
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
                                                    {currentForm.password.length > 0 && strengthMeta && (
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
                                            <span className="field-label">
                                                Confirm new password
                                                <InfoTip text="Re-enter the new password to confirm it." />
                                            </span>
                                            <div className="input-with-action">
                                                <input
                                                    type={showConfirm ? 'text' : 'password'}
                                                    minLength={6}
                                                    maxLength={30}
                                                    autoComplete="new-password"
                                                    placeholder="******"
                                                    value={currentForm.password_confirmation}
                                                    onChange={setField('password_confirmation')}
                                                    disabled={saving || (isCashierSubTab && !cashierLoaded)}
                                                />
                                                <button
                                                    type="button"
                                                    className="input-action"
                                                    onClick={() => setShowConfirm((visible) => !visible)}
                                                    disabled={saving}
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
                                    </div>
                                </div>

                                <div className="modal-actions modal-actions-end">
                                    <button type="button" className="btn btn-ghost" onClick={onClose} disabled={saving}>
                                        Cancel
                                    </button>
                                    <button type="submit" className="btn btn-primary" disabled={saving}>
                                        {saving ? 'Saving…' : 'Save changes'}
                                    </button>
                                </div>
                            </form>
                        </div>
                    )}

                    {isAdmin && activeTab === 'dev-mode' && (
                        <div className="settings-pane" role="tabpanel" aria-label="Dev Mode">
                            <header className="settings-pane-head">
                                <h4>Dev Mode</h4>
                                <p className="muted">Manage developer tools and sample data controls for testing.</p>
                            </header>

                            {devStep === 1 && (
                                <div className="form">
                                    <div className="dev-switch-row">
                                        <div>
                                            <strong>Dev Mode</strong>
                                            <small>{devMode ? 'ON: sample data options are visible.' : 'OFF: sample data options are hidden.'}</small>
                                        </div>
                                        <button
                                            type="button"
                                            role="switch"
                                            aria-checked={devMode}
                                            aria-label="Toggle Dev Mode"
                                            className={`dev-switch${devMode ? ' is-on' : ''}`}
                                            disabled={devVerifying || seedingAll}
                                            onClick={handleDevToggle}
                                        />
                                    </div>

                                    <div className="settings-info-box">
                                        <span className="settings-info-icon" aria-hidden="true">
                                            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                                                <circle cx="12" cy="12" r="9" />
                                                <path d="M12 11v5M12 8h.01" />
                                            </svg>
                                        </span>
                                        <p>
                                            Dev Mode shows or hides kebab menu actions (Add sample data, Delete all, Clear activity), unlocks overall sample data seeding, and allows ₱0.00 product pricing across the system.
                                        </p>
                                    </div>

                                    <div className="modal-actions modal-actions-end">
                                        <button type="button" className="btn btn-ghost" onClick={onClose} disabled={devVerifying || seedingAll}>
                                            Cancel
                                        </button>
                                        {devMode && (
                                            <button
                                                type="button"
                                                className="btn btn-primary"
                                                disabled={devVerifying || seedingAll}
                                                onClick={() => {
                                                    setDevError(null);
                                                    setDevPassword('');
                                                    setShowDevPassword(false);
                                                    setDevStep(2);
                                                }}
                                            >
                                                Continue
                                            </button>
                                        )}
                                    </div>
                                </div>
                            )}

                            {devStep === 2 && (
                                <form className="form" onSubmit={handleDevPasswordNext}>
                                    <label className="field">
                                        <span className="field-label">
                                            Enter your password to confirm <span className="text-danger">*</span>
                                        </span>
                                        <div className="input-with-action">
                                            <input
                                                type={showDevPassword ? 'text' : 'password'}
                                                required
                                                autoComplete="current-password"
                                                placeholder="******"
                                                value={devPassword}
                                                onChange={(event) => {
                                                    setDevPassword(event.target.value);
                                                    setDevError(null);
                                                }}
                                                disabled={devVerifying}
                                                autoFocus
                                            />
                                            <button
                                                type="button"
                                                className="input-action"
                                                onClick={() => setShowDevPassword((visible) => !visible)}
                                                disabled={devVerifying}
                                            >
                                                {showDevPassword ? 'Hide' : 'Show'}
                                            </button>
                                        </div>
                                    </label>

                                    <div className="settings-info-box">
                                        <span className="settings-info-icon" aria-hidden="true">
                                            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                                                <circle cx="12" cy="12" r="9" />
                                                <path d="M12 11v5M12 8h.01" />
                                            </svg>
                                        </span>
                                        <p>
                                            Confirm your admin password to continue to overall sample data selection.
                                        </p>
                                    </div>

                                    <div className="modal-actions modal-actions-end">
                                        <button
                                            type="button"
                                            className="btn btn-ghost"
                                            onClick={() => {
                                                setDevStep(1);
                                                setDevError(null);
                                            }}
                                            disabled={devVerifying}
                                        >
                                            Back
                                        </button>
                                        <button type="button" className="btn btn-ghost" onClick={onClose} disabled={devVerifying}>
                                            Cancel
                                        </button>
                                        <button type="submit" className="btn btn-primary" disabled={devVerifying || !devPassword}>
                                            {devVerifying ? 'Verifying…' : 'Continue'}
                                        </button>
                                    </div>
                                </form>
                            )}

                            {devStep === 3 && (
                                <div className="form">
                                    <PageChecklist
                                        label="Overall add sample data (select pages)"
                                        selected={seedPages}
                                        onChange={(next) => {
                                            setSeedPages(next);
                                            setSeedError(null);
                                        }}
                                        disabled={seedingAll}
                                    />

                                    <div className="modal-actions modal-actions-end">
                                        <button
                                            type="button"
                                            className="btn btn-ghost"
                                            onClick={() => {
                                                setDevStep(1);
                                                setSeedError(null);
                                            }}
                                            disabled={seedingAll}
                                        >
                                            Back
                                        </button>
                                        <button type="button" className="btn btn-ghost" onClick={onClose} disabled={seedingAll}>
                                            Cancel
                                        </button>
                                        <button
                                            type="button"
                                            className="btn btn-primary"
                                            disabled={seedingAll || seedPages.length === 0}
                                            onClick={handleSeedAllSubmit}
                                        >
                                            {seedingAll ? 'Adding…' : 'Add Sample Data'}
                                        </button>
                                    </div>
                                </div>
                            )}
                        </div>
                    )}

                    {isAdmin && activeTab === 'restore' && (
                        <div className="settings-pane" role="tabpanel" aria-label="Restore Backup">
                            <header className="settings-pane-head">
                                <h4>Restore Backup</h4>
                                <p className="muted">Import a backup file downloaded from the Backups page to restore your system data.</p>
                            </header>

                            {restoreStep === 1 ? (
                                <form className="form" onSubmit={handleRestorePasswordNext}>
                                    <label className="field">
                                        <span className="field-label">
                                            Enter your password to confirm <span className="text-danger">*</span>
                                        </span>
                                        <div className="input-with-action">
                                            <input
                                                type={showRestorePassword ? 'text' : 'password'}
                                                required
                                                autoComplete="current-password"
                                                placeholder="******"
                                                value={restorePassword}
                                                onChange={(event) => {
                                                    setRestorePassword(event.target.value);
                                                    setRestoreError(null);
                                                }}
                                                disabled={restoreVerifying}
                                            />
                                            <button
                                                type="button"
                                                className="input-action"
                                                onClick={() => setShowRestorePassword((visible) => !visible)}
                                                disabled={restoreVerifying}
                                            >
                                                {showRestorePassword ? 'Hide' : 'Show'}
                                            </button>
                                        </div>
                                    </label>

                                    <div className="settings-danger-box">
                                        <span className="settings-danger-icon" aria-hidden="true">
                                            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                                                <path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z M12 9v4 M12 17h.01" />
                                            </svg>
                                        </span>
                                        <p>
                                            Restoring replaces the current products, suppliers, stock records, sales and other users with the contents of the backup file. Your signed-in admin account (<strong>@{user?.username}</strong>) will stay intact. This action cannot be undone.
                                        </p>
                                    </div>

                                    <div className="modal-actions modal-actions-end">
                                        <button type="button" className="btn btn-ghost" onClick={onClose} disabled={restoreVerifying}>
                                            Cancel
                                        </button>
                                        <button type="submit" className="btn btn-primary" disabled={restoreVerifying || !restorePassword}>
                                            {restoreVerifying ? 'Verifying…' : 'Continue'}
                                        </button>
                                    </div>
                                </form>
                            ) : (
                                <form
                                    className="form"
                                    onSubmit={(event) => {
                                        event.preventDefault();
                                        setRestoreError(null);
                                        if (!restoreFile) {
                                            setRestoreError('Please choose a backup file (.json) to restore.');
                                            return;
                                        }
                                        setRestoreConfirm(true);
                                    }}
                                >
                                    <label className="field">
                                        <span className="field-label">
                                            Backup file (.json) <span className="text-danger">*</span>
                                        </span>
                                        <input
                                            type="file"
                                            accept=".json,application/json"
                                            onChange={(event) => {
                                                setRestoreFile(event.target.files?.[0] ?? null);
                                                setRestoreError(null);
                                            }}
                                            disabled={restoring}
                                        />
                                    </label>

                                    <div className="modal-actions modal-actions-end">
                                        <button
                                            type="button"
                                            className="btn btn-ghost"
                                            onClick={() => {
                                                setRestoreStep(1);
                                                setRestoreError(null);
                                            }}
                                            disabled={restoring}
                                        >
                                            Back
                                        </button>
                                        <button type="button" className="btn btn-ghost" onClick={onClose} disabled={restoring}>
                                            Cancel
                                        </button>
                                        <button type="submit" className="btn btn-primary" disabled={restoring || !restoreFile}>
                                            {restoring ? 'Restoring…' : 'Restore Backup'}
                                        </button>
                                    </div>
                                </form>
                            )}
                        </div>
                    )}

                    {isAdmin && activeTab === 'import-dataset' && (
                        <div className="settings-pane" role="tabpanel" aria-label="Import Seed Dataset">
                            <header className="settings-pane-head">
                                <h4>Import Seed Dataset</h4>
                                <p className="muted">Load the hardware store product catalog and sales history into Smart-Stock.</p>
                            </header>

                            {datasetStep === 1 && (
                                <form className="form" onSubmit={handleDatasetPasswordNext}>
                                    <label className="field">
                                        <span className="field-label">
                                            Enter your password to confirm <span className="text-danger">*</span>
                                        </span>
                                        <div className="input-with-action">
                                            <input
                                                type={showDatasetPassword ? 'text' : 'password'}
                                                required
                                                autoComplete="current-password"
                                                placeholder="******"
                                                value={datasetPassword}
                                                onChange={(event) => {
                                                    setDatasetPassword(event.target.value);
                                                    setDatasetError(null);
                                                }}
                                                disabled={datasetVerifying}
                                                autoFocus
                                            />
                                            <button
                                                type="button"
                                                className="input-action"
                                                onClick={() => setShowDatasetPassword((visible) => !visible)}
                                                disabled={datasetVerifying}
                                            >
                                                {showDatasetPassword ? 'Hide' : 'Show'}
                                            </button>
                                        </div>
                                    </label>

                                    <div className="settings-info-box">
                                        <span className="settings-info-icon" aria-hidden="true">
                                            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                                                <circle cx="12" cy="12" r="9" />
                                                <path d="M12 11v5M12 8h.01" />
                                            </svg>
                                        </span>
                                        <p>
                                            Confirm your admin password to select which dataset files to import. Your default admin account (<strong>@{user?.username}</strong>) and default cashier account will stay intact.
                                        </p>
                                    </div>

                                    <div className="modal-actions modal-actions-end">
                                        <button type="button" className="btn btn-ghost" onClick={onClose} disabled={datasetVerifying}>
                                            Cancel
                                        </button>
                                        <button type="submit" className="btn btn-primary" disabled={datasetVerifying || !datasetPassword}>
                                            {datasetVerifying ? 'Verifying…' : 'Continue'}
                                        </button>
                                    </div>
                                </form>
                            )}

                            {datasetStep === 2 && (
                                <div className="form">
                                    <DatasetChecklist
                                        label="Select dataset files to import"
                                        selected={datasetSources}
                                        onChange={(next) => {
                                            setDatasetSources(next);
                                            setDatasetError(null);
                                        }}
                                        disabled={datasetImporting}
                                    />

                                    <div className="modal-actions modal-actions-end">
                                        <button
                                            type="button"
                                            className="btn btn-ghost"
                                            onClick={() => {
                                                setDatasetStep(1);
                                                setDatasetError(null);
                                            }}
                                            disabled={datasetImporting}
                                        >
                                            Back
                                        </button>
                                        <button type="button" className="btn btn-ghost" onClick={onClose} disabled={datasetImporting}>
                                            Cancel
                                        </button>
                                        <button
                                            type="button"
                                            className="btn btn-primary"
                                            disabled={datasetImporting || datasetSources.length === 0}
                                            onClick={() => {
                                                setDatasetError(null);
                                                setDatasetStep(3);
                                            }}
                                        >
                                            Continue
                                        </button>
                                    </div>
                                </div>
                            )}

                            {datasetStep === 3 && (
                                <div className="form">
                                    {DATASET_SOURCES.filter((src) => datasetSources.includes(src.key)).map((src) => (
                                        <div key={src.key} className="field">
                                            <span className="field-label">{src.label}</span>
                                            <div className="table-shell sample-preview-shell">
                                                <div className="table-wrap">
                                                    <table className="table sample-preview-table settings-page-checklist">
                                                        <tbody>
                                                            {src.details.map((row) => (
                                                                <tr key={row.label}>
                                                                    <td><strong>{row.label}</strong></td>
                                                                    <td>{row.value}</td>
                                                                </tr>
                                                            ))}
                                                        </tbody>
                                                    </table>
                                                </div>
                                            </div>
                                        </div>
                                    ))}

                                    <div className="settings-danger-box">
                                        <span className="settings-danger-icon" aria-hidden="true">
                                            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                                                <path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z M12 9v4 M12 17h.01" />
                                            </svg>
                                        </span>
                                        <p>
                                            {datasetSources.includes('catalog') && datasetSources.includes('transactions')
                                                ? 'Current catalog and sales records will be replaced by the selected dataset files. Your default admin and cashier accounts will stay intact.'
                                                : datasetSources.includes('catalog')
                                                    ? 'Current catalog and sales records will be replaced by Latest_Included_Not_Moving_Priced.xlsx. Your default admin and cashier accounts will stay intact.'
                                                    : 'Current sales records and order suggestions will be replaced by Paint_and_Hardware_Materials_Transcription-v8.xlsx using your existing products. Your default admin and cashier accounts will stay intact.'}
                                        </p>
                                    </div>

                                    <div className="modal-actions modal-actions-end">
                                        <button
                                            type="button"
                                            className="btn btn-ghost"
                                            onClick={() => {
                                                setDatasetStep(2);
                                                setDatasetError(null);
                                            }}
                                            disabled={datasetImporting}
                                        >
                                            Back
                                        </button>
                                        <button type="button" className="btn btn-ghost" onClick={onClose} disabled={datasetImporting}>
                                            Cancel
                                        </button>
                                        <button
                                            type="button"
                                            className="btn btn-primary"
                                            disabled={datasetImporting}
                                            onClick={() => setDatasetConfirm(true)}
                                        >
                                            {datasetImporting ? 'Importing…' : 'Import Seed Dataset'}
                                        </button>
                                    </div>
                                </div>
                            )}
                        </div>
                    )}

                    {isAdmin && activeTab === 'clear-all' && (
                        <div className="settings-pane" role="tabpanel" aria-label="Clear All Data">
                            <header className="settings-pane-head">
                                <h4>Clear All Data</h4>
                                <p className="muted">Permanently reset operational and catalog records across the system.</p>
                            </header>

                            {clearStep === 1 ? (
                                <form className="form" onSubmit={handleClearPasswordNext}>
                                    <label className="field">
                                        <span className="field-label">
                                            Enter your password to confirm <span className="text-danger">*</span>
                                        </span>
                                        <div className="input-with-action">
                                            <input
                                                type={showClearPassword ? 'text' : 'password'}
                                                required
                                                autoComplete="current-password"
                                                placeholder="******"
                                                value={clearPassword}
                                                onChange={(event) => {
                                                    setClearPassword(event.target.value);
                                                    setClearError(null);
                                                }}
                                                disabled={clearVerifying}
                                            />
                                            <button
                                                type="button"
                                                className="input-action"
                                                onClick={() => setShowClearPassword((visible) => !visible)}
                                                disabled={clearVerifying}
                                            >
                                                {showClearPassword ? 'Hide' : 'Show'}
                                            </button>
                                        </div>
                                    </label>

                                    <div className="settings-danger-box">
                                        <span className="settings-danger-icon" aria-hidden="true">
                                            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                                                <path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z M12 9v4 M12 17h.01" />
                                            </svg>
                                        </span>
                                        <p>
                                            This permanently clears data on the selected pages. Your default admin account (<strong>@{user?.username}</strong>) and default cashier account will stay intact. This action cannot be undone.
                                        </p>
                                    </div>

                                    <div className="modal-actions modal-actions-end">
                                        <button type="button" className="btn btn-ghost" onClick={onClose} disabled={clearVerifying}>
                                            Cancel
                                        </button>
                                        <button type="submit" className="btn btn-primary" disabled={clearVerifying || !clearPassword}>
                                            {clearVerifying ? 'Verifying…' : 'Continue'}
                                        </button>
                                    </div>
                                </form>
                            ) : (
                                <form className="form" onSubmit={handleClearAllSubmit}>
                                    <PageChecklist
                                        label="Select pages to clear"
                                        selected={clearPages}
                                        onChange={(next) => {
                                            setClearPages(next);
                                            setClearError(null);
                                        }}
                                        disabled={clearing}
                                    />

                                    <div className="modal-actions modal-actions-end">
                                        <button
                                            type="button"
                                            className="btn btn-ghost"
                                            onClick={() => {
                                                setClearStep(1);
                                                setClearError(null);
                                            }}
                                            disabled={clearing}
                                        >
                                            Back
                                        </button>
                                        <button type="button" className="btn btn-ghost" onClick={onClose} disabled={clearing}>
                                            Cancel
                                        </button>
                                        <button type="submit" className="btn btn-danger" disabled={clearing || clearPages.length === 0}>
                                            {clearing
                                                ? 'Clearing…'
                                                : clearPages.length === SYSTEM_DATA_PAGES.length
                                                    ? 'Clear All Data'
                                                    : 'Clear Selected Data'}
                                        </button>
                                    </div>
                                </form>
                            )}
                        </div>
                    )}
                </div>
            </div>
        </Modal>
            {restoreConfirm && (
                <ConfirmDialog
                    tone="warning"
                    title="Restore this backup?"
                    description="Current products, suppliers, stock records and sales will be replaced by the backup. This cannot be undone."
                    confirmLabel="Restore"
                    cancelLabel="Cancel"
                    loading={restoring}
                    onCancel={() => setRestoreConfirm(false)}
                    onConfirm={async () => {
                        await handleRestoreSubmit({ preventDefault() {} });
                        setRestoreConfirm(false);
                    }}
                />
            )}
            {strengthConfirm && (
                <ConfirmDialog
                    tone={strengthConfirm.tone}
                    title={strengthConfirm.title}
                    description={strengthConfirm.description}
                    confirmLabel={strengthConfirm.confirmLabel}
                    cancelLabel="Cancel"
                    loading={saving}
                    onCancel={() => setStrengthConfirm(null)}
                    onConfirm={submitAccountUpdate}
                />
            )}
            {clearEmptyNotice && (
                <MessageDialog
                    tone="info"
                    title={clearEmptyNotice.title}
                    description={clearEmptyNotice.description}
                    onClose={() => setClearEmptyNotice(null)}
                />
            )}
            {datasetConfirm && (
                <ConfirmDialog
                    tone="warning"
                    title="Import hardware store dataset?"
                    description="Current products, categories, suppliers, and sales records will be replaced by the 269-product dataset and 323 transactions. Your default accounts will stay intact."
                    confirmLabel="Import"
                    cancelLabel="Cancel"
                    loading={datasetImporting}
                    onCancel={() => setDatasetConfirm(false)}
                    onConfirm={async () => {
                        await handleDatasetImportSubmit();
                        setDatasetConfirm(false);
                    }}
                />
            )}
            {(accountError || devError || seedError || restoreError || datasetError || clearError) && (
                <MessageDialog
                    tone="danger"
                    title="Action failed"
                    description={accountError || devError || seedError || restoreError || datasetError || clearError}
                    onClose={() => {
                        setAccountError(null);
                        setDevError(null);
                        setSeedError(null);
                        setRestoreError(null);
                        setDatasetError(null);
                        setClearError(null);
                    }}
                />
            )}
        </>,
        document.body,
    );
}
