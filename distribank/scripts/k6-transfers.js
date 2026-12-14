// RR-01: transferencias intrabancarias de $0.01 con 30 usuarios virtuales repartidos en un anillo de 3 clientes
// (c1→c2→c3→c1). Umbral: p95 <= 300 ms. Duración corta por defecto; usar DURATION=5m para el criterio completo.
import http from 'k6/http';
import { check } from 'k6';
import { uuidv4 } from 'https://jslib.k6.io/k6-utils/1.4.0/index.js';

const BASE = __ENV.BASE_URL || 'http://localhost:8001';
const PASS = 'Distribank#2026';
const RING = [
  { email: 'cliente1@bancoa.test', from: 'EC00010000000003', to: 'EC00010000000004' },
  { email: 'cliente2@bancoa.test', from: 'EC00010000000004', to: 'EC00010000000005' },
  { email: 'cliente3@bancoa.test', from: 'EC00010000000005', to: 'EC00010000000003' },
];
export const options = {
  vus: 30, duration: __ENV.DURATION || '30s',
  thresholds: { http_req_duration: ['p(95)<300'], checks: ['rate>0.99'] },
};

export function setup() {
  return RING.map((u) => ({
    ...u,
    token: http.post(`${BASE}/api/v1/auth/token`, JSON.stringify({ email: u.email, password: PASS }), { headers: { 'Content-Type': 'application/json' } }).json('access_token'),
  }));
}

export default function (users) {
  const u = users[__VU % users.length];
  const r = http.post(`${BASE}/api/v1/transfers`,
    JSON.stringify({ origin_account: u.from, destination_account: u.to, amount: '0.01' }),
    { headers: { Authorization: `Bearer ${u.token}`, 'Idempotency-Key': uuidv4(), 'Content-Type': 'application/json' } });
  check(r, { 'creada (201)': (x) => x.status === 201 });
}
