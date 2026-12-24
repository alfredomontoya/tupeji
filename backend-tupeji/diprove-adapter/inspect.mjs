import { chromium } from 'playwright';

const URL = process.env.DIPROVE_URL || 'https://n442.fmphost.com/fmi/webd/#DENUNCIAS-GRAL%20bolivia';
const USER = process.env.DIPROVE_USER || '';
const PASS = process.env.DIPROVE_PASSWORD || '';
const PLACA = process.argv[2] || '1443IZC';

const browser = await chromium.launch({ headless: true });
try {
  const page = await browser.newPage({ viewport: { width: 1366, height: 768 } });
  await page.goto(URL, { waitUntil: 'domcontentloaded', timeout: 60000 });
  await page.waitForTimeout(12000);
  await page.locator('input[type=text]').first().fill(USER);
  await page.locator('input[type=password]').first().fill(PASS);
  await page.locator('div[role=button]:has-text("OK")').first().click();
  await page.waitForTimeout(12000);

  await page.locator('#b0p1o78i0i0r1').dblclick();
  await page.waitForTimeout(700);
  await page.locator('#b0p1o78i0i0r1 .text[contenteditable=true]').fill(PLACA);
  await page.keyboard.press('Tab');
  await page.waitForTimeout(1000);
  await page.locator('button:has-text("BUSCAR")').first().click();
  await page.waitForTimeout(10000);

  for (const tab of ['DATOS TECNICOS', 'RESULTADO DEL PERITAJE']) {
    await page.locator(`[role=tab]:has-text("${tab}")`).first().click();
    await page.waitForTimeout(1500);
    const values = await page.evaluate(() => {
      const out = [];
      for (const el of Array.from(document.querySelectorAll('[id^="b0p1o"]'))) {
        const text = (el.querySelector('.text')?.textContent || el.querySelector('.v-label')?.textContent || el.textContent || '').trim();
        if (text && el.children.length <= 8) out.push({ id: el.id, cls: el.className.slice(0, 90), text: text.slice(0, 200) });
      }
      return out;
    });
    console.log('\nTAB', tab, JSON.stringify(values, null, 2));
  }
} finally {
  await browser.close();
}
