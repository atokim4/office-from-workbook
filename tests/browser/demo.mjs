// The public demo as a visitor sees it. Usage: demo.mjs <address> <folder for pictures>
import { start } from './lib.mjs';

const [base, shots] = process.argv.slice(2);
const { open, shot, must, finish } = await start(base, shots);
const page = await open(null);
const phone = await open(null, 390);
const enter = async (p, name) => {
    await p.getByRole('button', { name }).click();
    await p.locator('.me').filter({ hasText: name }).waitFor({ state: 'attached' });
};
await phone.getByRole('button', { name: /Tomasz/ }).waitFor();
await Promise.all([shot(page, 'demo-start-1280'), shot(phone, 'demo-start-390')]);

await enter(phone, /Tomasz/);
await phone.getByRole('heading', { name: 'Monday 28 December' }).waitFor();
await phone.locator('article').first().waitFor();
must(await phone.locator('section').first().locator('article').count() > 0, 'the electrician has a job today, whatever day it really is');
await shot(phone, 'demo-worker-390');

await enter(page, /Maeve/);
await page.getByRole('link', { name: 'Workbooks' }).click();
await page.getByRole('button', { name: 'Bring in Thornbeck' }).waitFor();
must(await page.locator('input[type=file]').count() === 0, 'nothing to upload a file with');
await shot(page, 'demo-workbooks-1280');
await page.setViewportSize({ width: 390, height: 844 });
await shot(page, 'demo-workbooks-390');
await page.setViewportSize({ width: 1280, height: 860 });
const [file] = await Promise.all([page.waitForEvent('download'), page.getByRole('link', { name: 'Download Thornbeck' }).click()]);
must(file.suggestedFilename() === 'Thornbeck Plumbing.xlsx', 'the workbook can be downloaded');
await page.getByRole('button', { name: 'Bring in Thornbeck' }).click();
await page.getByRole('button', { name: /^Import \d+ rows/ }).click();
await page.getByText('The workbook is in.').waitFor();
await shot(page, 'demo-imported-1280');
await page.goto('/customers');
await page.getByText('Marlpit Veterinary Surgery').first().waitFor();
await page.goto('/logins');
await page.getByText('can\'t be changed').waitFor();
must(await page.getByRole('button', { name: /New login|Change/ }).count() === 0, 'logins can\'t be changed');

await page.getByRole('button', { name: 'Be someone else' }).click();
await enter(page, /Fern/);
await page.goto('/customers');
await page.getByText('Marlpit Veterinary Surgery').first().waitFor();
must(true, 'another role, the same copy');
await page.getByRole('button', { name: 'Be someone else' }).click();
await page.getByLabel('Throw away my changes').check();
await enter(page, /Maeve/);
await page.goto('/customers');
await page.getByText('Tessaly Court Management').first().waitFor();
must(await page.getByText('Marlpit Veterinary Surgery').count() === 0, 'a fresh copy without the import');

// The copy is replaced while the page is open.
const cookies = await phone.context().cookies();
await fetch(`${base}/api/demo/session`, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', Cookie: cookies.filter((c) => c.name === 'demo_visitor').map((c) => `${c.name}=${c.value}`).join() }, body: '{"role":"worker","fresh":true}' });
await phone.getByRole('button', { name: 'Add hours' }).first().click();
await phone.reload();
await phone.getByText('was cleared because').waitFor();
await shot(phone, 'demo-cleared-390');
await enter(phone, /Tomasz/);
await phone.locator('article').first().waitFor();
must(true, 'a visitor whose copy is gone is told so and starts again');
await finish();
