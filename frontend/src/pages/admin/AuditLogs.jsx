import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import * as XLSX from 'xlsx';
import { usePageLoadbar } from '../../components/PageLoadbar.jsx';
import Modal, { MODAL_INFO_ICON } from '../../components/Modal.jsx';
import InfoTip from '../../components/InfoTip.jsx';
import { Toast } from '../../components/Feedback.jsx';
import { get, put, validationMessages } from '../../lib/api.js';

const PER_PAGE = 6;

const ADMIN_GROUPS = [
    { key: 'all', label: 'All Events', defaultModule: '' },
    { key: 'auth', label: 'Account Access', defaultModule: 'auth' },
    { key: 'dashboard', label: 'Dashboard Events', defaultModule: 'dashboard' },
];

const CASHIER_GROUPS = [
    { key: 'all', label: 'All Events', defaultModule: '' },
    { key: 'auth', label: 'Account Access', defaultModule: 'auth' },
    { key: 'dashboard', label: 'POS & Account', defaultModule: 'dashboard' },
];

const AUTH_INNER_TABS = [
    { value: 'auth', label: 'All Access' },
    { value: 'auth_login', label: 'Sign In' },
    { value: 'auth_login_failed', label: 'Failed Attempts' },
    { value: 'auth_logout', label: 'Sign Out' },
    { value: 'reset', label: 'Password Reset' },
];

const ADMIN_DASHBOARD_TABS = [
    { value: 'dashboard', label: 'All Dashboard' },
    { value: 'stock', label: 'Stock Inventory' },
    { value: 'product', label: 'Products' },
    { value: 'transaction', label: 'POS & Sales' },
    { value: 'category', label: 'Categories' },
    { value: 'supplier', label: 'Suppliers' },
    { value: 'suggestion', label: 'Order Suggestions' },
    { value: 'user', label: 'Users & Account' },
    { value: 'backup', label: 'Backups & System' },
];

const CASHIER_DASHBOARD_TABS = [
    { value: 'dashboard', label: 'All POS & Account' },
    { value: 'transaction', label: 'POS & Sales' },
    { value: 'user', label: 'Users & Account' },
];

const SORT_FIELDS = {
    timestamp: (item) => new Date(item.created_at || 0).getTime(),
    user: (item) => item.user_name ?? '',
    action: (item) => cleanDisplayText(item.description || item.action_label),
    module: (item) => item.module ?? '',
};

/** Hide the `.json` extension on backup filenames in display text (downloads stay `.json`). */
function cleanDisplayText(text) {
    return String(text ?? '').replace(/\.json\b/gi, '');
}

function highlight(text, needle) {
    const str = String(text ?? '');
    if (!needle) return str;
    const escaped = needle.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    const parts = str.split(new RegExp(`(${escaped})`, 'ig'));
    if (parts.length === 1) return str;
    return parts.map((part, idx) =>
        idx % 2 === 1 ? <mark key={idx} className="search-highlight">{part}</mark> : part
    );
}

function isoDateOffset(daysAgo = 0) {
    const d = new Date();
    d.setDate(d.getDate() - daysAgo);
    const y = d.getFullYear();
    const m = String(d.getMonth() + 1).padStart(2, '0');
    const day = String(d.getDate()).padStart(2, '0');
    return `${y}-${m}-${day}`;
}

function activityChanges(item) {
    const explicit = item?.meta?.changes;
    if (Array.isArray(explicit) && explicit.length > 0) {
        return explicit.map((c) => cleanDisplayText(c.text ?? String(c)));
    }
    return [];
}

export default function AuditLogs({ scope = 'admin' }) {
    const isCashier = scope === 'cashier';
    const mainGroups = isCashier ? CASHIER_GROUPS : ADMIN_GROUPS;
    const [mainGroup, setMainGroup] = useState('all');
    const [logs, setLogs] = useState([]);
    const [total, setTotal] = useState(0);
    const [page, setPage] = useState(1);
    const [lastPage, setLastPage] = useState(1);
    const [loading, setLoading] = useState(true);
    usePageLoadbar(loading);
    const [error, setError] = useState(null);

    const [searchInput, setSearchInput] = useState('');
    const [search, setSearch] = useState('');
    const [moduleFilter, setModuleFilter] = useState('');
    const [dateFrom, setDateFrom] = useState('');
    const [dateTo, setDateTo] = useState('');
    const [sortBy, setSortBy] = useState(null);
    const [sortDir, setSortDir] = useState(null);
    const [detail, setDetail] = useState(null);
    const [exporting, setExporting] = useState(false);
    const [exportModalOpen, setExportModalOpen] = useState(false);
    const [exportRange, setExportRange] = useState('all');
    const [exportFrom, setExportFrom] = useState('');
    const [exportTo, setExportTo] = useState('');
    const [exportModalError, setExportModalError] = useState(null);
    const [toast, setToast] = useState(null);

    // Auto-delete (retention) policy state (Admin only)
    const [retention, setRetention] = useState({
        enabled: false,
        mode: 'days',
        retention_days: 90,
        delete_before_date: '',
        last_run_at: null,
        last_deleted_count: 0,
    });
    const [retentionPending, setRetentionPending] = useState(0);
    const [retentionOpen, setRetentionOpen] = useState(false);
    const [retentionDraft, setRetentionDraft] = useState({
        enabled: false,
        mode: 'days',
        retention_days: 90,
        delete_before_date: '',
    });
    const [savingRetention, setSavingRetention] = useState(false);
    const [retentionError, setRetentionError] = useState(null);

    const reqIdRef = useRef(0);
    const hasLoadedRef = useRef(false);

    // Debounce search input 250ms
    useEffect(() => {
        const timer = setTimeout(() => {
            setSearch(searchInput.trim());
            setPage(1);
        }, 250);
        return () => clearTimeout(timer);
    }, [searchInput]);

    const load = useCallback(async (silent = false) => {
        const reqId = ++reqIdRef.current;
        if (!silent) setLoading(true);
        setError(null);

        try {
            const endpoint = isCashier ? '/api/cashier/activity/logs' : '/api/activity/logs';
            const res = await get(endpoint, {
                page,
                per_page: PER_PAGE,
                search: search || undefined,
                module: moduleFilter || undefined,
                date_from: dateFrom || undefined,
                date_to: dateTo || undefined,
            });
            if (reqId !== reqIdRef.current) return;
            setLogs(Array.isArray(res?.logs) ? res.logs : []);
            setTotal(Number(res?.total ?? 0));
            setLastPage(Math.max(1, Number(res?.last_page ?? 1)));
        } catch (err) {
            if (reqId !== reqIdRef.current) return;
            setError(err.message ?? 'Could not load audit logs.');
        } finally {
            if (reqId === reqIdRef.current) {
                hasLoadedRef.current = true;
                setLoading(false);
            }
        }
    }, [isCashier, page, search, moduleFilter, dateFrom, dateTo]);

    const loadRetention = useCallback(async () => {
        if (isCashier) return;
        try {
            const res = await get('/api/activity/retention');
            if (res?.retention) {
                setRetention({
                    enabled: Boolean(res.retention.enabled),
                    mode: res.retention.mode ?? 'days',
                    retention_days: Number(res.retention.retention_days ?? 90),
                    delete_before_date: res.retention.delete_before_date ?? '',
                    last_run_at: res.retention.last_run_at ?? null,
                    last_deleted_count: Number(res.retention.last_deleted_count ?? 0),
                });
                setRetentionPending(Number(res.pending_count ?? 0));
            }
        } catch {
            // Non-blocking
        }
    }, [isCashier]);

    useEffect(() => {
        loadRetention();
    }, [loadRetention]);

    function openRetentionModal() {
        setRetentionDraft({
            enabled: retention.enabled,
            mode: retention.mode,
            retention_days: retention.retention_days,
            delete_before_date: retention.delete_before_date || new Date().toISOString().slice(0, 10),
        });
        setRetentionError(null);
        setRetentionOpen(true);
    }

    async function handleSaveRetention(runNow = false) {
        setRetentionError(null);
        if (retentionDraft.mode === 'date' && !retentionDraft.delete_before_date) {
            setRetentionError('Please choose a cutoff date.');
            return;
        }
        setSavingRetention(true);
        try {
            const res = await put('/api/activity/retention', {
                enabled: retentionDraft.enabled,
                mode: retentionDraft.mode,
                retention_days: Number(retentionDraft.retention_days || 90),
                delete_before_date: retentionDraft.mode === 'date' ? retentionDraft.delete_before_date : null,
                run_now: runNow,
            });
            if (res?.retention) {
                setRetention({
                    enabled: Boolean(res.retention.enabled),
                    mode: res.retention.mode ?? 'days',
                    retention_days: Number(res.retention.retention_days ?? 90),
                    delete_before_date: res.retention.delete_before_date ?? '',
                    last_run_at: res.retention.last_run_at ?? null,
                    last_deleted_count: Number(res.retention.last_deleted_count ?? 0),
                });
                setRetentionPending(Number(res.pending_count ?? 0));
            }
            setRetentionOpen(false);
            setToast(res?.message ?? 'Audit log auto-delete policy saved.');
            if (runNow) {
                load(true);
            }
        } catch (err) {
            setRetentionError(validationMessages(err)[0] ?? err.message ?? 'Could not save auto-delete policy.');
        } finally {
            setSavingRetention(false);
        }
    }

    useEffect(() => {
        load(hasLoadedRef.current);
    }, [load]);

    function toggleSort(field) {
        if (sortBy === field) {
            if (sortDir === 'asc') {
                setSortDir('desc');
            } else {
                setSortBy(null);
                setSortDir(null);
            }
        } else {
            setSortBy(field);
            setSortDir('asc');
        }
    }

    const sortedLogs = useMemo(() => {
        const key = SORT_FIELDS[sortBy];
        if (!sortBy || !key) return logs;
        const dir = sortDir === 'asc' ? 1 : -1;
        return [...logs].sort((a, b) => {
            const av = key(a);
            const bv = key(b);
            if (typeof av === 'number' && typeof bv === 'number') {
                return (av - bv) * dir;
            }
            const as = String(av ?? '').toLowerCase();
            const bs = String(bv ?? '').toLowerCase();
            if (as < bs) return -1 * dir;
            if (as > bs) return 1 * dir;
            return 0;
        });
    }, [logs, sortBy, sortDir]);

    const innerTabs = mainGroup === 'auth'
        ? AUTH_INNER_TABS
        : mainGroup === 'dashboard'
            ? (isCashier ? CASHIER_DASHBOARD_TABS : ADMIN_DASHBOARD_TABS)
            : [];

    const hasActiveFilters = Boolean(searchInput.trim() || mainGroup !== 'all' || moduleFilter || dateFrom || dateTo);

    function selectMainGroup(group) {
        setMainGroup(group.key);
        setModuleFilter(group.defaultModule);
        setPage(1);
    }

    function clearFilters() {
        setSearchInput('');
        setSearch('');
        setMainGroup('all');
        setModuleFilter('');
        setDateFrom('');
        setDateTo('');
        setPage(1);
    }

    function openExportModal() {
        if (dateFrom || dateTo) {
            setExportRange('custom');
            setExportFrom(dateFrom);
            setExportTo(dateTo);
        } else {
            setExportRange('all');
            setExportFrom('');
            setExportTo('');
        }
        setExportModalError(null);
        setExportModalOpen(true);
    }

    function handleExportRangeChange(nextRange) {
        setExportRange(nextRange);
        setExportModalError(null);
        if (nextRange === '1d') {
            setExportFrom(isoDateOffset(1));
            setExportTo(isoDateOffset(0));
        } else if (nextRange === '1w') {
            setExportFrom(isoDateOffset(7));
            setExportTo(isoDateOffset(0));
        } else if (nextRange === '1m') {
            setExportFrom(isoDateOffset(30));
            setExportTo(isoDateOffset(0));
        } else if (nextRange === 'all') {
            setExportFrom('');
            setExportTo('');
        } else if (nextRange === 'custom') {
            if (!exportFrom) setExportFrom(isoDateOffset(7));
            if (!exportTo) setExportTo(isoDateOffset(0));
        }
    }

    async function handleExportExcel(event) {
        event?.preventDefault();
        if (exporting || loading) return;

        if (!exportRange) {
            setExportModalError('Please select a date range.');
            return;
        }
        if (exportRange === 'custom') {
            if (!exportFrom || !exportTo) {
                setExportModalError('Please select both From and To dates.');
                return;
            }
            if (exportFrom > exportTo) {
                setExportModalError('The "From" date cannot be later than the "To" date.');
                return;
            }
        }

        const resolvedFrom = exportRange === 'all' ? undefined : (exportFrom || undefined);
        const resolvedTo = exportRange === 'all' ? undefined : (exportTo || undefined);

        setExporting(true);
        setExportModalError(null);
        setError(null);

        try {
            const endpoint = isCashier ? '/api/cashier/activity/logs' : '/api/activity/logs';
            const res = await get(endpoint, {
                export: 1,
                search: search || undefined,
                module: moduleFilter || undefined,
                date_from: resolvedFrom,
                date_to: resolvedTo,
            });

            const list = Array.isArray(res?.logs) ? res.logs : [];
            if (list.length === 0) {
                setExportModalError('No audit entries match the selected range and filters.');
                return;
            }

            const rows = list.map((item) => {
                const details = activityChanges(item);
                return {
                    Timestamp: item.timestamp || item.created_at || '',
                    User: item.user_name || 'System',
                    Role: item.user_role || '',
                    'Target Module': item.module || '',
                    Action: cleanDisplayText(item.description || item.action_label || ''),
                    Details: details.join(' | '),
                };
            });

            const worksheet = XLSX.utils.json_to_sheet(rows);
            worksheet['!cols'] = [
                { wch: 22 },
                { wch: 22 },
                { wch: 12 },
                { wch: 18 },
                { wch: 42 },
                { wch: 48 },
            ];
            const workbook = XLSX.utils.book_new();
            XLSX.utils.book_append_sheet(workbook, worksheet, 'Audit Logs');
            const stamp = new Date().toISOString().slice(0, 10);
            const prefix = isCashier ? 'smart-stock-my-audit-logs' : 'smart-stock-audit-logs';
            XLSX.writeFile(workbook, `${prefix}-${stamp}.xlsx`);
            setExportModalOpen(false);
            setToast(`Exported ${rows.length} audit ${rows.length === 1 ? 'entry' : 'entries'} to Excel.`);
        } catch (err) {
            setExportModalError(err.message ?? 'Could not export audit logs.');
        } finally {
            setExporting(false);
        }
    }


    return (
        <div className="page">
            <section className="page-hero">
                <header className="page-head">
                    <div>
                        <h2>Audit Logs</h2>
                        <p style={{ maxWidth: 'none' }}>
                            {isCashier
                                ? 'Track your Cashier POS sales and transaction activities.'
                                : 'Track all system activities and changes across Smart-Stock.'}
                        </p>
                    </div>
                </header>
            </section>

            {toast && <Toast tone="success" onClose={() => setToast(null)}>{toast}</Toast>}

            {loading ? (
                <div className="page-loading-phase" aria-hidden="true">
                    <section className="card padded">
                        <div className="filter-head">
                            <div>
                                <span className="skeleton skeleton-lg" style={{ marginBottom: 8 }} />
                                <span className="skeleton skeleton-line skeleton-sm" />
                            </div>
                        </div>
                        <div className="filter-shell">
                            <div className="filter-grid">
                                {[0, 1, 2, 3, 4].map((i) => (
                                    <span key={i} className="skeleton" style={{ height: 42 }} />
                                ))}
                            </div>
                        </div>
                    </section>
                    <section className="card padded">
                        <div className="filter-head">
                            <div>
                                <span className="skeleton skeleton-lg" style={{ marginBottom: 8 }} />
                                <span className="skeleton skeleton-line skeleton-sm" />
                            </div>
                        </div>
                        <div className="table-shell">
                            <table className="table" aria-hidden="true">
                                <thead>
                                    <tr>
                                        {[0, 1, 2, 3, 4].map((i) => (
                                            <th key={i}>
                                                <span className="skeleton skeleton-line skeleton-sm" style={{ width: '70%' }} />
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {[0, 1, 2, 3, 4, 5].map((r) => (
                                        <tr key={r}>
                                            {[0, 1, 2, 3, 4].map((c) => (
                                                <td key={c}><span className="skeleton skeleton-line" style={{ width: '85%' }} /></td>
                                            ))}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                        <div className="pagination" aria-hidden="true">
                            <span className="skeleton" style={{ width: 34, height: 34 }} />
                            <span className="skeleton" style={{ width: 20, height: 12 }} />
                            <span className="skeleton" style={{ width: 34, height: 34 }} />
                        </div>
                    </section>
                </div>
            ) : error ? (
                <section className="card padded">
                    <div className="alert alert-error" role="alert"><span>{error}</span></div>
                </section>
            ) : (
                <div className="page-body">
                    <section className="card panel panel-add">
                        <div className="panel-head">
                            <div>
                                <h3>Export Audit Logs</h3>
                                <p className="muted">Download the currently filtered audit trail as an Excel report.</p>
                            </div>
                            <button
                                type="button"
                                className="btn btn-primary"
                                disabled={exporting}
                                onClick={openExportModal}
                            >
                                Export Excel
                            </button>
                        </div>
                    </section>

                    <section className="card padded">
                        <div className="filter-head">
                            <div>
                                <h3>Search &amp; Filter Options</h3>
                                <p className="muted">Filter audit entries by keyword or date range.</p>
                            </div>
                        </div>
                        <div className="filter-shell">
                            <div className="filter-grid filter-grid-2">
                                <label className="field">
                                    <span>Search</span>
                                    <input
                                        type="search"
                                        value={searchInput}
                                        onChange={(e) => setSearchInput(e.target.value)}
                                        placeholder="Action, user, or item..."
                                    />
                                </label>
                                <label className="field">
                                    <span>From date</span>
                                    <input
                                        type="date"
                                        value={dateFrom}
                                        onChange={(e) => {
                                            setDateFrom(e.target.value);
                                            setPage(1);
                                        }}
                                    />
                                </label>
                                <label className="field">
                                    <span>To date</span>
                                    <input
                                        type="date"
                                        value={dateTo}
                                        onChange={(e) => {
                                            setDateTo(e.target.value);
                                            setPage(1);
                                        }}
                                    />
                                </label>
                                <div className="field">
                                    <span className="sr-only">Reset filters</span>
                                    <button
                                        type="button"
                                        className="btn btn-ghost"
                                        disabled={!hasActiveFilters}
                                        onClick={clearFilters}
                                    >
                                        Clear Filters
                                    </button>
                                </div>
                            </div>
                        </div>
                    </section>

                    <section className="card padded audit-switcher-card">
                        <div className="audit-main-switch" role="tablist" aria-label="Audit log event groups">
                            {mainGroups.map((group) => {
                                const active = mainGroup === group.key;
                                return (
                                    <button
                                        key={group.key}
                                        type="button"
                                        role="tab"
                                        aria-selected={active}
                                        className={`btn ${active ? 'btn-primary' : 'btn-ghost'} audit-group-btn`}
                                        onClick={() => selectMainGroup(group)}
                                    >
                                        {group.label}
                                    </button>
                                );
                            })}
                        </div>
                    </section>

                    {innerTabs.length > 0 && (
                        <section className="card tabs-card audit-inner-card">
                            <div className="mode-tabs audit-inner-tabs" role="tablist" aria-label="Audit log sub-categories">
                                {innerTabs.map((tab) => {
                                    const active = moduleFilter === tab.value;
                                    return (
                                        <button
                                            key={tab.value}
                                            type="button"
                                            role="tab"
                                            aria-selected={active}
                                            className={`mode-tab${active ? ' is-active' : ''}`}
                                            onClick={() => {
                                                setModuleFilter(tab.value);
                                                setPage(1);
                                            }}
                                        >
                                            {tab.label}
                                        </button>
                                    );
                                })}
                            </div>
                        </section>
                    )}

                    <section className="card padded">
                        <div className="filter-head">
                            <div>
                                <h3>System Audit Trail</h3>
                                <p className="muted">
                                    Every logged create, update, stock movement, and administrative action.
                                    {!isCashier && retention.enabled && (
                                        <>
                                            {' '}
                                            <span className="pill pill-info" style={{ marginLeft: '6px' }}>
                                                {retention.mode === 'date' && retention.delete_before_date
                                                    ? `Auto-delete: ≤ ${retention.delete_before_date}`
                                                    : `Auto-delete: > ${retention.retention_days} days`}
                                            </span>
                                        </>
                                    )}
                                </p>
                            </div>
                            {!isCashier && (
                                <button
                                    type="button"
                                    className="btn btn-primary"
                                    onClick={openRetentionModal}
                                >
                                    Auto-Delete
                                </button>
                            )}
                        </div>
                        <div className="table-shell">
                            <div className="table-wrap">
                                <table className="table">
                                    <thead>
                                        <tr>
                                            <th className="sort-header" onClick={() => toggleSort('timestamp')}>
                                                Timestamp
                                                <span className={`sort-indicator${sortBy === 'timestamp' ? ' is-active' : ''}`} aria-hidden="true">
                                                    {sortBy === 'timestamp' && sortDir === 'desc' ? '▼' : '▲'}
                                                </span>
                                            </th>
                                            <th className="sort-header" onClick={() => toggleSort('user')}>
                                                <span className="sort-header-inner">
                                                    <span>User<br />Account</span>
                                                    <span className={`sort-indicator${sortBy === 'user' ? ' is-active' : ''}`} aria-hidden="true">
                                                        {sortBy === 'user' && sortDir === 'desc' ? '▼' : '▲'}
                                                    </span>
                                                </span>
                                            </th>
                                            <th className="sort-header" onClick={() => toggleSort('action')}>
                                                <span className="sort-header-inner">
                                                    <span>Action<br />Executed</span>
                                                    <span className={`sort-indicator${sortBy === 'action' ? ' is-active' : ''}`} aria-hidden="true">
                                                        {sortBy === 'action' && sortDir === 'desc' ? '▼' : '▲'}
                                                    </span>
                                                </span>
                                            </th>
                                            <th className="sort-header" onClick={() => toggleSort('module')}>
                                                <span className="sort-header-inner">
                                                    <span>Target<br />Module</span>
                                                    <span className={`sort-indicator${sortBy === 'module' ? ' is-active' : ''}`} aria-hidden="true">
                                                        {sortBy === 'module' && sortDir === 'desc' ? '▼' : '▲'}
                                                    </span>
                                                </span>
                                            </th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {sortedLogs.map((item) => (
                                            <tr key={item.id} className="row-clickable" onClick={() => setDetail(item)}>
                                                <td className="txn-date">{item.timestamp || item.created_at_human}</td>
                                                <td><strong>{highlight(item.user_name, search)}</strong></td>
                                                <td>{highlight(cleanDisplayText(item.description || item.action_label), search)}</td>
                                                <td><span className="pill pill-info">{highlight(item.module, search)}</span></td>
                                                <td className="actions-cell">
                                                    <button
                                                        type="button"
                                                        className="btn btn-ghost btn-sm"
                                                        onClick={(e) => {
                                                            e.stopPropagation();
                                                            setDetail(item);
                                                        }}
                                                    >
                                                        View
                                                    </button>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>

                                {logs.length === 0 && (
                                    <div className="table-empty table-empty-solid">
                                        <span className="table-empty-icon" aria-hidden="true">
                                            <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" strokeWidth="1.5" strokeLinecap="round" strokeLinejoin="round">
                                                <circle cx="11" cy="11" r="8" />
                                                <path d="M21 21l-4.35-4.35" />
                                            </svg>
                                        </span>
                                        <p className="table-empty-title">
                                            {hasActiveFilters ? 'No matching audit entries' : 'No audit logs yet'}
                                        </p>
                                        <p className="table-empty-sub">
                                            {hasActiveFilters
                                                ? 'Try widening your date range or clearing the filters.'
                                                : 'System actions across products, stock, categories, suppliers, and accounts will appear here.'}
                                        </p>
                                    </div>
                                )}
                            </div>
                        </div>

                        {total > 0 && (
                            <div className="pagination">
                                <button
                                    type="button"
                                    className="btn btn-ghost btn-sm page-btn"
                                    disabled={page <= 1}
                                    onClick={() => setPage((p) => Math.max(1, p - 1))}
                                    aria-label="Previous page"
                                >
                                    <svg className="page-chevron" viewBox="0 0 24 24" width="16" height="16" aria-hidden="true">
                                        <path d="M15 18l-6-6 6-6" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" />
                                    </svg>
                                </button>
                                <span className="page-count">{page}</span>
                                <button
                                    type="button"
                                    className="btn btn-ghost btn-sm page-btn"
                                    disabled={page >= lastPage}
                                    onClick={() => setPage((p) => Math.min(lastPage, p + 1))}
                                    aria-label="Next page"
                                >
                                    <svg className="page-chevron" viewBox="0 0 24 24" width="16" height="16" aria-hidden="true">
                                        <path d="M9 18l6-6-6-6" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" />
                                    </svg>
                                </button>
                                <span className="page-detail">
                                    {Math.min(page * PER_PAGE, total)} of {total}
                                </span>
                            </div>
                        )}
                    </section>
                </div>
            )}

            {exportModalOpen && (
                <Modal
                    title="Export Audit Logs (Excel)"
                    description="Choose the date range to include in your Excel report."
                    loading={exporting}
                    onClose={() => { if (!exporting) setExportModalOpen(false); }}
                >
                    <form className="form" onSubmit={handleExportExcel} noValidate>
                        {exportModalError && (
                            <div className="alert alert-error" role="alert"><span>{exportModalError}</span></div>
                        )}
                        <div className="field">
                            <label htmlFor="audit-export-range">Date range</label>
                            <select
                                id="audit-export-range"
                                value={exportRange}
                                disabled={exporting}
                                onChange={(e) => handleExportRangeChange(e.target.value)}
                            >
                                <option value="all">All audit logs</option>
                                <option value="1d">Last 24 hours</option>
                                <option value="1w">Last 7 days</option>
                                <option value="1m">Last 30 days</option>
                                <option value="custom">Custom date range</option>
                            </select>
                        </div>

                        {exportRange === 'custom' && (
                            <div className="field-row">
                                <div className="field">
                                    <label htmlFor="audit-export-from">From date</label>
                                    <input
                                        id="audit-export-from"
                                        type="date"
                                        value={exportFrom}
                                        max={exportTo || undefined}
                                        disabled={exporting}
                                        onChange={(e) => {
                                            setExportFrom(e.target.value);
                                            setExportModalError(null);
                                        }}
                                    />
                                </div>
                                <div className="field">
                                    <label htmlFor="audit-export-to">To date</label>
                                    <input
                                        id="audit-export-to"
                                        type="date"
                                        value={exportTo}
                                        min={exportFrom || undefined}
                                        disabled={exporting}
                                        onChange={(e) => {
                                            setExportTo(e.target.value);
                                            setExportModalError(null);
                                        }}
                                    />
                                </div>
                            </div>
                        )}

                        <div className="modal-actions modal-actions-center">
                            <button
                                type="button"
                                className="btn btn-ghost"
                                disabled={exporting}
                                onClick={() => setExportModalOpen(false)}
                            >
                                Cancel
                            </button>
                            <button type="submit" className="btn btn-primary" disabled={exporting}>
                                {exporting ? 'Exporting…' : 'Download Excel'}
                            </button>
                        </div>
                    </form>
                </Modal>
            )}

            {retentionOpen && (
                <Modal
                    title="Audit Log Auto-Delete"
                    titleIcon={MODAL_INFO_ICON}
                    titleTip="Automatically clean up old audit log entries after a chosen number of days or on a specific cutoff date."
                    loading={savingRetention}
                    onClose={() => !savingRetention && setRetentionOpen(false)}
                >
                    <div className="form">
                        <div className="dev-switch-row">
                            <div>
                                <strong className="label-with-tip">
                                    Enable auto-delete
                                    <InfoTip text="Turn this on to automatically remove older audit logs using the retention rule below." />
                                </strong>
                                <small>
                                    {retentionDraft.enabled
                                        ? 'Automatic deletion is turned on.'
                                        : 'Automatic deletion is turned off.'}
                                </small>
                            </div>
                            <button
                                type="button"
                                role="switch"
                                aria-checked={retentionDraft.enabled}
                                aria-label="Toggle Audit Log Auto-Delete"
                                className={`dev-switch${retentionDraft.enabled ? ' is-on' : ''}`}
                                disabled={savingRetention}
                                onClick={() => setRetentionDraft((cur) => ({ ...cur, enabled: !cur.enabled }))}
                            />
                        </div>

                        <div className="field">
                            <span className="field-label label-with-tip">
                                Retention rule
                                <InfoTip text="Choose whether to delete logs after a set number of days (By days) or delete all logs recorded on or before a chosen calendar date (By cutoff date)." />
                            </span>
                            <div className="payment-mode-tabs" role="tablist">
                                <button
                                    type="button"
                                    role="tab"
                                    aria-selected={retentionDraft.mode === 'days'}
                                    className={`payment-mode-tab${retentionDraft.mode === 'days' ? ' is-active' : ''}`}
                                    disabled={savingRetention}
                                    onClick={() => setRetentionDraft((cur) => ({ ...cur, mode: 'days' }))}
                                >
                                    By days
                                </button>
                                <button
                                    type="button"
                                    role="tab"
                                    aria-selected={retentionDraft.mode === 'date'}
                                    className={`payment-mode-tab${retentionDraft.mode === 'date' ? ' is-active' : ''}`}
                                    disabled={savingRetention}
                                    onClick={() => setRetentionDraft((cur) => ({ ...cur, mode: 'date' }))}
                                >
                                    By cutoff date
                                </button>
                            </div>
                        </div>

                        {retentionDraft.mode === 'days' ? (
                            <label className="field">
                                <span className="field-label label-with-tip">
                                    Delete logs older than (days) <span className="text-danger">*</span>
                                    <InfoTip text="Any audit log older than the selected number of days will be automatically removed." />
                                </span>
                                <select
                                    value={String(retentionDraft.retention_days)}
                                    disabled={savingRetention}
                                    onChange={(e) => setRetentionDraft((cur) => ({ ...cur, retention_days: Number(e.target.value) }))}
                                >
                                    <option value="7">7 days</option>
                                    <option value="14">14 days</option>
                                    <option value="30">30 days</option>
                                    <option value="60">60 days</option>
                                    <option value="90">90 days</option>
                                    <option value="180">180 days</option>
                                    <option value="365">365 days (1 year)</option>
                                </select>
                            </label>
                        ) : (
                            <label className="field">
                                <span className="field-label label-with-tip">
                                    Delete logs created on or before <span className="text-danger">*</span>
                                    <InfoTip text="All audit logs recorded on or before this calendar date will be removed when cleanup runs." />
                                </span>
                                <input
                                    type="date"
                                    value={retentionDraft.delete_before_date}
                                    disabled={savingRetention}
                                    onChange={(e) => setRetentionDraft((cur) => ({ ...cur, delete_before_date: e.target.value }))}
                                />
                            </label>
                        )}

                        {retentionPending > 0 && (
                            <div className="settings-info-box">
                                <p>
                                    Currently <strong>{retentionPending}</strong> audit log(s) match the saved cutoff.
                                </p>
                            </div>
                        )}

                        {retentionError && (
                            <p className="text-danger" style={{ fontSize: '13px', margin: 0 }}>{retentionError}</p>
                        )}

                        <div className="modal-actions modal-actions-center">
                            <button
                                type="button"
                                className="btn btn-ghost"
                                disabled={savingRetention}
                                onClick={() => setRetentionOpen(false)}
                            >
                                Cancel
                            </button>
                            <button
                                type="button"
                                className="btn btn-ghost"
                                disabled={savingRetention}
                                onClick={() => handleSaveRetention(true)}
                            >
                                {savingRetention ? 'Running…' : 'Save & Delete Now'}
                            </button>
                            <button
                                type="button"
                                className="btn btn-primary"
                                disabled={savingRetention}
                                onClick={() => handleSaveRetention(false)}
                            >
                                {savingRetention ? 'Saving…' : 'Save Policy'}
                            </button>
                        </div>
                    </div>
                </Modal>
            )}

            {detail && (
                <Modal
                    onClose={() => setDetail(null)}
                    noClose
                    title={
                        <span className="activity-detail-title">
                            <span className="activity-detail-infoicon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                                    <circle cx="12" cy="12" r="9" />
                                    <path d="M12 8h.01M11 12h1v4h1" />
                                </svg>
                            </span>
                            <span>Audit entry details</span>
                        </span>
                    }
                    className="modal-activity"
                >
                    <dl className="activity-detail-list">
                        <div className="activity-detail-item">
                            <dt>Action</dt>
                            <dd>{detail.action_label}</dd>
                        </div>
                        <div className="activity-detail-item">
                            <dt>Module</dt>
                            <dd><span className="pill pill-info">{detail.module}</span></dd>
                        </div>
                        <div className="activity-detail-item">
                            <dt>User</dt>
                            <dd>
                                {detail.user_name}
                                {detail.user_role && <span className="activity-role">{detail.user_role}</span>}
                            </dd>
                        </div>
                        <div className="activity-detail-item">
                            <dt>Timestamp</dt>
                            <dd>{detail.timestamp}</dd>
                        </div>
                        {detail.subject_name && (
                            <div className="activity-detail-item">
                                <dt>Target</dt>
                                <dd>{cleanDisplayText(detail.subject_name)}</dd>
                            </div>
                        )}
                        <div className="activity-detail-item">
                            <dt>Summary</dt>
                            <dd>{cleanDisplayText(detail.description)}</dd>
                        </div>
                        {activityChanges(detail).length > 0 && (
                            <div className="activity-detail-item">
                                <dt>Changes made</dt>
                                <dd>
                                    <ul className="activity-detail-changes">
                                        {activityChanges(detail).map((line, i) => (
                                            <li key={i}>{line}</li>
                                        ))}
                                    </ul>
                                </dd>
                            </div>
                        )}
                    </dl>
                    <div className="modal-actions modal-actions-center">
                        <button type="button" className="btn btn-ghost" onClick={() => setDetail(null)}>
                            Close
                        </button>
                    </div>
                </Modal>
            )}
        </div>
    );
}
