import http from 'k6/http';
import { check, sleep } from 'k6';

const base = __ENV.BASE_URL || 'http://127.0.0.1:8080';
if (!/^http:\/\/(127\.0\.0\.1|localhost):[0-9]+$/.test(base) || __ENV.CONFIRM_DISPOSABLE !== 'yes') {
  throw new Error('Load only a dedicated disposable loopback environment (or approved SSH tunnel).');
}
export const options = {
  stages: [{ duration: '30s', target: 5 }, { duration: '60s', target: 25 }, { duration: '60s', target: 50 }, { duration: '30s', target: 0 }],
  thresholds: { http_req_failed: ['rate<0.01'], http_req_duration: ['p(95)<400'], checks: ['rate>0.99'] },
  summaryTrendStats: ['avg', 'med', 'p(95)', 'p(99)', 'max'],
};
export default function () {
  const page = 1 + (__ITER % 5);
  const res = http.get(base + '/api/v1/products?page=' + page, {
    headers: { Accept: 'application/json', Host: __ENV.SMOKE_HOST || 'localhost' },
    tags: { name: 'catalog-list' },
  });
  check(res, { 'catalog 200': r => r.status === 200, 'json data': r => { try { return Array.isArray(r.json('data')); } catch (_) { return false; } } });
  sleep(1);
}
