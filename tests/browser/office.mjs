// A day in the seeded app: office, owner, field worker. Usage: office.mjs <address> <folder for pictures>
import { start } from './lib.mjs';

const [base, shots] = process.argv.slice(2);
const { open, shot, must, finish } = await start(base, shots);
const [office, small, tomasz] = await Promise.all([open('fern@larkmoor.example'), open('maeve@larkmoor.example', 390), open('tomasz@larkmoor.example', 390)]);
[office, small, tomasz].forEach((p) => p.on('dialog', (d) => d.accept()));

await office.getByText('Still to be paid').waitFor();
await Promise.all([shot(office, 'week-1280'), shot(small, 'week-390'), shot(tomasz, 'worker-390')]);
must(await office.getByRole('link', { name: 'Workbooks' }).count() === 0, 'the office has no link to workbooks');
must(!/£|price|quote|invoice/i.test(await tomasz.locator('main').textContent()), 'no price or invoice on the field worker\'s page');

// Quote to job to invoice
await office.goto('/quotes/new');
await office.getByLabel('Customer').fill('pennyw');
await office.getByRole('button', { name: /Pennywhistle Nursery/ }).click();
await office.getByLabel('Work').fill('Play room lights');
await office.getByLabel('Price without VAT').fill('1,250.03');
await office.getByText('£1,500.04').waitFor();
await shot(office, 'quote-new-1280');
await office.getByRole('button', { name: 'Add this quote' }).click();
await office.getByRole('button', { name: 'Accepted: make the job' }).click();
await office.getByRole('heading', { name: /^Job LJ-/ }).waitFor();
must(await office.getByText('£1,250.03').first().isVisible(), 'the accepted quote is a job with the same price');
await office.getByRole('button', { name: 'Edit' }).click();
await office.getByLabel('Status').selectOption('done');
await office.getByLabel('Electrician').selectOption({ label: 'Tomasz Wilk' });
await shot(office, 'job-edit-1280');
await office.getByRole('button', { name: 'Save' }).click();
await office.getByText('status booked → done').waitFor();
await shot(office, 'job-1280');
await office.getByRole('link', { name: 'Make an invoice' }).click();
await office.getByRole('button', { name: 'Add a line' }).click();
await office.getByLabel('Work or material').nth(1).fill('Certificate');
await office.getByLabel('Price each').nth(1).fill('35');
await shot(office, 'invoice-new-1280');
await office.setViewportSize({ width: 390, height: 844 });
await shot(office, 'invoice-new-390');
await office.setViewportSize({ width: 1280, height: 860 });
await office.getByRole('button', { name: 'Save the draft' }).click();
await office.getByRole('button', { name: 'Issue it' }).click();
await office.getByRole('heading', { name: /Invoice LE-0001/ }).waitFor();
must(await office.getByText('£1,542.04', { exact: true }).isVisible(), 'the invoice is issued as LE-0001, 1,285.03 and 257.01 VAT');
await shot(office, 'invoice-1280');
await office.getByRole('button', { name: 'Credit note' }).click();
await office.getByRole('link', { name: /credit note LC-0001/ }).click();
await office.getByText('Taken back').waitFor();
must(true, 'a credit note takes it back');

for (const list of ['jobs', 'customers', 'quotes', 'invoices', 'hours', 'staff']) {
    await Promise.all([office, small].map(async (p) => (await p.goto(`/${list}`), await p.locator('table tbody tr').first().waitFor())));
    await Promise.all([shot(office, `${list}-1280`), shot(small, `${list}-390`)]);
}
must(!(await office.locator('main').textContent()).includes('£') && (await small.locator('main').textContent()).includes('£26.50'), 'the owner sees pay rates, the office does not');
await office.goto('/jobs');
await office.getByLabel('Find').fill('kestrel');
await office.waitForURL(/q=kestrel/);
await office.waitForFunction(() => [...document.querySelectorAll('tbody tr')].every((r) => r.textContent.includes('Kestrel')));
must(true, 'search finds jobs by customer');
await office.goto('/customers?q=pennyw');
await office.getByRole('link', { name: 'Pennywhistle Nursery' }).click();
await office.getByRole('heading', { name: 'Jobs' }).waitFor();
await shot(office, 'customer-1280');
await office.goto('/imports/1');
await office.getByText('Only the owner can do this.').waitFor();
must(true, 'the office gets no workbook, not even by address');

await small.goto('/logins');
await small.getByRole('button', { name: 'New login' }).click();
await small.getByLabel('Name', { exact: true }).fill('Priti Nair');
await small.getByLabel('Email').fill('priti@larkmoor.example');
await small.getByLabel('Password').fill('short');
await shot(small, 'logins-390');
await small.getByLabel('Password').fill('a longer password');
await small.getByLabel('Staff member').selectOption({ label: 'Priti Nair' });
await small.getByRole('button', { name: 'Save' }).click();
await small.getByText('priti@larkmoor.example').waitFor();
must(true, 'the owner adds a login');
await small.goto('/imports/1');
await small.getByRole('button', { name: 'Undo this import' }).click();
await small.getByText(/can't be undone any more/).waitFor();
must(true, 'undo says why it is refused');
await shot(small, 'import-390');

const card = tomasz.locator('.job').first();
await card.getByRole('button', { name: 'Add hours' }).click();
await card.getByRole('button', { name: '15 minutes more' }).click();
await card.getByLabel('Notes').fill('First fix');
await shot(tomasz, 'worker-hours-390');
await card.getByRole('button', { name: 'Add these hours' }).click();
await tomasz.getByText('7 h 45 min added.').waitFor();
await tomasz.getByText('First fix').waitFor();
must(true, 'the field worker adds hours on the job');
await tomasz.goto('/invoices');
await tomasz.getByText("You can't see this.").waitFor();
await tomasz.getByRole('button', { name: 'Sign out' }).click();
await tomasz.getByRole('button', { name: 'Sign in' }).waitFor();
await shot(tomasz, 'login-390');
must(true, 'signed out');
await finish();
