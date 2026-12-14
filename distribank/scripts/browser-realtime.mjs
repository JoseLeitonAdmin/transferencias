// TC-27: abre el panel del cliente en un navegador real, ejecuta una transferencia interbancaria y mide cuándo
// llegan los eventos de estado por WebSocket (sin recargar la página). Lo invoca scripts/system-tests.py.
import puppeteer from 'puppeteer-core';
const BASE = 'http://localhost:8001', PASS = process.env.SEED_PASSWORD || 'Distribank#2026';
const b = await puppeteer.connect({ browserURL: 'http://127.0.0.1:9222' });
const p = await b.newPage();
await p.goto(BASE + '/login');
await p.type('input[name=email]', 'cliente3@bancoa.test'); await p.type('input[name=password]', PASS);
await Promise.all([p.waitForNavigation(), p.click('button[type=submit]')]);
await new Promise(r => setTimeout(r, 2500));
await p.evaluate(() => { window.__ev = []; document.addEventListener('distribank:TransferStatusChanged', e => window.__ev.push([e.detail.status, performance.now()])); });
const tok = (await (await fetch(BASE + '/api/v1/auth/token', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ email: 'cliente3@bancoa.test', password: PASS }) })).json()).access_token;
const t0 = await p.evaluate(() => performance.now());
const r = await fetch(BASE + '/api/v1/transfers', { method: 'POST', headers: { Authorization: 'Bearer ' + tok, 'Idempotency-Key': crypto.randomUUID(), 'Content-Type': 'application/json' }, body: JSON.stringify({ origin_account: 'EC00010000000005', destination_account: 'EC00020000000005', amount: '1.00' }) });
const tResp = await p.evaluate(() => performance.now());
await new Promise(r => setTimeout(r, 1500));
const ev = await p.evaluate(() => window.__ev);
console.log('HTTP', r.status, 'estados vistos:', ev.map(e => e[0]).join(' -> '));
const last = ev.at(-1);
console.log('RESULT', last ? Math.max(0, Math.round(last[1] - tResp)) : 99999, last ? last[0] : 'SIN_EVENTOS');
await p.close(); b.disconnect();
