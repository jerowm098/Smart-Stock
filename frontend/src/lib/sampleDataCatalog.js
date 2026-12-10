// Preview definitions for the 7 selectable sample records per admin module.
// Each array matches the exact index order (0..6) of its corresponding backend
// `seed()` controller endpoint so selecting any subset inserts those exact rows.

function productStatusPill(row) {
    if (row.status === 'In stock') return 'pill-ok';
    if (row.status === 'Low stock') return 'pill-warn';
    return 'pill-danger';
}

export const SAMPLE_DATA_CATALOG = {
    products: {
        title: 'Add Sample Products',
        description: 'Select one or more realistic hardware items below to add to your inventory.',
        columns: [
            { key: 'name', label: 'Product', bold: true },
            { key: 'category', label: 'Category' },
            { key: 'price', label: 'Price' },
            { key: 'stock', label: 'Stock' },
            { key: 'unit', label: 'Unit' },
            { key: 'reorder', label: 'Reorder At' },
            { key: 'status', label: 'Status', pill: productStatusPill },
        ],
        items: [
            { name: 'Claw Hammer 16oz', category: 'Hand Tools', price: '₱245.00', stock: '24', unit: 'piece', reorder: '10', status: 'In stock' },
            { name: 'Portland Cement 40kg', category: 'Building Materials', price: '₱260.00', stock: '45', unit: 'sack', reorder: '15', status: 'In stock' },
            { name: 'Latex Paint White 4L', category: 'Paints & Coatings', price: '₱680.00', stock: '4', unit: 'gallon', reorder: '8', status: 'Low stock' },
            { name: 'PVC Pipe 1/2in 3m', category: 'Plumbing', price: '₱95.00', stock: '0', unit: 'piece', reorder: '12', status: 'Out of stock' },
            { name: 'THHN Wire 12 AWG', category: 'Electrical', price: '₱38.00', stock: '80', unit: 'meter', reorder: '25', status: 'In stock' },
            { name: 'Common Wire Nails 2in', category: 'Fasteners', price: '₱85.00', stock: '0', unit: 'kilogram', reorder: '10', status: 'Out of stock' },
            { name: 'Cordless Drill 18V', category: 'Power Tools', price: '₱1,850.00', stock: '3', unit: 'piece', reorder: '5', status: 'Low stock' },
            { name: 'Angle Grinder 4in', category: 'Power Tools', price: '₱1,450.00', stock: '2', unit: 'piece', reorder: '0', status: 'Defect' },
            { name: 'Steel Measuring Tape 5m', category: 'Hand Tools', price: '₱185.00', stock: '12', unit: 'piece', reorder: '6', status: 'Deactivated' },
            { name: 'Marine Plywood 1/2in', category: 'Building Materials', price: '₱920.00', stock: '18', unit: 'piece', reorder: '8', status: 'Inactive supplier' },
        ],
    },

    categories: {
        title: 'Add Sample Categories',
        description: 'Select one or more hardware categories below to add to your catalog.',
        columns: [
            { key: 'name', label: 'Category', bold: true },
            { key: 'description', label: 'Description' },
            { key: 'status', label: 'Status', pill: () => 'pill-ok' },
        ],
        items: [
            { name: 'Hand Tools', description: 'Manual carpentry and workshop hand tools.', status: 'Active' },
            { name: 'Building Materials', description: 'Cement, lumber, aggregates, and structural supplies.', status: 'Active' },
            { name: 'Paints & Coatings', description: 'Interior and exterior paints, primers, rollers, and brushes.', status: 'Active' },
            { name: 'Plumbing', description: 'PVC pipes, fittings, valves, and sealants.', status: 'Active' },
            { name: 'Electrical', description: 'Wires, conduits, switches, breakers, and lighting.', status: 'Active' },
            { name: 'Fasteners', description: 'Nails, screws, bolts, anchors, and washers.', status: 'Active' },
            { name: 'Power Tools', description: 'Cordless drills, grinders, saws, and electric equipment.', status: 'Active' },
        ],
    },

    suppliers: {
        title: 'Add Sample Suppliers',
        description: 'Select one or more hardware suppliers below to add to your directory.',
        columns: [
            { key: 'name', label: 'Supplier', bold: true },
            { key: 'contact_person', label: 'Contact Person' },
            { key: 'phone', label: 'Phone' },
            { key: 'email', label: 'Email' },
            { key: 'status', label: 'Status', pill: () => 'pill-ok' },
        ],
        items: [
            { name: 'Metro Hardware Trading', contact_person: 'Ramon Reyes', phone: '0917-555-0101', email: 'sales@metrohardware.ph', status: 'Active' },
            { name: 'BuildRight Supply Corp.', contact_person: 'Elena Cruz', phone: '0918-555-0102', email: 'orders@buildright.ph', status: 'Active' },
            { name: 'PrimeCoat & Electrical Co.', contact_person: 'Marco Santos', phone: '0919-555-0103', email: 'dispatch@primecoat.ph', status: 'Active' },
            { name: 'FlowLine Plumbing Depot', contact_person: 'Liza Mendoza', phone: '0920-555-0104', email: 'supply@flowline.ph', status: 'Active' },
            { name: 'VoltEdge Electrical Supplies', contact_person: 'Carlos Villanueva', phone: '0921-555-0105', email: 'sales@voltedge.ph', status: 'Active' },
            { name: 'SteelGrip Fasteners Inc.', contact_person: 'Grace Bautista', phone: '0922-555-0106', email: 'orders@steelgrip.ph', status: 'Active' },
            { name: 'Apex Power Tools Distribution', contact_person: 'Dennis Aquino', phone: '0923-555-0107', email: 'support@apexpowertools.ph', status: 'Active' },
        ],
    },

    transactions: {
        title: 'Add Sample Transactions',
        description: 'Select one or more POS sales transactions below to add to your records.',
        columns: [
            { key: 'label', label: 'Sale Record', bold: true },
            { key: 'channel', label: 'Type', pill: (row) => (row.channel === 'Admin POS' ? 'pill-info' : 'pill-neutral') },
            { key: 'qty', label: 'Items' },
            { key: 'total', label: 'Base Total' },
            { key: 'status', label: 'Status', pill: () => 'pill-ok' },
            { key: 'timing', label: 'Recorded' },
        ],
        items: [
            { label: 'POS Checkout #1', channel: 'Admin POS', qty: '1 item', total: '₱150.00', status: 'Completed', timing: '~17 mins ago' },
            { label: 'POS Checkout #2', channel: 'Cashier POS', qty: '2 items', total: '₱245.00', status: 'Completed', timing: '~2 hrs ago' },
            { label: 'POS Checkout #3', channel: 'Admin POS', qty: '3 items', total: '₱380.00', status: 'Completed', timing: '1 day ago' },
            { label: 'POS Checkout #4', channel: 'Cashier POS', qty: '1 item', total: '₱120.00', status: 'Completed', timing: '2 days ago' },
            { label: 'POS Checkout #5', channel: 'Admin POS', qty: '2 items', total: '₱540.00', status: 'Completed', timing: '3 days ago (Expired)' },
            { label: 'POS Checkout #6', channel: 'Cashier POS', qty: '3 items', total: '₱290.00', status: 'Completed', timing: '4 days ago (Expired)' },
            { label: 'POS Checkout #7', channel: 'Admin POS', qty: '1 item', total: '₱460.00', status: 'Completed', timing: '5 days ago (Expired)' },
        ],
    },

    orderSuggestions: {
        title: 'Add Sample Order Suggestions',
        description: 'Select one or more restock suggestions below to add to your active forecast.',
        columns: [
            { key: 'product', label: 'Product', bold: true },
            { key: 'urgency', label: 'Urgency', pill: (row) => (row.urgency === 'Critical' ? 'pill-danger' : 'pill-warn') },
            { key: 'status', label: 'Status', pill: () => 'pill-info' },
            { key: 'avg_daily', label: 'Avg / Day' },
            { key: 'suggested_qty', label: 'Suggested Qty' },
            { key: 'reason', label: 'Reason' },
        ],
        items: [
            { product: 'Claw Hammer 16oz', urgency: 'Critical', status: 'Active', avg_daily: '4.2', suggested_qty: '30', reason: 'Under 2 days of supply left at current sales velocity.' },
            { product: 'Portland Cement 40kg', urgency: 'Critical', status: 'Active', avg_daily: '3.5', suggested_qty: '25', reason: 'Projected stockout within 3 days at current demand.' },
            { product: 'Latex Paint White 4L', urgency: 'Critical', status: 'Active', avg_daily: '2.8', suggested_qty: '20', reason: 'Stock is at or below the configured reorder threshold.' },
            { product: 'PVC Pipe 1/2in 3m', urgency: 'Low', status: 'Active', avg_daily: '2.1', suggested_qty: '18', reason: 'Stock is below the 7-day reorder point based on recent POS demand.' },
            { product: 'THHN Wire 12 AWG', urgency: 'Low', status: 'Active', avg_daily: '1.6', suggested_qty: '15', reason: 'Below safety stock buffer; top-up restores 30-day supply.' },
            { product: 'Common Wire Nails 2in', urgency: 'Low', status: 'Active', avg_daily: '1.1', suggested_qty: '12', reason: 'Moderate sales pace; restock recommended before next week.' },
            { product: 'Cordless Drill 18V', urgency: 'Low', status: 'Active', avg_daily: '0.7', suggested_qty: '10', reason: 'Flagged below reorder point; top-up restores 30-day coverage.' },
        ],
    },

    users: {
        title: 'Add Sample Users',
        description: 'Select one or more user accounts below to add (default password: 123456).',
        columns: [
            { key: 'name', label: 'Full Name', bold: true },
            { key: 'username', label: 'Username', mono: true },
            { key: 'email', label: 'Email' },
            { key: 'role', label: 'Role', pill: (row) => (row.role === 'admin' ? 'pill-info' : 'pill-neutral') },
            { key: 'status', label: 'Status', pill: () => 'pill-ok' },
        ],
        items: [
            { name: 'Maria Santos', username: 'msantos', email: 'msantos@gmail.com', role: 'cashier', status: 'Active' },
            { name: 'Juan Dela Cruz', username: 'jdelacruz', email: 'jdelacruz@gmail.com', role: 'cashier', status: 'Active' },
            { name: 'Ana Reyes', username: 'areyes', email: 'areyes@gmail.com', role: 'cashier', status: 'Active' },
            { name: 'Carlo Mendoza', username: 'cmendoza', email: 'cmendoza@gmail.com', role: 'cashier', status: 'Active' },
            { name: 'Liza Bautista', username: 'lbautista', email: 'lbautista@gmail.com', role: 'cashier', status: 'Active' },
            { name: 'Mark Villanueva', username: 'mvillanueva', email: 'mvillanueva@gmail.com', role: 'admin', status: 'Active' },
            { name: 'Grace Navarro', username: 'gnavarro', email: 'gnavarro@gmail.com', role: 'admin', status: 'Active' },
        ],
    },

    backups: {
        title: 'Add Sample Backups',
        description: 'Select one or more database backup snapshots below to add to your backup list.',
        columns: [
            { key: 'name', label: 'Snapshot', bold: true },
            { key: 'format', label: 'Format' },
            { key: 'scope', label: 'Scope' },
            { key: 'status', label: 'Status', pill: () => 'pill-ok' },
            { key: 'timing', label: 'Timestamp' },
        ],
        items: [
            { name: 'Database Snapshot #1', format: 'JSON Dump', scope: 'All tables', status: 'Ready', timing: '6 mins ago' },
            { name: 'Database Snapshot #2', format: 'JSON Dump', scope: 'All tables', status: 'Ready', timing: '5 mins ago' },
            { name: 'Database Snapshot #3', format: 'JSON Dump', scope: 'All tables', status: 'Ready', timing: '4 mins ago' },
            { name: 'Database Snapshot #4', format: 'JSON Dump', scope: 'All tables', status: 'Ready', timing: '3 mins ago' },
            { name: 'Database Snapshot #5', format: 'JSON Dump', scope: 'All tables', status: 'Ready', timing: '2 mins ago' },
            { name: 'Database Snapshot #6', format: 'JSON Dump', scope: 'All tables', status: 'Ready', timing: '1 min ago' },
            { name: 'Database Snapshot #7', format: 'JSON Dump', scope: 'All tables', status: 'Ready', timing: 'Just now' },
        ],
    },
};
