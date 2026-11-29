import { useEffect, useRef, useState } from 'react';
import Modal from './Modal.jsx';
import { Alert } from './Feedback.jsx';
import { SAMPLE_DATA_CATALOG } from '../lib/sampleDataCatalog.js';

/**
 * Large preview-and-select modal for adding sample data on any admin page.
 * Displays a "Select all" checkbox followed by the 7 realistic sample records
 * in a preview table so the admin can pick any subset (1..7) to insert.
 */
export default function SampleDataModal({
    open,
    catalogKey,
    title,
    description,
    loading = false,
    error = null,
    onConfirm,
    onCancel,
}) {
    const config = SAMPLE_DATA_CATALOG[catalogKey];
    const items = config?.items ?? [];
    const columns = config?.columns ?? [];

    const [selected, setSelected] = useState([]);
    const selectAllRef = useRef(null);

    useEffect(() => {
        if (open) {
            setSelected([]);
        }
    }, [open, catalogKey]);

    const allSelected = items.length > 0 && selected.length === items.length;
    const someSelected = selected.length > 0 && selected.length < items.length;

    useEffect(() => {
        if (selectAllRef.current) {
            selectAllRef.current.indeterminate = someSelected;
        }
    }, [someSelected]);

    function toggleAll() {
        if (allSelected) {
            setSelected([]);
        } else {
            setSelected(items.map((_, idx) => idx));
        }
    }

    function toggleOne(idx) {
        setSelected((prev) =>
            prev.includes(idx)
                ? prev.filter((item) => item !== idx)
                : [...prev, idx].sort((a, b) => a - b),
        );
    }

    function handleSubmit(event) {
        event.preventDefault();
        if (loading || selected.length === 0) return;
        onConfirm?.(selected);
    }

    if (!open || !config) return null;

    return (
        <Modal
            onClose={loading ? undefined : onCancel}
            title={title ?? config.title}
            description={description ?? config.description}
            className={`modal-sample-data${catalogKey === 'products' ? ' modal-sample-products' : ''}`}
        >
            <form className="form" onSubmit={handleSubmit}>
                {error && <Alert tone="error">{error}</Alert>}

                <div className="sample-select-toolbar">
                    <label className="sample-select-all">
                        <input
                            ref={selectAllRef}
                            type="checkbox"
                            className="sample-checkbox"
                            checked={allSelected}
                            disabled={loading}
                            onChange={toggleAll}
                        />
                        <span>Select all ({items.length})</span>
                    </label>
                    <span className="muted sample-select-count">
                        {selected.length} of {items.length} selected
                    </span>
                </div>

                <div className="table-shell sample-preview-shell">
                    <div className="table-wrap">
                        <table className="table sample-preview-table">
                            <thead>
                                <tr>
                                    <th className="sample-check-col" aria-label="Select row" />
                                    {columns.map((col) => (
                                        <th key={col.key}>{col.label}</th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {items.map((item, idx) => {
                                    const checked = selected.includes(idx);
                                    return (
                                        <tr
                                            key={idx}
                                            className={`row-clickable${checked ? ' is-selected' : ''}`}
                                            onClick={() => {
                                                if (!loading) toggleOne(idx);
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
                                                    disabled={loading}
                                                    aria-label={`Select ${item[columns[0]?.key] ?? `sample ${idx + 1}`}`}
                                                    onChange={() => toggleOne(idx)}
                                                />
                                            </td>
                                            {columns.map((col) => {
                                                const value = item[col.key];
                                                if (col.pill) {
                                                    return (
                                                        <td key={col.key}>
                                                            <span className={`pill ${col.pill(item)}`}>
                                                                {value}
                                                            </span>
                                                        </td>
                                                    );
                                                }
                                                if (col.bold) {
                                                    return (
                                                        <td key={col.key}>
                                                            <strong>{value}</strong>
                                                        </td>
                                                    );
                                                }
                                                if (col.mono) {
                                                    return (
                                                        <td key={col.key} className="mono">
                                                            {value}
                                                        </td>
                                                    );
                                                }
                                                return <td key={col.key}>{value}</td>;
                                            })}
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                </div>

                <div className="modal-actions modal-actions-center">
                    <button
                        type="button"
                        className="btn btn-ghost"
                        disabled={loading}
                        onClick={onCancel}
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        className="btn btn-primary"
                        disabled={loading || selected.length === 0}
                    >
                        {loading
                            ? 'Adding…'
                            : selected.length > 0
                                ? `Add sample data (${selected.length})`
                                : 'Add sample data'}
                    </button>
                </div>
            </form>
        </Modal>
    );
}
