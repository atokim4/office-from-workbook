/** What each list and record shows. `wide` columns are left out on a phone. */
const STATUS = {
    jobs: ['quoted', 'booked', 'in progress', 'done', 'invoiced', 'cancelled'],
    quotes: ['draft', 'sent', 'accepted', 'declined'],
    invoices: ['issued', 'sent', 'unpaid', 'paid'],
};

export const lists = {
    customers: {
        title: 'Customers', one: 'customer', hint: 'Name, phone, email or postcode', name: (r) => r.name, canAdd: true,
        columns: [{ key: 'name', label: 'Name', main: true }, { key: 'contact', label: 'Contact', wide: true }, { key: 'phone', label: 'Phone', alt: 'mobile', number: true }, { key: 'postcode', label: 'Postcode', wide: true }],
        fields: [{ key: 'name', label: 'Name', required: true }, { key: 'contact', label: 'Contact' }, { key: 'phone', label: 'Phone', type: 'tel' }, { key: 'mobile', label: 'Mobile', type: 'tel' },
            { key: 'email', label: 'Email', type: 'email' }, { key: 'address', label: 'Address', type: 'long' }, { key: 'postcode', label: 'Postcode' }, { key: 'notes', label: 'Notes', type: 'long' }],
    },
    jobs: {
        title: 'Jobs', one: 'job', hint: 'Number, customer, work or site', name: (r) => `Job ${r.number}`, status: STATUS.jobs, canAdd: true,
        columns: [{ key: 'number', label: 'No.', number: true }, { key: 'title', label: 'Work', main: true, under: 'customer' }, { key: 'starts_on', label: 'Start', type: 'date', wide: true },
            { key: 'worker', label: 'Electrician', wide: true }, { key: 'price', label: 'Price', type: 'money', wide: true }, { key: 'status', label: 'Status', type: 'status' }],
        fields: [{ key: 'customer', label: 'Customer', link: 'customers', id: 'customer_id' }, { key: 'title', label: 'Work', required: true }, { key: 'site', label: 'Site' }, { key: 'starts_on', label: 'Start', type: 'date' }, { key: 'ends_on', label: 'Finish', type: 'date' },
            { key: 'status', label: 'Status', type: 'select', options: STATUS.jobs }, { key: 'staff_id', label: 'Electrician', type: 'staff', shown: 'worker' }, { key: 'price', label: 'Price', type: 'money' },
            { key: 'price_basis', label: 'The price is', type: 'select', options: ['net', 'gross', 'unstated'], words: { net: 'without VAT', gross: 'with VAT inside', unstated: 'not said' } }, { key: 'notes', label: 'Notes', type: 'long' }],
    },
    quotes: {
        title: 'Quotes', one: 'quote', hint: 'Number, customer or work', name: (r) => `Quote ${r.number}`, status: STATUS.quotes, canAdd: true,
        columns: [{ key: 'number', label: 'No.', number: true }, { key: 'title', label: 'Work', main: true, under: 'customer' }, { key: 'quoted_on', label: 'Date', type: 'date', wide: true },
            { key: 'gross', label: 'Total with VAT', type: 'money', wide: true }, { key: 'status', label: 'Status', type: 'status' }],
        fields: [{ key: 'customer', label: 'Customer', link: 'customers', id: 'customer_id' }, { key: 'title', label: 'Work', fixed: true }, { key: 'quoted_on', label: 'Date', type: 'date', fixed: true }, { key: 'net', label: 'Net', type: 'money', fixed: true },
            { key: 'vat', label: 'VAT', type: 'money', fixed: true }, { key: 'gross', label: 'Total with VAT', type: 'money', fixed: true }, { key: 'status', label: 'Status', type: 'select', options: STATUS.quotes },
            { key: 'job', label: 'Job', link: 'jobs', id: 'job_id' }, { key: 'notes', label: 'Notes', type: 'long' }],
    },
    invoices: {
        title: 'Invoices', one: 'invoice', hint: 'Number or customer', name: (r) => (r.number ? `${r.type === 'credit' ? 'Credit note' : 'Invoice'} ${r.number}` : 'Draft invoice'), status: [...STATUS.invoices, 'draft', 'void'], canAdd: true,
        columns: [{ key: 'number', label: 'No.', number: true, empty: 'draft' }, { key: 'customer', label: 'Customer', main: true }, { key: 'issued_on', label: 'Date', type: 'date', wide: true }, { key: 'due_on', label: 'Due', type: 'date', wide: true },
            { key: 'gross', label: 'Total', type: 'money' }, { key: 'status', label: 'Status', type: 'status', wide: true }],
        fields: [],
    },
    hours: {
        title: 'Hours', one: 'entry', many: 'entries', hint: 'Words in the notes', name: (r) => `${r.worker}, hours`,
        columns: [{ key: 'worked_on', label: 'Day', type: 'date' }, { key: 'worker', label: 'Who', main: true }, { key: 'job', label: 'Job', number: true, wide: true }, { key: 'notes', label: 'Notes', wide: true }, { key: 'seconds', label: 'Hours', type: 'hours' }],
        fields: [{ key: 'worker', label: 'Who', link: 'staff', id: 'staff_id' }, { key: 'worked_on', label: 'Day', type: 'date', fixed: true }, { key: 'seconds', label: 'Hours', type: 'hours', fixed: true }, { key: 'job', label: 'Job', link: 'jobs', id: 'job_id' }, { key: 'notes', label: 'Notes', fixed: true }],
        readOnly: true,
    },
    staff: {
        title: 'Staff', one: 'person', many: 'people', hint: 'Name or role', name: (r) => r.name,
        columns: [{ key: 'name', label: 'Name', main: true }, { key: 'role', label: 'Role' }, { key: 'mobile', label: 'Mobile', alt: 'phone', number: true, wide: true }, { key: 'rate', label: 'Hourly rate', type: 'money', ownerOnly: true }],
        fields: [{ key: 'name', label: 'Name', fixed: true }, { key: 'role', label: 'Role', fixed: true }, { key: 'mobile', label: 'Mobile', type: 'tel', fixed: true }, { key: 'phone', label: 'Phone', type: 'tel', fixed: true }, { key: 'email', label: 'Email', fixed: true },
            { key: 'rate', label: 'Hourly rate', type: 'money', fixed: true, ownerOnly: true }, { key: 'notes', label: 'Notes', fixed: true, ownerOnly: true }],
        readOnly: true,
    },
};
