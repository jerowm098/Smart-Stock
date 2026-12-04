import { useCallback, useEffect, useMemo, useState } from 'react';
import { usePageLoadbar } from '../../components/PageLoadbar.jsx';
import { Link, useNavigate } from 'react-router-dom';
import Modal, { MODAL_INFO_ICON } from '../../components/Modal.jsx';
import { get } from '../../lib/api.js';
import { formatPeso } from '../../lib/format.js';

// Restock Suggestions pager: 5 rows per page (same compact chevron pager as
// the Products / Transactions / Stock Inventory tables).
const SUGGESTIONS_PER_PAGE = 5;
const OVERVIEW_LIST_LIMIT = 5;

function formatNumericDate(value) {
    if (!value) return '—';
    const str = String(value).trim();
    if (/^\d{2}\/\d{2}\/\d{4}\s+\d{2}:\d{2}$/.test(str)) {
        return str;
    }
    const parsed = new Date(str);
    if (Number.isNaN(parsed.getTime())) {
        return str;
    }
    const mm = String(parsed.getMonth() + 1).padStart(2, '0');
    const dd = String(parsed.getDate()).padStart(2, '0');
    const yyyy = parsed.getFullYear();
    const hh = String(parsed.getHours()).padStart(2, '0');
    const min = String(parsed.getMinutes()).padStart(2, '0');
    return `${mm}/${dd}/${yyyy} ${hh}:${min}`;
}

const URGENCY_RANK = { critical: 0, low: 1 };

const SORT_FIELDS = {
    name: (s) => s.name,
    sku: (s) => s.sku,
    stock: (s) => Number(s.current_stock ?? 0),
    suggested_qty: (s) => Number(s.suggested_qty ?? 0),
    urgency: (s) => URGENCY_RANK[s.urgency] ?? 99,
};

export default function Dashboard() {
    const navigate = useNavigate();
    const [stats, setStats] = useState(null);
    const [suggestions, setSuggestions] = useState([]);
    const [revenueChart, setRevenueChart] = useState({ labels: [], values: [] });
    const [topProducts, setTopProducts] = useState([]);
    const [recentSales, setRecentSales] = useState([]);
    const [recentStockIns, setRecentStockIns] = useState([]);
    const [loading, setLoading] = useState(true);
    usePageLoadbar(loading);
    const [error, setError] = useState(null);
    const [sortBy, setSortBy] = useState(null);
    const [sortDir, setSortDir] = useState(null);
    const [page, setPage] = useState(1);
    const [detailModal, setDetailModal] = useState(null);

    const loadStats = useCallback(async (silent = false) => {
        try {
            if (!silent) setLoading(true);
            const [statsData, suggestData, chartData, topData, salesData, stockInsData] = await Promise.all([
                get('/api/dashboard/stats'),
                get('/api/dashboard/restock-suggestions', { status: 'active' }),
                get('/api/dashboard/revenue-chart').catch(() => ({ labels: [], values: [] })),
                get('/api/dashboard/top-products').catch(() => []),
                get('/api/dashboard/recent-sales').catch(() => []),
                get('/api/dashboard/recent-stockins').catch(() => []),
            ]);
            setStats(statsData);
            setSuggestions(suggestData.suggestions ?? []);
            setRevenueChart({
                labels: Array.isArray(chartData?.labels) ? chartData.labels : [],
                values: Array.isArray(chartData?.values) ? chartData.values.map(Number) : [],
            });
            setTopProducts(Array.isArray(topData) ? topData : []);
            setRecentSales(Array.isArray(salesData) ? salesData : []);
            setRecentStockIns(Array.isArray(stockInsData) ? stockInsData : []);
        } catch (err) {
            setError(err.message);
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => {
        loadStats();
    }, [loadStats]);

    /** Column sort: 1st click asc → 2nd desc → 3rd back to the default order. */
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

    const activeSuggestions = useMemo(
        () => suggestions.filter((s) => s.status === 'active'),
        [suggestions],
    );

    const sortedSuggestions = useMemo(() => {
        if (!sortBy) {
            return activeSuggestions;
        }

        const key = SORT_FIELDS[sortBy];
        if (!key) {
            return activeSuggestions;
        }

        const dir = sortDir === 'asc' ? 1 : -1;
        return [...activeSuggestions].sort((a, b) => {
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
    }, [activeSuggestions, sortBy, sortDir]);

    // Simple client-side pagination over the loaded suggestions (mirrors the
    // Products table). safePage clamps so a shorter list after a reload can
    // never strand the user past the last page.
    const lastPage = Math.max(1, Math.ceil(sortedSuggestions.length / SUGGESTIONS_PER_PAGE));
    const safePage = Math.min(page, lastPage);
    const pagedSuggestions = sortedSuggestions.slice(
        (safePage - 1) * SUGGESTIONS_PER_PAGE,
        safePage * SUGGESTIONS_PER_PAGE,
    );

    // Reset to the first page whenever fresh suggestions arrive or sort changes.
    useEffect(() => {
        setPage(1);
    }, [suggestions, sortBy, sortDir]);

    return (
        <section className="dashboard">
            {/* Permanent hero header (matches the Stock Inventory page): the
                hero stays put while the body loads and carries its own load
                bar — it is NOT part of the skeleton phase below. */}
            <section className="page-hero">
                <header className="page-head">
                    <div>
                        <h2>Dashboard</h2>
                        <p>Centralized overview of stock inventory and sales metrics.</p>
                    </div>
                </header>
            </section>

            {loading && (
                /* Loading phase: the hero above stays put while the body paints
                   skeletons mirroring the full Overview page — 4 stat cards,
                   Revenue Trend + Top-Selling Products, Restock Suggestions,
                   and Recent Sales + Recent Stock-Ins. */
                <div className="page-loading-phase" aria-busy="true" aria-live="polite">
                    <div className="stat-grid">
                        {[0, 1, 2, 3].map((i) => (
                            <article key={i} className="card stat skeleton-card">
                                <span className="skeleton skeleton-sm" />
                                <span className="skeleton skeleton-lg" />
                                <span className="skeleton skeleton-line skeleton-sm" />
                            </article>
                        ))}
                    </div>

                    <div className="dashboard-grid-2">
                        <section className="card padded">
                            <div className="filter-head">
                                <div>
                                    <span className="skeleton skeleton-lg" style={{ marginBottom: 8 }} />
                                    <span className="skeleton skeleton-line skeleton-sm" />
                                </div>
                            </div>
                            <div className="revenue-chart-wrap" aria-hidden="true" style={{ minHeight: 216, display: 'flex', alignItems: 'flex-end', gap: 6, padding: '16px 12px' }}>
                                {[35, 58, 42, 74, 52, 86, 60, 44, 68, 92, 55, 72].map((h, i) => (
                                    <span key={i} className="skeleton" style={{ flex: 1, height: `${h}%`, borderRadius: 4 }} />
                                ))}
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
                                            {[0, 1, 2].map((i) => (
                                                <th key={i}>
                                                    <span className="skeleton skeleton-line skeleton-sm" style={{ width: '70%' }} />
                                                </th>
                                            ))}
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {[0, 1, 2, 3, 4].map((r) => (
                                            <tr key={r}>
                                                {[0, 1, 2].map((c) => (
                                                    <td key={c}>
                                                        <span className="skeleton skeleton-line" style={{ width: c === 0 ? '85%' : '65%' }} />
                                                    </td>
                                                ))}
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </section>
                    </div>

                    <section className="card padded">
                        <div className="filter-head">
                            <div>
                                <span className="skeleton skeleton-lg" style={{ marginBottom: 8 }} />
                                <span className="skeleton skeleton-line skeleton-sm" />
                            </div>
                            <span className="skeleton" style={{ width: 34, height: 34, borderRadius: 8 }} />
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
                                    {[0, 1, 2, 3, 4].map((r) => (
                                        <tr key={r}>
                                            {[0, 1, 2, 3, 4].map((c) => (
                                                <td key={c}>
                                                    <span className="skeleton skeleton-line" style={{ width: c === 4 ? '62%' : '85%' }} />
                                                </td>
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

                    <div className="dashboard-grid-2">
                        {[0, 1].map((panel) => (
                            <section key={panel} className="card padded">
                                <div className="filter-head">
                                    <div>
                                        <span className="skeleton skeleton-lg" style={{ marginBottom: 8 }} />
                                        <span className="skeleton skeleton-line skeleton-sm" />
                                    </div>
                                    <span className="skeleton" style={{ width: 34, height: 34, borderRadius: 8 }} />
                                </div>
                                <div className="table-shell">
                                    <table className="table" aria-hidden="true">
                                        <thead>
                                            <tr>
                                                {[0, 1, 2].map((i) => (
                                                    <th key={i}>
                                                        <span className="skeleton skeleton-line skeleton-sm" style={{ width: '70%' }} />
                                                    </th>
                                                ))}
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {[0, 1, 2, 3, 4].map((r) => (
                                                <tr key={r}>
                                                    {[0, 1, 2].map((c) => (
                                                        <td key={c}>
                                                            <span className="skeleton skeleton-line" style={{ width: c === 0 ? '85%' : '65%' }} />
                                                        </td>
                                                    ))}
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            </section>
                        ))}
                    </div>
                </div>
            )}

            {error && (
                <section className="card padded">
                    <div className="alert alert-error" role="alert">
                        <span>{error}</span>
                    </div>
                </section>
            )}

            {!loading && !error && (
                <>
                    {/* 4 stat cards */}
                    <div className="stat-grid">
                        <button
                            type="button"
                            className="card stat stat-clickable"
                            onClick={() => navigate('/transactions')}
                        >
                            <span>Total Inventory Value</span>
                            <strong>{formatPeso(stats.total_revenue ?? 0)}</strong>
                            <small className="stat-hint">Total revenue from all sales.</small>
                        </button>
                        <button
                            type="button"
                            className="card stat stat-clickable"
                            onClick={() => navigate('/stock-in?tab=low')}
                        >
                            <span>Low Stock Items</span>
                            <strong className={stats.low_stock_count > 0 ? 'text-warn' : ''}>
                                {stats.low_stock_count ?? 0}
                            </strong>
                            <small className="stat-hint">At or below reorder threshold.</small>
                        </button>
                        <button
                            type="button"
                            className="card stat stat-clickable"
                            onClick={() => navigate('/transactions')}
                        >
                            <span>Recent Transactions</span>
                            <strong>{stats.total_sales ?? 0}</strong>
                            <small className="stat-hint">Completed sales transactions.</small>
                        </button>
                        <button
                            type="button"
                            className="card stat stat-clickable"
                            onClick={() => navigate('/order-suggestions')}
                        >
                            <span>Restock Suggestions</span>
                            <strong className={activeSuggestions.length > 0 ? 'text-warn' : ''}>
                                {activeSuggestions.length}
                            </strong>
                            <small className="stat-hint">Items due for restocking.</small>
                        </button>
                    </div>

                    {/* SS-190: Revenue Chart & Top-Selling Products */}
                    <div className="dashboard-grid-2">
                        <section className="card padded">
                            <div className="filter-head">
                                <div>
                                    <h3>Revenue Trend (30 Days)</h3>
                                    <p className="muted">Daily sales revenue over the last 30 days.</p>
                                </div>
                                <span className="pill pill-info">
                                    {formatPeso(revenueChart.values.reduce((sum, v) => sum + (Number(v) || 0), 0))}
                                </span>
                            </div>
                            {revenueChart.values.some((v) => v > 0) ? (
                                <div className="revenue-chart-wrap">
                                    {(() => {
                                        const vals = revenueChart.values;
                                        const labels = revenueChart.labels;
                                        const maxVal = Math.max(...vals, 1);
                                        const W = 520;
                                        const H = 180;
                                        const padX = 12;
                                        const padTop = 14;
                                        const padBottom = 26;
                                        const plotW = W - padX * 2;
                                        const plotH = H - padTop - padBottom;
                                        const barStep = plotW / Math.max(vals.length, 1);
                                        const barW = Math.max(4, barStep - 4);
                                        const tickIndices = [0, Math.floor(vals.length / 2), vals.length - 1];
                                        return (
                                            <svg viewBox={`0 0 ${W} ${H}`} className="revenue-chart-svg" role="img" aria-label="30-day revenue bar chart">
                                                {[0, 0.5, 1].map((ratio) => {
                                                    const y = padTop + plotH * (1 - ratio);
                                                    return (
                                                        <line
                                                            key={ratio}
                                                            x1={padX}
                                                            y1={y}
                                                            x2={W - padX}
                                                            y2={y}
                                                            className="revenue-chart-grid"
                                                        />
                                                    );
                                                })}
                                                {vals.map((val, idx) => {
                                                    const h = Math.max(val > 0 ? 4 : 0, (val / maxVal) * plotH);
                                                    const x = padX + idx * barStep + (barStep - barW) / 2;
                                                    const y = padTop + plotH - h;
                                                    return (
                                                        <rect
                                                            key={idx}
                                                            x={x}
                                                            y={y}
                                                            width={barW}
                                                            height={h}
                                                            rx="3"
                                                            className="revenue-chart-bar"
                                                        >
                                                            <title>{`${labels[idx] ?? ''}: ${formatPeso(val)}`}</title>
                                                        </rect>
                                                    );
                                                })}
                                                {tickIndices.map((idx) => (
                                                    labels[idx] ? (
                                                        <text
                                                            key={idx}
                                                            x={padX + idx * barStep + barStep / 2}
                                                            y={H - 6}
                                                            textAnchor={idx === 0 ? 'start' : idx === vals.length - 1 ? 'end' : 'middle'}
                                                            className="revenue-chart-label"
                                                        >
                                                            {labels[idx]}
                                                        </text>
                                                    ) : null
                                                ))}
                                            </svg>
                                        );
                                    })()}
                                </div>
                            ) : (
                                <div className="table-shell">
                                    <div className="table-empty table-empty-solid">
                                        <span className="table-empty-icon" aria-hidden="true">
                                            <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" strokeWidth="1.5" strokeLinecap="round" strokeLinejoin="round">
                                                <path d="M3 3v18h18" />
                                                <path d="M7 14l4-4 4 3 5-6" />
                                            </svg>
                                        </span>
                                        <p className="table-empty-title">No revenue data yet</p>
                                        <p className="table-empty-sub">Completed POS sales over the last 30 days will plot here.</p>
                                    </div>
                                </div>
                            )}
                        </section>

                        <section className="card padded">
                            <div className="filter-head">
                                <div>
                                    <h3>Top-Selling Products</h3>
                                    <p className="muted">Best sellers ranked by total units sold.</p>
                                </div>
                                <Link to="/products" className="icon-btn is-outlined" aria-label="View products" title="View products">
                                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                                        <path d="M7 17L17 7" />
                                        <path d="M7 7h10v10" />
                                    </svg>
                                </Link>
                            </div>
                            <div className="table-shell">
                                <div className="table-wrap">
                                    <table className="table">
                                        <thead>
                                            <tr>
                                                <th>Product</th>
                                                <th>Sold</th>
                                                <th>Revenue</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {topProducts.slice(0, OVERVIEW_LIST_LIMIT).map((p) => (
                                                <tr
                                                    key={p.id}
                                                    className="row-clickable"
                                                    onClick={() => setDetailModal({ type: 'top_product', item: p })}
                                                >
                                                    <td className="overview-ellipsis" title={p.name}><strong>{p.name}</strong></td>
                                                    <td>{p.total_qty}</td>
                                                    <td><strong>{formatPeso(p.total_revenue)}</strong></td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                    {topProducts.length === 0 && (
                                        <div className="table-empty table-empty-solid">
                                            <span className="table-empty-icon" aria-hidden="true">
                                                <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" strokeWidth="1.5" strokeLinecap="round" strokeLinejoin="round">
                                                    <path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z" />
                                                    <path d="m3.3 7 8.7 5 8.7-5" />
                                                    <path d="M12 22V12" />
                                                </svg>
                                            </span>
                                            <p className="table-empty-title">No product sales yet</p>
                                            <p className="table-empty-sub">Top-selling hardware items will rank here once sales are recorded.</p>
                                        </div>
                                    )}
                                </div>
                            </div>
                        </section>
                    </div>

                    {/* Restock suggestions widget */}
                    <section className="card padded">
                        <div className="filter-head">
                            <div>
                                <h3>Restock Suggestions</h3>
                                <p className="muted">Demand-based restocking recommendations.</p>
                            </div>
                            <Link
                                to="/order-suggestions"
                                className="icon-btn is-outlined"
                                aria-label="View all restock suggestions"
                                title="View all"
                            >
                                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                                    <path d="M7 17L17 7" />
                                    <path d="M7 7h10v10" />
                                </svg>
                            </Link>
                        </div>
                        <div className="table-shell">
                            <div className="table-wrap">
                                <table className="table">
                                    <thead>
                                        <tr>
                                            <th className="sort-header" onClick={() => toggleSort('name')}>
                                                Product
                                                <span className={`sort-indicator${sortBy === 'name' ? ' is-active' : ''}`} aria-hidden="true">
                                                    {sortBy === 'name' && sortDir === 'desc' ? '▼' : '▲'}
                                                </span>
                                            </th>
                                            <th className="sort-header" onClick={() => toggleSort('sku')}>
                                                SKU
                                                <span className={`sort-indicator${sortBy === 'sku' ? ' is-active' : ''}`} aria-hidden="true">
                                                    {sortBy === 'sku' && sortDir === 'desc' ? '▼' : '▲'}
                                                </span>
                                            </th>
                                            <th className="sort-header" onClick={() => toggleSort('stock')}>
                                                <span className="sort-header-inner">
                                                    <span>Current<br />Stock</span>
                                                    <span className={`sort-indicator${sortBy === 'stock' ? ' is-active' : ''}`} aria-hidden="true">
                                                        {sortBy === 'stock' && sortDir === 'desc' ? '▼' : '▲'}
                                                    </span>
                                                </span>
                                            </th>
                                            <th className="sort-header" onClick={() => toggleSort('suggested_qty')}>
                                                <span className="sort-header-inner">
                                                    <span>Suggested<br />Qty</span>
                                                    <span className={`sort-indicator${sortBy === 'suggested_qty' ? ' is-active' : ''}`} aria-hidden="true">
                                                        {sortBy === 'suggested_qty' && sortDir === 'desc' ? '▼' : '▲'}
                                                    </span>
                                                </span>
                                            </th>
                                            <th className="sort-header" onClick={() => toggleSort('urgency')}>
                                                Urgency
                                                <span className={`sort-indicator${sortBy === 'urgency' ? ' is-active' : ''}`} aria-hidden="true">
                                                    {sortBy === 'urgency' && sortDir === 'desc' ? '▼' : '▲'}
                                                </span>
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {pagedSuggestions.map((s) => (
                                            <tr
                                                key={s.id}
                                                className="row-clickable"
                                                onClick={() => setDetailModal({ type: 'suggestion', item: s })}
                                            >
                                                <td><strong>{s.name}</strong></td>
                                                <td className="mono">{s.sku}</td>
                                                <td>{s.current_stock}</td>
                                                <td>{s.suggested_qty}</td>
                                                <td>
                                                    <span
                                                        className={`urgency-badge ${
                                                            s.urgency === 'critical' ? 'is-critical' : 'is-low'
                                                        }`}
                                                    >
                                                        {s.urgency}
                                                    </span>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>

                                {activeSuggestions.length === 0 && (
                                    <div className="table-empty table-empty-solid">
                                        <span className="table-empty-icon" aria-hidden="true">
                                            <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" strokeWidth="1.5" strokeLinecap="round" strokeLinejoin="round">
                                                <path d="M9 12h6m-6 3.75h6M9 4.5h6M6.75 6.75h10.5a1.5 1.5 0 011.5 1.5v10.5a1.5 1.5 0 01-1.5 1.5H6.75a1.5 1.5 0 01-1.5-1.5V8.25a1.5 1.5 0 011.5-1.5z" />
                                            </svg>
                                        </span>
                                        <p className="table-empty-title">No restock suggestions yet</p>
                                        <p className="table-empty-sub">All products are above their reorder threshold right now.</p>
                                    </div>
                                )}
                            </div>
                        </div>

                        {activeSuggestions.length > 0 && (
                            <div className="pagination">
                                <button
                                    type="button"
                                    className="btn btn-ghost btn-sm page-btn"
                                    disabled={safePage <= 1}
                                    onClick={() => setPage((p) => Math.max(1, p - 1))}
                                    aria-label="Previous page"
                                >
                                    <svg className="page-chevron" viewBox="0 0 24 24" width="16" height="16" aria-hidden="true">
                                        <path d="M15 18l-6-6 6-6" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" />
                                    </svg>
                                </button>
                                <span className="page-count">{safePage}</span>
                                <button
                                    type="button"
                                    className="btn btn-ghost btn-sm page-btn"
                                    disabled={safePage >= lastPage}
                                    onClick={() => setPage((p) => Math.min(lastPage, p + 1))}
                                    aria-label="Next page"
                                >
                                    <svg className="page-chevron" viewBox="0 0 24 24" width="16" height="16" aria-hidden="true">
                                        <path d="M9 18l6-6-6-6" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" />
                                    </svg>
                                </button>
                                <span className="page-detail">
                                    {Math.min(safePage * SUGGESTIONS_PER_PAGE, activeSuggestions.length)} of {activeSuggestions.length}
                                </span>
                            </div>
                        )}
                    </section>

                    {/* SS-191: Recent Sales & Recent Stock-Ins Feeds */}
                    <div className="dashboard-grid-2">
                        <section className="card padded">
                            <div className="filter-head">
                                <div>
                                    <h3>Recent Sales</h3>
                                    <p className="muted">Latest items checked out through POS.</p>
                                </div>
                                <Link to="/transactions" className="icon-btn is-outlined" aria-label="View all transactions" title="View all transactions">
                                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                                        <path d="M7 17L17 7" />
                                        <path d="M7 7h10v10" />
                                    </svg>
                                </Link>
                            </div>
                            <div className="table-shell">
                                <div className="table-wrap">
                                    <table className="table">
                                        <thead>
                                            <tr>
                                                <th>Product</th>
                                                <th>Total</th>
                                                <th>Date</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {recentSales.slice(0, OVERVIEW_LIST_LIMIT).map((s) => (
                                                <tr
                                                    key={s.id}
                                                    className="row-clickable"
                                                    onClick={() => setDetailModal({ type: 'sale', item: s })}
                                                >
                                                    <td className="overview-ellipsis" title={s.product_name}><strong>{s.product_name}</strong></td>
                                                    <td><strong>{formatPeso(s.line_total)}</strong></td>
                                                    <td className="overview-date">{formatNumericDate(s.date)}</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                    {recentSales.length === 0 && (
                                        <div className="table-empty table-empty-solid">
                                            <span className="table-empty-icon" aria-hidden="true">
                                                <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" strokeWidth="1.5" strokeLinecap="round" strokeLinejoin="round">
                                                    <path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z" />
                                                    <path d="M8 7h8" />
                                                    <path d="M8 11h8" />
                                                    <path d="M8 15h5" />
                                                </svg>
                                            </span>
                                            <p className="table-empty-title">No recent sales</p>
                                            <p className="table-empty-sub">Completed POS checkouts will appear here.</p>
                                        </div>
                                    )}
                                </div>
                            </div>
                        </section>

                        <section className="card padded">
                            <div className="filter-head">
                                <div>
                                    <h3>Recent Stock-Ins</h3>
                                    <p className="muted">Latest incoming stock deliveries logged.</p>
                                </div>
                                <Link to="/stock-in" className="icon-btn is-outlined" aria-label="View stock inventory" title="View stock inventory">
                                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                                        <path d="M7 17L17 7" />
                                        <path d="M7 7h10v10" />
                                    </svg>
                                </Link>
                            </div>
                            <div className="table-shell">
                                <div className="table-wrap">
                                    <table className="table">
                                        <thead>
                                            <tr>
                                                <th>Product</th>
                                                <th>Supplier</th>
                                                <th>Date</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {recentStockIns.slice(0, OVERVIEW_LIST_LIMIT).map((si) => (
                                                <tr
                                                    key={si.id}
                                                    className="row-clickable"
                                                    onClick={() => setDetailModal({ type: 'stock_in', item: si })}
                                                >
                                                    <td className="overview-ellipsis" title={si.product_name}><strong>{si.product_name}</strong></td>
                                                    <td className="overview-ellipsis" title={si.supplier_name}>{si.supplier_name}</td>
                                                    <td className="overview-date">{formatNumericDate(si.date)}</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                    {recentStockIns.length === 0 && (
                                        <div className="table-empty table-empty-solid">
                                            <span className="table-empty-icon" aria-hidden="true">
                                                <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" strokeWidth="1.5" strokeLinecap="round" strokeLinejoin="round">
                                                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
                                                    <path d="M7 10l5 5 5-5" />
                                                    <path d="M12 15V3" />
                                                </svg>
                                            </span>
                                            <p className="table-empty-title">No recent stock-ins</p>
                                            <p className="table-empty-sub">Logged supplier deliveries will appear here.</p>
                                        </div>
                                    )}
                                </div>
                            </div>
                        </section>
                    </div>
                </>
            )}

            {detailModal && (
                <Modal
                    title={
                        detailModal.type === 'top_product'
                            ? 'Top-Selling Product Details'
                            : detailModal.type === 'sale'
                                ? 'Recent Sale Details'
                                : detailModal.type === 'stock_in'
                                    ? 'Recent Stock-In Details'
                                    : 'Restock Suggestion Details'
                    }
                    titleIcon={MODAL_INFO_ICON}
                    className="modal-detail-wide"
                    onClose={() => setDetailModal(null)}
                >
                    {detailModal.type === 'top_product' && (
                        <dl className="activity-detail-list detail-grid-2">
                            <div className="activity-detail-item">
                                <dt>Product</dt>
                                <dd><strong>{detailModal.item.name}</strong></dd>
                            </div>
                            <div className="activity-detail-item">
                                <dt>SKU</dt>
                                <dd className="mono">{detailModal.item.sku || '—'}</dd>
                            </div>
                            <div className="activity-detail-item">
                                <dt>Units Sold</dt>
                                <dd>{detailModal.item.total_qty}</dd>
                            </div>
                            <div className="activity-detail-item">
                                <dt>Total Revenue</dt>
                                <dd><strong>{formatPeso(detailModal.item.total_revenue)}</strong></dd>
                            </div>
                        </dl>
                    )}

                    {detailModal.type === 'sale' && (
                        <dl className="activity-detail-list detail-grid-2">
                            <div className="activity-detail-item">
                                <dt>Receipt</dt>
                                <dd className="mono">{detailModal.item.receipt_no || '—'}</dd>
                            </div>
                            <div className="activity-detail-item">
                                <dt>Type</dt>
                                <dd>
                                    <span className={`pill ${detailModal.item.channel === 'admin' ? 'pill-info' : 'pill-neutral'}`}>
                                        {detailModal.item.channel === 'admin' ? 'Admin POS' : 'Cashier POS'}
                                    </span>
                                </dd>
                            </div>
                            <div className="activity-detail-item">
                                <dt>Product</dt>
                                <dd><strong>{detailModal.item.product_name}</strong></dd>
                            </div>
                            <div className="activity-detail-item">
                                <dt>SKU</dt>
                                <dd className="mono">{detailModal.item.sku || '—'}</dd>
                            </div>
                            <div className="activity-detail-item">
                                <dt>Quantity</dt>
                                <dd>{detailModal.item.quantity}</dd>
                            </div>
                            <div className="activity-detail-item">
                                <dt>Unit Price</dt>
                                <dd>{formatPeso(detailModal.item.unit_price)}</dd>
                            </div>
                            <div className="activity-detail-item">
                                <dt>Total</dt>
                                <dd><strong>{formatPeso(detailModal.item.line_total)}</strong></dd>
                            </div>
                            <div className="activity-detail-item">
                                <dt>Date</dt>
                                <dd>{formatNumericDate(detailModal.item.date)}</dd>
                            </div>
                        </dl>
                    )}

                    {detailModal.type === 'stock_in' && (
                        <dl className="activity-detail-list detail-grid-2">
                            <div className="activity-detail-item">
                                <dt>Product</dt>
                                <dd><strong>{detailModal.item.product_name}</strong></dd>
                            </div>
                            <div className="activity-detail-item">
                                <dt>SKU</dt>
                                <dd className="mono">{detailModal.item.sku || '—'}</dd>
                            </div>
                            <div className="activity-detail-item">
                                <dt>Supplier</dt>
                                <dd>{detailModal.item.supplier_name || '—'}</dd>
                            </div>
                            <div className="activity-detail-item">
                                <dt>Quantity</dt>
                                <dd>+{detailModal.item.quantity} {detailModal.item.unit || ''}</dd>
                            </div>
                            <div className="activity-detail-item">
                                <dt>Logged By</dt>
                                <dd>{detailModal.item.staff_name || '—'}</dd>
                            </div>
                            <div className="activity-detail-item">
                                <dt>Date</dt>
                                <dd>{formatNumericDate(detailModal.item.date)}</dd>
                            </div>
                            {detailModal.item.note && (
                                <div className="activity-detail-item detail-span-2">
                                    <dt>Note</dt>
                                    <dd>{detailModal.item.note}</dd>
                                </div>
                            )}
                        </dl>
                    )}

                    {detailModal.type === 'suggestion' && (
                        <dl className="activity-detail-list detail-grid-2">
                            <div className="activity-detail-item">
                                <dt>Product</dt>
                                <dd><strong>{detailModal.item.name}</strong></dd>
                            </div>
                            <div className="activity-detail-item">
                                <dt>SKU</dt>
                                <dd className="mono">{detailModal.item.sku || '—'}</dd>
                            </div>
                            <div className="activity-detail-item">
                                <dt>Current Stock</dt>
                                <dd>{detailModal.item.current_stock}</dd>
                            </div>
                            <div className="activity-detail-item">
                                <dt>Suggested Qty</dt>
                                <dd><strong>{detailModal.item.suggested_qty}</strong></dd>
                            </div>
                            <div className="activity-detail-item">
                                <dt>Urgency</dt>
                                <dd>
                                    <span className={`urgency-badge ${detailModal.item.urgency === 'critical' ? 'is-critical' : 'is-low'}`}>
                                        {detailModal.item.urgency}
                                    </span>
                                </dd>
                            </div>
                            <div className="activity-detail-item">
                                <dt>Reorder Point</dt>
                                <dd>{detailModal.item.reorder_point ?? '—'}</dd>
                            </div>
                            {detailModal.item.reason && (
                                <div className="activity-detail-item detail-span-2">
                                    <dt>Reason</dt>
                                    <dd>{detailModal.item.reason}</dd>
                                </div>
                            )}
                        </dl>
                    )}

                    <div className="modal-actions modal-actions-center">
                        <button type="button" className="btn btn-ghost" onClick={() => setDetailModal(null)}>
                            Close
                        </button>
                    </div>
                </Modal>
            )}
        </section>
    );
}
