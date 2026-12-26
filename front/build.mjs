// The page people see first: static, with a button to the demo, which sleeps when nobody is there.
// node front/build.mjs https://ADDRESS-OF-THE-DEMO     writes front/dist, a folder any static host takes
import { cpSync, mkdirSync, rmSync, writeFileSync } from 'node:fs';

const here = (p) => new URL(p, import.meta.url);
const demo = process.argv[2] ?? '';
if (!/^https?:\/\/[a-z0-9.-]+(:\d+)?$/.test(demo)) {
    console.error('The address of the demo is missing, for example https://name.onrender.com (no slash at the end)');
    process.exit(1);
}
const source = 'https://github.com/atokim4/office-from-workbook';
const button = `<a class="button" href="${demo}/">Open the demo</a>`;
const page = `<!doctype html>
<html lang="en-GB">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>From one Excel workbook to an office app</title>
<meta name="description" content="A made-up firm's messy workbook becomes a web app for jobs, hours, quotes and invoices, and the app says what became of every row.">
<link rel="icon" href="/icon.svg"><link rel="stylesheet" href="/front.css"><script src="/front.js" defer></script>
</head>
<body>
<header><div class="wide">
  <p class="notice">A personal project. Larkmoor Electrical and everyone in it are made up.</p>
  <h1>One messy workbook, one office app, every row accounted for</h1>
  <p class="lede">A small firm keeps customers, jobs, hours and invoices in one Excel file. This app takes the file in, says what became of every row, and asks where a row can be read in two ways.</p>
  <p class="go">${button} <span id="demo" role="status" data-icon="${demo}/icon.svg" data-waking="The demo is waking up. That can take a minute, so read on meanwhile." data-awake="The demo is awake." data-slow="The demo needs longer than usual. The button works all the same.">It sleeps when nobody is there and can take a minute to wake up.</span></p>
  <p>No sign-up: look around as the owner, the office or an electrician.</p>
</div></header>
<main class="wide">
  <section class="step"><div><h2>Every row ends somewhere</h2><p>The demo workbook has 126 rows. 93 go straight in, one is a repeat and is merged, and 32 wait for an answer: a customer spelled two ways, a date that could be April or March, a price that says "TBC". One answer often settles several rows; the picture is from just after the first one.</p></div>
    <div class="cut"><img src="/pictures/import-done-1280.png" width="1280" height="1500" alt="The import page: 126 rows in the workbook, 94 imported, 1 merged, 31 need an answer, and the first questions"></div></section>
  <section class="step"><div><h2>From quote to invoice</h2><p>An accepted quote becomes a job, a job becomes an invoice. Numbers have no gaps, an issued invoice stays as it is, and the history shows who changed what.</p></div>
    <img src="/pictures/invoice-1280.png" width="1280" height="869" loading="lazy" alt="An issued invoice with two lines, VAT, and who changed what"></section>
  <section class="step phone"><div><h2>A phone page for the people outside</h2><p>An electrician sees today's jobs, adds hours and calls the customer. No prices, and nobody else's jobs: the server decides that, not a hidden button.</p></div>
    <img src="/pictures/worker-390.png" width="390" height="1049" loading="lazy" alt="Today's job, the next jobs with a button to add hours, and the hours of this week"></section>
  <section><h2>What to know before you click around</h2><ul>
    <li>You get a copy of your own. Other visitors don't see your changes, and it is deleted after a while.</li>
    <li>The demo takes no files of your own. There are three made-up workbooks to bring in, and you can download them first.</li>
    <li>It is always 28 December 2026 in there, so the jobs stay "today".</li>
    <li>No real firm's workbook has been through it yet. It knows six kinds of table, English headings and UK dates.</li></ul></section>
  <p class="go last">${button} <a href="${source}">Read the code and how it was tested</a></p>
</main>
<footer class="wide">Made by Sunnatulla E. with Laravel and Vue</footer>
</body>
</html>
`;
const css = `@font-face { font-family: Archivo; src: url("/archivo.woff2") format("woff2"); font-weight: 100 900; font-stretch: 62% 125%; font-display: swap; }
:root { --brown: #43281a; --neutral: #1b5899; --earth: #f4cf2b; --green: #2b7a3a; --ink: #251b15; font: 400 1.0625rem/1.55 Archivo, sans-serif; color: var(--ink); background: #e6eaea; }
* { box-sizing: border-box; margin: 0; } a { color: var(--neutral); text-underline-offset: .18em; }
:focus-visible { outline: 3px solid var(--neutral); outline-offset: 2px; } header :focus-visible { outline-color: var(--earth); }
.wide { max-width: 74rem; margin-inline: auto; padding-inline: 1.25rem; }
header { background: var(--brown); color: #f4ece6; padding-block: 1.25rem 3rem; border-bottom: 14px solid; border-image: repeating-linear-gradient(90deg, var(--earth) 0 44px, var(--green) 44px 68px) 14; }
.notice { font-size: .9375rem; color: #ecd9cc; }
h1, h2 { line-height: 1.12; text-wrap: balance; font-weight: 700; font-stretch: 112%; letter-spacing: -.01em; }
h1 { font-size: clamp(2rem, 1.3rem + 3.2vw, 3.5rem); max-width: 19ch; margin-top: 2.5rem; } h2 { font-size: 1.625rem; margin-bottom: .6rem; }
.lede { font-size: 1.1875rem; max-width: 60ch; margin-top: 1.1rem; }
.go { display: flex; flex-wrap: wrap; align-items: center; gap: .8rem 1.2rem; margin-block: 1.6rem .8rem; } .go span { max-width: 44ch; }
.button { background: var(--earth); color: var(--ink); font-weight: 650; padding: .75rem 1.25rem; border-radius: 6px; text-decoration: none; } .button:hover { background: #ffe04d; }
section { margin-top: 4rem; } .step { display: grid; grid-template-columns: minmax(16rem, 1fr) 2.2fr; gap: 1.2rem 2.5rem; align-items: start; }
img { display: block; width: 100%; height: auto; border-radius: 8px; box-shadow: 0 1px 2px #0003, 0 8px 24px #0002; } .cut { max-height: 38rem; overflow: hidden; border-radius: 8px; } .phone img { max-width: 22rem; }
ul { padding-left: 1.2rem; max-width: 70ch; } li { margin-top: .5rem; } .last { margin-block: 3.5rem; } footer { font-size: .9375rem; color: #5c524b; padding-block: 0 2rem; }
@media (max-width: 48rem) { .step { grid-template-columns: 1fr; } section { margin-top: 3rem; } }
`;
const js = `// One picture of the demo is loaded: that wakes it, and it only arrives once the demo answers. Not repeated once it has.
const line = document.getElementById('demo'), say = (k) => { if (line.textContent !== line.dataset[k]) line.textContent = line.dataset[k]; }, began = Date.now();
const knock = () => {
    const p = new Image();
    p.onload = () => say('awake');
    p.onerror = () => (Date.now() - began > 150000 ? say('slow') : setTimeout(knock, 5000));
    p.src = line.dataset.icon + '?' + Date.now();
};
setTimeout(() => line.textContent !== line.dataset.awake && say('waking'), 1500);
knock();
`;
const headers = `/*
  Content-Security-Policy: default-src 'none'; img-src 'self' ${demo}; style-src 'self'; font-src 'self'; script-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'
  X-Content-Type-Options: nosniff
  Referrer-Policy: same-origin
`;
rmSync(here('dist/'), { recursive: true, force: true });
mkdirSync(here('dist/'));
cpSync(here('../pictures/'), here('dist/pictures/'), { recursive: true });
cpSync(here('../public/icon.svg'), here('dist/icon.svg'));
cpSync(here('../node_modules/@fontsource-variable/archivo/files/archivo-latin-wdth-normal.woff2'), here('dist/archivo.woff2'));
cpSync(here('../node_modules/@fontsource-variable/archivo/LICENSE'), here('dist/archivo-licence.txt'));
for (const [file, text] of [['index.html', page], ['front.css', css], ['front.js', js], ['_headers', headers]]) writeFileSync(here(`dist/${file}`), text);
console.log(`front/dist is ready, its button goes to ${demo}`);
