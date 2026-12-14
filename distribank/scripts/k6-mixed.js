// TC-33 / RNF-03 (usuarios con 1 s de tiempo de reflexión entre operaciones; THINK=0 para carga cerrada sin pausas): 30 usuarios intrabancarios (anillo de 3 cuentas) + 10 interbancarios A→B de $0.01 con p95 por tipo.
import http from 'k6/http';
import { check, sleep } from 'k6';
import { Trend } from 'k6/metrics';
import { uuidv4 } from 'https://jslib.k6.io/k6-utils/1.4.0/index.js';

const A = __ENV.BASE_URL || 'http://localhost:8001';
const PASS = __ENV.SEED_PASSWORD || 'Distribank#2026';
const intra = new Trend('intra_ms', true), inter = new Trend('inter_ms', true);
// Datos semilla del plan (5.6): 4 cuentas con saldo por banco. Intrabancarias: dos pares disjuntos (C2→C1 y C3→C4);
// interbancarias: C4 de A hacia C3 de B.
const RING = [
  { email: 'cliente2@bancoa.test', from: 'EC00010000000004', to: 'EC00010000000003' },
  { email: 'cliente3@bancoa.test', from: 'EC00010000000005', to: 'EC00010000000006' },
  { email: 'cliente4@bancoa.test', from: 'EC00010000000006', to: 'EC00010000000006' },
];
const ALL = {
  intrabancarias: { executor: 'constant-vus', vus: Number(__ENV.VUS_INTRA ?? 30), duration: __ENV.DURATION || '60s', exec: 'intrabancaria' },
  interbancarias: { executor: 'constant-vus', vus: Number(__ENV.VUS_INTER ?? 10), duration: __ENV.DURATION || '60s', exec: 'interbancaria' },
};
export const options = { scenarios: Object.fromEntries(Object.entries(ALL).filter(([k]) => !__ENV.ONLY || k.startsWith(__ENV.ONLY))) };

export function setup() {
  return RING.map((u) => ({ ...u, token: http.post(`${A}/api/v1/auth/token`, JSON.stringify({ email: u.email, password: PASS }), { headers: { 'Content-Type': 'application/json' } }).json('access_token') }));
}
function send(u, to, amount, trend) {
  const r = http.post(`${A}/api/v1/transfers`, JSON.stringify({ origin_account: u.from, destination_account: to, amount }),
    { headers: { Authorization: `Bearer ${u.token}`, 'Idempotency-Key': uuidv4(), 'Content-Type': 'application/json' } });
  trend.add(r.timings.duration);
  check(r, { 'creada (201)': (x) => x.status === 201 });
  sleep(Number(__ENV.THINK ?? 1));
}
export function intrabancaria(users) { const u = users[__VU % 2]; send(u, u.to, '0.01', intra); }
export function interbancaria(users) { const u = users[2]; send(u, 'EC00020000000005', '0.01', inter); }
