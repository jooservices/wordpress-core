/**
 * Spike harness for JOOWP-80. Opens the block editor and records whether the binding marker is in the canvas.
 * Throwaway. Not production code.
 *
 * Environment: JOOS_SPIKE_BASE, JOOS_SPIKE_USER, JOOS_SPIKE_PASSWORD, JOOS_SPIKE_PAGES (JSON array of {id, slug}).
 */
import { chromium } from 'playwright';

const base = process.env.JOOS_SPIKE_BASE;
const user = process.env.JOOS_SPIKE_USER;
const password = process.env.JOOS_SPIKE_PASSWORD;
const pages = JSON.parse(process.env.JOOS_SPIKE_PAGES);

const browser = await chromium.launch({ headless: true });
const context = await browser.newContext();
const page = await context.newPage();
const logs = [];
page.on('console', (message) => {
  logs.push({ type: message.type(), text: message.text() });
});
page.on('pageerror', (error) => {
  logs.push({ type: 'pageerror', text: String(error) });
});

await page.goto(`${base}/wp-login.php`, { waitUntil: 'domcontentloaded', timeout: 60000 });
await page.fill('#user_login', user);
await page.fill('#user_pass', password);
await Promise.all([
  page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 60000 }),
  page.click('#wp-submit'),
]);

const results = [];
for (const item of pages) {
  const seen = [];
  const onConsole = (message) => {
    seen.push({ type: message.type(), text: message.text() });
  };
  const onError = (error) => {
    seen.push({ type: 'pageerror', text: String(error) });
  };
  page.on('console', onConsole);
  page.on('pageerror', onError);
  const response = await page.goto(
    `${base}/wp-admin/post.php?post=${item.id}&action=edit`,
    { waitUntil: 'domcontentloaded', timeout: 60000 },
  );
  const status = response ? response.status() : null;
  if (status === 200) {
    await page.waitForSelector('iframe[name="editor-canvas"], .editor-styles-wrapper', { timeout: 30000 }).catch(() => {});
    const close = page.getByRole('button', { name: 'Close' });
    if (await close.count()) {
      await close.first().click().catch(() => {});
    }
  }

  let where = '';
  let canvasText = '';
  let frameHtml = '';
  const iframe = page.frame({ name: 'editor-canvas' });
  if (iframe) {
    try {
      await iframe.waitForSelector('.editor-styles-wrapper, .block-editor-writing-flow, p', { timeout: 30000 });
      canvasText = await iframe.locator('body').innerText();
      frameHtml = await iframe.content();
      where = 'iframe[name=editor-canvas]';
    } catch (error) {
      where = `iframe-wait-failed: ${error.message}`;
      frameHtml = await iframe.content().catch(() => '');
    }
  }
  if (!canvasText && (await page.locator('.editor-styles-wrapper').count())) {
    canvasText = await page.locator('.editor-styles-wrapper').innerText();
    where = where ? `${where}; main .editor-styles-wrapper` : 'main .editor-styles-wrapper';
  }
  const parentHtml = status === 200 ? await page.content() : '';
  const paragraphHtml = [...frameHtml.matchAll(/<p\b[^>]*>.*?<\/p>/gis)].map((match) => match[0]).slice(0, 6);

  results.push({
    slug: item.slug,
    id: item.id,
    httpStatus: status,
    finalUrl: page.url(),
    title: await page.title(),
    where,
    canvasText,
    paragraphHtml,
    markerInCanvasText: canvasText.includes('JOOS_BINDING_MARKER'),
    fallbackInCanvasText: canvasText.includes('fallback-not-the-marker'),
    labelInCanvasText: canvasText.includes('JOOS spike marker'),
    throwInCanvasText: canvasText.includes('JOOS_BINDING_THROW'),
    markerInFrameHtml: frameHtml.includes('JOOS_BINDING_MARKER'),
    fallbackInFrameHtml: frameHtml.includes('fallback-not-the-marker'),
    labelInFrameHtml: frameHtml.includes('JOOS spike marker'),
    markerInParentHtml: parentHtml.includes('JOOS_BINDING_MARKER'),
    fallbackInParentHtml: parentHtml.includes('fallback-not-the-marker'),
    console: seen.slice(0, 20),
  });
  page.off('console', onConsole);
  page.off('pageerror', onError);
}

console.log(JSON.stringify({ loginUrl: page.url(), results }, null, 2));
await browser.close();
