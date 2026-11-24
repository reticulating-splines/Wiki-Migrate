// Print each guide to PDF (and a PNG preview of page 1) with the installed Chrome.
//   NODE_PATH=<dir with puppeteer-core> node build.js
const puppeteer = require('puppeteer-core');
const path = require('path');

const GUIDES = [
  ['1-wordpress.html', '1 - Editing in WordPress.pdf'],
  ['2-simple-mode.html', '2 - Simple mode.pdf'],
  ['3-wiki-vs-wordpress.html', '3 - From the wiki to WordPress.pdf'],
];

(async () => {
  const browser = await puppeteer.launch({
    executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
    headless: true,
  });
  const page = await browser.newPage();
  for (const [src, out] of GUIDES) {
    await page.goto('file://' + path.join(__dirname, src), { waitUntil: 'load' });
    await page.evaluate(() => Promise.all([...document.images].map((i) => i.decode())));
    await page.pdf({ path: path.join(__dirname, '..', out), format: 'Letter', printBackground: true, preferCSSPageSize: true });
    console.log('wrote', out);
  }
  await browser.close();
})().catch((e) => { console.error(e); process.exit(1); });
