// An empty app gets the firm's workbook. Usage: import.mjs <address> <workbook> <folder for pictures>
import { start } from './lib.mjs';

const [base, workbook, shots] = process.argv.slice(2);
const { open, shot, must, finish } = await start(base, shots);
const page = await open('maeve@larkmoor.example');
const numbers = async () => (await page.locator('.adds').textContent()).match(/\d+/g).map(Number);
const settled = () => page.waitForFunction(() => document.querySelector('.adds')?.getAttribute('aria-busy') === 'false');

await page.goto('/imports');
await shot(page, 'imports-empty');
await page.locator('input[type=file]').setInputFiles(workbook);
await page.getByRole('heading', { name: 'Before anything is added' }).waitFor();
await settled();
const [rows, imported, merged, open1, out] = await numbers();
must(rows === imported + merged + open1 + out && open1 > 0, `the preview adds up: ${rows} = ${imported} + ${merged} + ${open1} + ${out}`);
await shot(page, 'preview-1280');
await page.setViewportSize({ width: 390, height: 844 });
await shot(page, 'preview-390');
await page.setViewportSize({ width: 1280, height: 860 });

const question = (words) => page.locator('.question').filter({ hasText: words });
await question('Kestral').getByLabel(/^Kestrel Self Storage/).check();
await settled();
await page.getByText('Your answers').waitFor();
must((await numbers())[3] < open1 && await question('Kestral').count() === 0, 'one answer settles the rows that asked it');
await page.getByRole('button', { name: 'Change' }).click();
await settled();
must((await numbers())[3] === open1, 'an answer can be taken back');
await question('Kestral').getByLabel(/^Kestrel Self Storage/).check();
await settled();
await page.getByRole('button', { name: /^Import \d+ rows/ }).click();
await page.getByText('The workbook is in.').waitFor();
const stored = await numbers();
must(stored[0] === rows, `imported ${stored[1]}, ${stored[3]} still wait`);
await shot(page, 'import-done-1280');

await question('"Brightwater Dental" could be').getByLabel(/^Brightwater Dental Ltd/).check();
await question('J Smith" could be').getByLabel(/row 12/).check();
await question('TBC').getByLabel('What it should say').fill('822.75');
await question('TBC').getByLabel('What it should say').press('Enter');
await question('Waiting on parts').getByLabel('In progress').check();
await page.getByRole('button', { name: 'Use these answers' }).click();
await page.getByText(/rows settled/).waitFor();
must((await numbers())[3] < stored[3], `answers after the import work too: ${(await numbers())[3]} still wait`);
for (let i = 0; i < 12 && await page.locator('.question').count(); i++) {
    const before = await page.locator('.question').count();
    for (const q of await page.locator('.question').all()) await q.getByRole('radio').last().check();
    await page.getByRole('button', { name: 'Use these answers' }).click();
    await page.getByText(/settled/).waitFor();
    await page.waitForFunction((n) => document.querySelectorAll('.question').length < n, before);
}
const end = await numbers();
must(end[3] === 0 && end[0] === rows, `every row is settled: ${end.join(', ')}`);
await shot(page, 'import-settled-1280');

await page.goto('/imports');
await page.locator('input[type=file]').setInputFiles(workbook);
await page.getByText('This very file was brought in before').waitFor();
must(true, 'the same file again points at its import');
page.on('dialog', (d) => d.accept());
await page.getByRole('button', { name: 'Undo this import' }).click();
await page.getByText('Undone. Every').waitFor();
await page.goto('/customers');
await page.getByText('Nothing here yet.').waitFor();
must(true, 'undo takes every record out again');
await page.goto('/imports');
await page.locator('input[type=file]').setInputFiles({ name: 'letter.xlsx', mimeType: 'application/zip', buffer: Buffer.from('not a workbook') });
await page.getByText('This is not an .xlsx workbook').waitFor();
must(true, 'a file that is no workbook is refused with a reason');
await finish();
