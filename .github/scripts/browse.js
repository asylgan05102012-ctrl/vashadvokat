// Диагностика в настоящем браузере: скриншоты, шапка, кнопки, cookie-плашка.
const puppeteer = require('puppeteer');
const fs = require('fs');

const SITE = 'https://vash-advokat-moskva.ru';
const pages = ['/', '/company/'];
const views = {
  wide: { width: 1920, height: 1000, deviceScaleFactor: 1, isMobile: false },
  desktop: { width: 1440, height: 900, deviceScaleFactor: 1, isMobile: false },
  mobile: { width: 390, height: 844, deviceScaleFactor: 2, isMobile: true, hasTouch: true },
};
const out = 'diag-out';
fs.mkdirSync(out, { recursive: true });

(async () => {
  const browser = await puppeteer.launch({ args: ['--no-sandbox'] });
  const report = {};
  for (const [vname, vp] of Object.entries(views)) {
    for (const path of pages) {
      const ctx = await browser.createBrowserContext();
      const page = await ctx.newPage();
      await page.setViewport(vp);
      if (vp.isMobile) {
        await page.setUserAgent('Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1');
      }
      const scripts = []; const errors = [];
      page.on('response', (r) => { if (r.status() >= 400) errors.push('HTTP ' + r.status() + ' ' + r.url().slice(0, 200)); });
      page.on('pageerror', (e) => errors.push('pageerror: ' + e.message.slice(0, 200)));
      page.on('console', (m) => { if (m.type() === 'error') errors.push('console: ' + m.text().slice(0, 200)); });
      page.on('request', (r) => { if (r.resourceType() === 'script') scripts.push(r.url()); });
      const t0 = Date.now();
      await page.goto(SITE + path, { waitUntil: 'networkidle2', timeout: 90000 });
      const loadMs = Date.now() - t0;
      await new Promise((r) => setTimeout(r, 6000));
      await page.evaluate(() => window.scrollBy(0, 800));
      await new Promise((r) => setTimeout(r, 12000));
      await page.evaluate(() => window.scrollTo(0, 0));
      await new Promise((r) => setTimeout(r, 1500));
      const tag = `${vname}${path === '/' ? '-home' : path.replace(/\//g, '-').replace(/-$/, '')}` + (report[`${vname}${path === '/' ? '-home' : path.replace(/\//g, '-').replace(/-$/, '')}`] ? '-2' : '');
      await page.screenshot({ path: `${out}/${tag}.png` });

      const info = await page.evaluate(() => {
        const vis = (el) => {
          const s = getComputedStyle(el); const r = el.getBoundingClientRect();
          return s.display !== 'none' && s.visibility !== 'hidden' && s.opacity !== '0' && r.width > 0 && r.height > 0;
        };
        const short = (el) => el.outerHTML.slice(0, 600);
        const res = { login: [], zen: [], cookie: [], socialsHeader: [], bodyClass: document.body.className };
        document.querySelectorAll('a,button,span,div').forEach((el) => {
          const t = (el.childElementCount === 0 ? el.textContent : '').trim();
          if (/^(Войти|Кабинет|Личный кабинет)$/.test(t)) {
            let p = el; const chain = [];
            for (let i = 0; i < 6 && p; i++) { chain.push(p.tagName + '.' + (p.className || '').toString().slice(0, 80) + (vis(p) ? '' : ' [HIDDEN:' + getComputedStyle(p).display + ']')); p = p.parentElement; }
            res.login.push({ text: t, visible: vis(el), chain, html: short(el) });
          }
        });
        document.querySelectorAll('a[href*="dzen"],a[href*="zen.yandex"]').forEach((el) => {
          let p = el; const chain = [];
          for (let i = 0; i < 8 && p; i++) { chain.push(p.tagName + '.' + (p.className || '').toString().slice(0, 100) + (vis(p) ? '' : ' [HIDDEN]')); p = p.parentElement; }
          res.zen.push({ visible: vis(el), chain, html: short(el) });
        });
        document.querySelectorAll('body *').forEach((el) => {
          if (el.childElementCount < 8 && /cookie|куки/i.test(el.textContent) && el.textContent.length < 800 && !['SCRIPT','STYLE'].includes(el.tagName)) {
            const s = getComputedStyle(el);
            res.cookie.push({ pos: s.position, vis: vis(el), tag: el.tagName, html: el.outerHTML.slice(0, 1200), id: el.id, cls: el.className.toString() });
          }
        });
        // соцсети в шапке
        const header = document.querySelector('header') || document.body;
        header.querySelectorAll('a[href*="vk.com"],a[href*="t.me"],a[href*="wa.me"],a[href*="whatsapp"],a[href*="dzen"],a[href*="ok.ru"],a[href*="youtube"],a[href*="rutube"]').forEach((el) => res.socialsHeader.push({ href: el.href, visible: vis(el), parent: el.parentElement.className.toString().slice(0, 120) }));
        res.cookieStorage = { cookies: document.cookie, ls: Object.keys(localStorage) };
        return res;
      });
      info.loadMs = loadMs; info.errors = errors;
      info.logo = await page.evaluate(() => { const im = [...document.querySelectorAll('.logo a img')].find(i => i.offsetWidth > 0); if (!im) return null; const r = im.getBoundingClientRect(); const h = im.closest('a').querySelector('.va-hat'); const hr = h ? h.getBoundingClientRect() : null; return { src: im.currentSrc || im.src, nw: im.naturalWidth, nh: im.naturalHeight, x: r.x, y: r.y, w: r.width, h: r.height, hat: hr && { x: hr.x, y: hr.y, w: hr.width, h: hr.height } }; });
      if (info.logo) { const el = await page.$('.logo a img'); try { const r = info.logo; await page.screenshot({ path: `${out}/${tag}-logo.png`, clip: { x: Math.max(0, r.x - 30), y: Math.max(0, r.y - 30), width: r.w + 60, height: r.h + 60 } }); } catch (e) {} }
      info.zenVisible = await page.evaluate(() => { const a = document.querySelector('header a[href*="dzen"]'); if (!a) return null; const r = a.getBoundingClientRect(); return r.width > 0 && getComputedStyle(a).visibility !== 'hidden'; });
      info.popupTimeout = await page.evaluate(() => { const e = document.querySelector('[data-ls^="mw_"]'); return e ? e.getAttribute('data-ls_timeout') : null; });
      info.lsPopup = await page.evaluate(() => Object.keys(localStorage).filter(k => k.startsWith('mw_')).map(k => k + '=' + localStorage.getItem(k)));
      info.scripts = scripts.filter((u) => !u.includes('vash-advokat-moskva.ru')).slice(0, 40);
      report[tag] = info;
      if (path === '/') {
        const header = await page.$('header');
        if (header) {
          const html = await page.evaluate((h) => h.outerHTML, header);
          fs.writeFileSync(`${out}/${tag}-header.html`, html);
        }
        fs.writeFileSync(`${out}/${tag}-dom.html`, await page.content());
      }
      await ctx.close();
    }
  }
  try { const first = Object.values(report).find(v => v.logo); if (first) { const res = await fetch(first.logo.src); fs.writeFileSync(`${out}/logo-src.bin`, Buffer.from(await res.arrayBuffer())); } } catch (e) {}
  fs.writeFileSync(`${out}/report.json`, JSON.stringify(report, null, 2));
  await browser.close();
})().catch((e) => { console.error(e); process.exit(1); });
