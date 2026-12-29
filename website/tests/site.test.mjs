/* LawQik website — automated smoke tests.
 *
 * Run with:  npm test   (from the website folder)
 *
 * These tests start the zero-dependency site server against a mock API so they
 * do not need the Laravel backend, a database or a browser. */
import test, { before, after } from 'node:test';
import assert from 'node:assert/strict';
import http from 'node:http';
import fs from 'node:fs';
import path from 'node:path';
import { spawn, spawnSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');

const SERVICE_PAGES = [
  '/services/instant-legal-advice/',
  '/services/written-advice/',
  '/services/document-review/',
  '/services/legal-drafting/',
  '/services/ai-lawyer/',
  '/services/business-services/',
];

const PAGES = [
  '/',
  '/lawyers/',
  '/lawyers/profile.html',
  '/qa/',
  '/ask-a-free-question/',
  '/login/',
  '/register/',
  '/register-lawyer/',
  '/app/',
  '/checkout/',
  '/dashboard/',
  '/contact/',
  '/privacy/',
  '/terms/',
  '/refund-policy/',
  '/grievance/',
  ...SERVICE_PAGES,
];

function freePort() {
  return new Promise((resolve, reject) => {
    const probe = http.createServer();
    probe.once('error', reject);
    probe.listen(0, '127.0.0.1', () => {
      const { port } = probe.address();
      probe.close(() => resolve(port));
    });
  });
}

function sleep(ms) {
  return new Promise((resolve) => setTimeout(resolve, ms));
}

async function waitFor(url, attempts = 60) {
  for (let i = 0; i < attempts; i += 1) {
    try {
      const res = await fetch(url);
      if (res.ok) return;
    } catch {
      /* not ready yet */
    }
    await sleep(100);
  }
  throw new Error(`Timed out waiting for ${url}`);
}

function startSite(port, apiOrigin) {
  const child = spawn(process.execPath, ['server.js'], {
    cwd: ROOT,
    env: { ...process.env, PORT: String(port), HOST: '127.0.0.1', API_ORIGIN: apiOrigin },
    stdio: ['ignore', 'pipe', 'pipe'],
  });
  let stderr = '';
  child.stderr.on('data', (chunk) => {
    stderr += chunk.toString();
  });
  child.on('exit', (code) => {
    if (code && code !== 0) process.stderr.write(`site server exited (${code}): ${stderr}\n`);
  });
  return child;
}

function walk(dir, filter, acc = []) {
  for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
    if (['tests', 'node_modules'].includes(entry.name)) continue;
    const full = path.join(dir, entry.name);
    if (entry.isDirectory()) walk(full, filter, acc);
    else if (filter(full)) acc.push(full);
  }
  return acc;
}

const rel = (file) => path.relative(ROOT, file).replace(/\\/g, '/');

/* ------------------------------ Fixtures ------------------------------ */
let apiServer;
let apiOrigin;
let apiPort;
let sitePort;
let site;
let deadSitePort;
let deadSite;
let deadApiPort;
const upstreamCalls = [];

before(async () => {
  apiPort = await freePort();
  apiServer = http.createServer((req, res) => {
    const chunks = [];
    req.on('data', (chunk) => chunks.push(chunk));
    req.on('end', () => {
      const raw = Buffer.concat(chunks).toString('utf8');
      upstreamCalls.push({ method: req.method, url: req.url, headers: req.headers, raw });
      if (req.url.startsWith('/api/v1/policies/')) {
        res.writeHead(404);
        return res.end();
      }
      if (req.url === '/api/v1/community/code-index') {
        res.writeHead(200, { 'Content-Type': 'application/json' });
        return res.end(JSON.stringify({ success: true, data: ['BNS Section 1', 'BNSS Section 1'] }));
      }
      if (req.url === '/api/v1/apps/client/contacts') {
        res.writeHead(200, { 'Content-Type': 'application/json' });
        return res.end(JSON.stringify({ success: true, data: { custom_services: [] } }));
      }
      if (req.url.startsWith('/api/v1/boom')) {
        res.writeHead(422, { 'Content-Type': 'application/json', 'X-Upstream': 'mock' });
        res.end(JSON.stringify({ success: false, error: { code: 'VALIDATION_FAILED', message: 'Nope.' } }));
        return;
      }
      res.writeHead(200, { 'Content-Type': 'application/json', 'X-Upstream': 'mock' });
      res.end(
        JSON.stringify({
          success: true,
          method: req.method,
          url: req.url,
          host: req.headers.host,
          contentType: req.headers['content-type'] || null,
          authorization: req.headers.authorization || null,
          idempotency: req.headers['idempotency-key'] || null,
          body: raw,
        }),
      );
    });
  });
  await new Promise((resolve) => apiServer.listen(apiPort, '127.0.0.1', resolve));
  apiOrigin = `http://127.0.0.1:${apiPort}`;

  sitePort = await freePort();
  site = startSite(sitePort, apiOrigin);
  await waitFor(`http://127.0.0.1:${sitePort}/healthz`);

  deadApiPort = await freePort();
  deadSitePort = await freePort();
  deadSite = startSite(deadSitePort, `http://127.0.0.1:${deadApiPort}`);
  await waitFor(`http://127.0.0.1:${deadSitePort}/healthz`);
});

after(async () => {
  for (const child of [site, deadSite]) {
    if (child && !child.killed) child.kill();
  }
  if (apiServer) await new Promise((resolve) => apiServer.close(resolve));
});

const url = (pathname) => `http://127.0.0.1:${sitePort}${pathname}`;

/* ------------------------------- Server ------------------------------- */
test('healthz reports status and API origin', async () => {
  const res = await fetch(url('/healthz'));
  assert.equal(res.status, 200);
  assert.match(res.headers.get('content-type'), /application\/json/);
  assert.deepEqual(await res.json(), { status: 'ok', api_origin: apiOrigin });
});

test('every page is served as HTML with no-cache', async () => {
  for (const page of PAGES) {
    const res = await fetch(url(page));
    assert.equal(res.status, 200, `${page} should return 200`);
    assert.match(res.headers.get('content-type'), /text\/html/, `${page} content type`);
    assert.equal(res.headers.get('cache-control'), 'no-cache', `${page} cache policy`);
    const html = await res.text();
    assert.match(html, /<div id="site-header">/, `${page} has header mount`);
    assert.match(html, /<div id="site-footer">/, `${page} has footer mount`);
  }
});

test('clean URLs resolve without trailing slash or .html', async () => {
  const pairs = [
    ['/lawyers', '/lawyers/'],
    ['/qa', '/qa/'],
    ['/login', '/login/'],
    ['/register-lawyer', '/register-lawyer/'],
    ['/app', '/app/'],
    ['/checkout', '/checkout/'],
    ['/dashboard', '/dashboard/'],
    ['/contact', '/contact/'],
    ['/privacy', '/privacy/'],
    ['/terms', '/terms/'],
    ['/refund-policy', '/refund-policy/'],
    ['/grievance', '/grievance/'],
    ['/lawyers/profile', '/lawyers/profile.html'],
    ['/services/ai-lawyer', '/services/ai-lawyer/'],
  ];
  for (const [clean, canonical] of pairs) {
    const cleanRes = await fetch(url(clean));
    const canonicalRes = await fetch(url(canonical));
    assert.equal(cleanRes.status, 200, `${clean} should resolve`);
    assert.equal(canonicalRes.status, 200, `${canonical} should resolve`);
    assert.equal(await cleanRes.text(), await canonicalRes.text(), `${clean} matches ${canonical}`);
  }
});

test('unknown paths return the custom 404 page', async () => {
  for (const missing of ['/definitely-missing', '/services/unknown-service/', '/lawyers/nobody']) {
    const res = await fetch(url(missing));
    assert.equal(res.status, 404, `${missing} should be 404`);
    assert.match(res.headers.get('content-type'), /text\/html/);
    const body = await res.text();
    assert.match(body, /This page could not be found/);
  }
});

test('path traversal attempts never escape the website root', async () => {
  const rawStatus = (rawPath) =>
    new Promise((resolve, reject) => {
      const req = http.request({ host: '127.0.0.1', port: sitePort, path: rawPath, method: 'GET' }, (res) => {
        res.resume();
        res.on('end', () => resolve(res.statusCode));
      });
      req.on('error', reject);
      req.end();
    });
  /* Note: WHATWG URL parsing collapses literal "%2e%2e/" dot segments before the
     server sees them, which can only land inside the website root. The encoded
     separator forms below are the ones that could actually escape it. */
  for (const attempt of ['/%2e%2e%2fserver.js', '/..%5cserver.js', '/..%5c..%5cbackend%5c.env', '/assets/%2e%2e/%2e%2e/backend/.env', '/assets/..%2f..%2fbackend%2f.env', '/..%2f..%2fbackend%2f.env']) {
    assert.equal(await rawStatus(attempt), 404, `${attempt} must not be served`);
  }
});

test('non-GET methods on static paths return 405', async () => {
  const res = await fetch(url('/'), { method: 'POST' });
  assert.equal(res.status, 405);
  assert.equal(res.headers.get('allow'), 'GET, HEAD');
});

test('HEAD requests return headers without a body', async () => {
  const res = await fetch(url('/'), { method: 'HEAD' });
  assert.equal(res.status, 200);
  assert.equal((await res.text()).length, 0);
});

/* ------------------------------- Assets ------------------------------- */
test('CSS and JS assets have correct types and are revalidated', async () => {
  const css = await fetch(url('/assets/css/style.css'));
  assert.equal(css.status, 200);
  assert.match(css.headers.get('content-type'), /text\/css/);
  assert.equal(css.headers.get('cache-control'), 'no-cache');

  const js = await fetch(url('/assets/js/app.js'));
  assert.equal(js.status, 200);
  assert.match(js.headers.get('content-type'), /text\/javascript/);
  assert.equal(js.headers.get('cache-control'), 'no-cache');
  assert.equal(js.headers.get('x-content-type-options'), 'nosniff');
});

test('brand images are cached for one hour', async () => {
  for (const [file, type] of [
    ['/assets/img/lawqik_wordmark.png', /image\/png/],
    ['/assets/img/favicon.svg', /image\/svg\+xml/],
    ['/assets/img/avatars/lawyer-8.svg', /image\/svg\+xml/],
  ]) {
    const res = await fetch(url(file));
    assert.equal(res.status, 200, file);
    assert.match(res.headers.get('content-type'), type, file);
    assert.equal(res.headers.get('cache-control'), 'public, max-age=3600', file);
  }
});

test('every local script, stylesheet and image referenced in HTML exists', async () => {
  const htmlFiles = walk(ROOT, (file) => file.endsWith('.html'));
  assert.ok(htmlFiles.length >= 15, 'expected the full set of HTML pages');
  const checked = new Set();
  for (const file of htmlFiles) {
    const html = fs.readFileSync(file, 'utf8');
    const refs = [
      ...html.matchAll(/<script[^>]+src="([^"]+)"/g),
      ...html.matchAll(/<link[^>]+rel="(?:stylesheet|icon)"[^>]+href="([^"]+)"/g),
      ...html.matchAll(/<img[^>]+src="([^"]+)"/g),
    ].map((match) => match[1]);
    for (const ref of refs) {
      if (!ref.startsWith('/') || ref.startsWith('//')) {
        assert.match(ref, /^(https:\/\/|data:image\/|#)/, `${rel(file)} has an unexpected asset reference ${ref}`);
        continue;
      }
      const clean = ref.split(/[?#]/)[0];
      if (checked.has(clean)) continue;
      checked.add(clean);
      const res = await fetch(url(clean));
      assert.equal(res.status, 200, `${rel(file)} references missing asset ${ref}`);
    }
  }
  assert.ok(checked.size > 15, 'expected to verify a meaningful number of assets');
});

test('CSS url() references resolve', async () => {
  const css = fs.readFileSync(path.join(ROOT, 'assets/css/style.css'), 'utf8');
  const refs = [...css.matchAll(/url\((['"]?)(\/[^)'"]+)\1\)/g)].map((match) => match[2]);
  for (const ref of new Set(refs)) {
    const res = await fetch(url(ref));
    assert.equal(res.status, 200, `style.css references missing asset ${ref}`);
  }
});

test('every JavaScript file passes a syntax check', () => {
  const files = walk(path.join(ROOT, 'assets/js'), (file) => file.endsWith('.js'));
  assert.ok(files.length >= 10);
  for (const file of files) {
    const result = spawnSync(process.execPath, ['--check', file], { encoding: 'utf8' });
    assert.equal(result.status, 0, `${rel(file)} failed syntax check: ${result.stderr}`);
  }
});

/* ------------------------------- Links -------------------------------- */
test('internal links in every page resolve', async () => {
  const htmlFiles = walk(ROOT, (file) => file.endsWith('.html'));
  const checked = new Map();
  for (const file of htmlFiles) {
    const html = fs.readFileSync(file, 'utf8');
    const hrefs = [...html.matchAll(/href="([^"]+)"/g)].map((match) => match[1]);
    for (const href of hrefs) {
      if (!href.startsWith('/') || href.startsWith('//') || href.startsWith('/api/')) continue;
      const clean = href.split(/[?#]/)[0] || '/';
      if (checked.has(clean)) continue;
      const res = await fetch(url(clean));
      checked.set(clean, res.status);
      assert.equal(res.status, 200, `${rel(file)} links to missing page ${href}`);
    }
  }
  assert.ok(checked.size >= 12, 'expected to verify a meaningful number of links');
});

/* ----------------------------- API proxy ------------------------------ */
test('API proxy forwards method, path, query and headers', async () => {
  upstreamCalls.length = 0;
  const res = await fetch(url('/api/v1/health?probe=1&x=two'), {
    headers: { Authorization: 'Bearer test-token', 'X-Custom': 'abc' },
  });
  assert.equal(res.status, 200);
  assert.equal(res.headers.get('x-upstream'), 'mock');
  const payload = await res.json();
  assert.equal(payload.method, 'GET');
  assert.equal(payload.url, '/api/v1/health?probe=1&x=two');
  assert.equal(payload.host, `127.0.0.1:${apiPort}`);
  assert.equal(payload.authorization, 'Bearer test-token');
  assert.equal(upstreamCalls.length, 1);
  assert.equal(upstreamCalls[0].headers['x-custom'], 'abc');
});

test('API proxy forwards JSON bodies and idempotency keys', async () => {
  const body = JSON.stringify({ code: 'FAMILY10', consultation_id: 1 });
  const res = await fetch(url('/api/v1/payments/orders'), {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'Idempotency-Key': 'key-123' },
    body,
  });
  assert.equal(res.status, 200);
  const payload = await res.json();
  assert.equal(payload.method, 'POST');
  assert.equal(payload.url, '/api/v1/payments/orders');
  assert.equal(payload.body, body);
  assert.equal(payload.contentType, 'application/json');
  assert.equal(payload.idempotency, 'key-123');
});

test('API proxy passes upstream error statuses through unchanged', async () => {
  const res = await fetch(url('/api/v1/boom'));
  assert.equal(res.status, 422);
  const payload = await res.json();
  assert.equal(payload.success, false);
  assert.equal(payload.error.code, 'VALIDATION_FAILED');
});

test('API proxy returns a 502 envelope when the backend is unreachable', async () => {
  const res = await fetch(`http://127.0.0.1:${deadSitePort}/api/v1/health`);
  assert.equal(res.status, 502);
  const payload = await res.json();
  assert.equal(payload.success, false);
  assert.equal(payload.error.code, 'API_UNREACHABLE');
  assert.match(payload.error.message, /not reachable/);
});

/* -------------------------- Content & policy -------------------------- */
test('public pages contain no hardcoded service prices', () => {
  const files = [
    ...walk(ROOT, (file) => file.endsWith('.html')),
    ...walk(path.join(ROOT, 'assets/js'), (file) => file.endsWith('.js')),
  ];
  const rupeeAmount = /₹\s*\d|Rs\.?\s*\d{2,}|INR\s*\d/;
  const priceLiterals = [
    '49900', '58882', '99800', '149700', '79900', '159800', '239700', '99900', '199800', '299700',
    '39900', '69900', '149900', '199900', '499900',
  ];
  for (const file of files) {
    const text = fs.readFileSync(file, 'utf8');
    assert.doesNotMatch(text, rupeeAmount, `${rel(file)} contains a hardcoded rupee amount`);
    for (const literal of priceLiterals) {
      assert.ok(!text.includes(literal), `${rel(file)} contains hardcoded price literal ${literal}`);
    }
  }
});

test('no gateway keys, API secrets or backend credentials are embedded', () => {
  const files = [
    ...walk(ROOT, (file) => file.endsWith('.html')),
    ...walk(path.join(ROOT, 'assets'), (file) => /\.(js|css|svg)$/.test(file)),
  ];
  const secret = /sk_live_[A-Za-z0-9]|sk_test_[A-Za-z0-9]|rzp_live_[A-Za-z0-9]|rzp_test_[A-Za-z0-9]|AIza[0-9A-Za-z_-]{20,}|-----BEGIN [A-Z ]*PRIVATE KEY-----/;
  for (const file of files) {
    const text = fs.readFileSync(file, 'utf8');
    assert.doesNotMatch(text, secret, `${rel(file)} appears to contain a secret key`);
  }
});

test('demo login helper is hidden by default and gated to localhost', () => {
  const loginHtml = fs.readFileSync(path.join(ROOT, 'login/index.html'), 'utf8');
  assert.match(loginHtml, /id="demoBox"[^>]*hidden/, 'demo box must start hidden');
  assert.match(loginHtml, /id="demoFill"/);

  const authJs = fs.readFileSync(path.join(ROOT, 'assets/js/auth.js'), 'utf8');
  const gate = authJs.indexOf('if (demoBox && isLocalHost())');
  assert.ok(gate > 0, 'demo helper must be gated on localhost');
  const beforeGate = authJs.slice(0, gate);
  assert.ok(!beforeGate.includes('Customer123!'), 'demo password must not be used outside the localhost gate');
  const submit = authJs.indexOf("form.addEventListener('submit'", gate);
  assert.ok(authJs.slice(gate, submit).includes('Customer123!'), 'demo fill lives inside the localhost gate');
  assert.ok(!/\.value\s*=\s*['"]customer@example\.test['"]/.test(beforeGate), 'login fields are not prefilled on load');
});

test('login form posts identifier with customer account type and no hardcoded token', () => {
  const authJs = fs.readFileSync(path.join(ROOT, 'assets/js/auth.js'), 'utf8');
  assert.match(authJs, /'\/auth\/login'/);
  assert.match(authJs, /expected_account_type:\s*'customer'/);
  assert.match(authJs, /identifier:\s*ident/);
});

test('AI Lawyer is always labelled as AI output, separate from advocate advice', () => {
  const aiPage = fs.readFileSync(path.join(ROOT, 'services/ai-lawyer/index.html'), 'utf8');
  assert.match(aiPage, /not advocate advice/i);
  assert.match(aiPage, /not.*advocate|never.*advocate/i);
  const dashboard = fs.readFileSync(path.join(ROOT, 'assets/js/dashboard.js'), 'utf8');
  assert.match(dashboard, /AI generated — not advocate advice/);
  assert.match(dashboard, /never reviewed or approved by an advocate/);
  assert.match(dashboard, /non-withdrawable|non_withdrawable/);
});

test('every page has one h1, a title, a viewport meta and shared chrome', () => {
  for (const file of walk(ROOT, (f) => f.endsWith('.html'))) {
    const html = fs.readFileSync(file, 'utf8');
    assert.match(html, /<title>[^<]+<\/title>/, `${rel(file)} needs a title`);
    assert.match(html, /<meta name="viewport"/, `${rel(file)} needs a viewport meta`);
    assert.equal((html.match(/<h1[\s>]/g) || []).length, 1, `${rel(file)} should have exactly one h1`);
    assert.match(html, /\/assets\/css\/style\.css/, `${rel(file)} should load the shared stylesheet`);
    assert.match(html, /\/assets\/js\/app\.js/, `${rel(file)} should load the shared runtime`);
  }
});

test('navigation links to every service, the lawyer directory and free Q&A', () => {
  const appJs = fs.readFileSync(path.join(ROOT, 'assets/js/app.js'), 'utf8');
  const home = fs.readFileSync(path.join(ROOT, 'index.html'), 'utf8');
  const combined = appJs + home;
  assert.ok(!combined.includes('/services/written-advice/'), 'chat is the only written consultation offer');
  for (const href of [...SERVICE_PAGES.filter(path => path !== '/services/written-advice/'), '/lawyers/', '/qa/']) {
    assert.ok(combined.includes(href), `navigation should link to ${href}`);
  }
});

test('home page carries portal parity sections without removing existing ones', () => {
  const home = fs.readFileSync(path.join(ROOT, 'index.html'), 'utf8');
  const appJs = fs.readFileSync(path.join(ROOT, 'assets/js/app.js'), 'utf8');
  const homeJs = fs.readFileSync(path.join(ROOT, 'assets/js/home.js'), 'utf8');
  for (const marker of [
    'class="hero-ribbon"',
    'id="services"',
    'id="business-services"',
    'id="homeBusinessServices"',
    'id="how-it-works"',
    'id="insights"',
    'id="advocates"',
    'id="community"',
    'id="public-questions"',
    'id="get-the-app"',
    'id="common-questions"',
    'Common questions',
    'Get the LawQik app',
    'Business services',
    'Free questions and answers',
    'id="appDownloadCta"',
  ]) {
    assert.ok(home.includes(marker), `home page should include ${marker}`);
  }
  assert.ok(!home.includes('id="all-services"'), 'the all-services directory section should be removed from home');
  for (const category of ['Consult a lawyer', 'Document review', 'Property services', 'Free help and orders', 'Specialist services']) {
    assert.ok(appJs.includes(category), `main menu should show the ${category} category`);
  }
  for (const service of ['Chat with a lawyer', 'Book a fixed session', 'Audio consultation', 'Video consultation', 'AI document analysis', 'Expert document review', 'Draft a document', 'Court order explanations', 'Property title review', 'Sale deed review', 'Rental agreement', 'Contract review', 'Traffic challan review', 'Free AI chat', 'AI credits', 'My consultations and orders', 'Public questions and answers']) {
    assert.ok(appJs.includes(service), `main menu should list ${service}`);
  }
  assert.ok(appJs.includes("'/apps/client/contacts'"), 'main menu loads backend specialist services');
  assert.ok(appJs.includes('service-fold-links'), 'service groups share one submenu design');
  assert.ok(homeJs.includes("'/apps/client/contacts'"), 'home loads the app download link and business services');
  assert.ok(homeJs.includes('homeBusinessServices'), 'home renders business service cards');
  assert.ok(appJs.includes("href=\"/register-lawyer/\""), 'header and footer link to lawyer registration');
  assert.ok(homeJs.includes("'/community/public-posts'"), 'home loads public questions from the public API');
});

test('lawyer registration page posts to the lawyer endpoint without signing in', () => {
  const page = fs.readFileSync(path.join(ROOT, 'register-lawyer/index.html'), 'utf8');
  assert.match(page, /id="lawyerRegisterForm"/);
  for (const field of ['name', 'display_name', 'username', 'email', 'phone_e164', 'bar_registration_number', 'bar_council', 'password', 'password_confirmation']) {
    assert.match(page, new RegExp(`name="${field}"`), `lawyer registration should include ${field}`);
  }
  const authJs = fs.readFileSync(path.join(ROOT, 'assets/js/auth.js'), 'utf8');
  assert.match(authJs, /'\/auth\/register\/lawyer'/);
  const start = authJs.indexOf('function initRegisterLawyer');
  const end = authJs.indexOf("document.addEventListener('DOMContentLoaded'", start);
  assert.ok(start > 0 && end > start, 'lawyer registration handler should exist');
  assert.ok(!authJs.slice(start, end).includes('Auth.setSession'), 'lawyer registration must not auto sign in');
});

test('language choices across the site are English or Hindi only', () => {
  const files = [
    ...walk(ROOT, (file) => file.endsWith('.html')),
    ...walk(path.join(ROOT, 'assets/js'), (file) => file.endsWith('.js')),
  ];
  let radioValues = 0;
  for (const file of files) {
    const text = fs.readFileSync(file, 'utf8');
    for (const match of text.matchAll(/<input[^>]+name="language"[^>]*>/g)) {
      const value = (match[0].match(/value="([^"]*)"/) || [])[1];
      radioValues += 1;
      assert.ok(['en', 'hi'].includes(value), `${rel(file)} offers unsupported language value "${value}"`);
    }
  }
  assert.ok(radioValues >= 6, 'expected language radios on the written advice, document review and drafting forms');

  const register = fs.readFileSync(path.join(ROOT, 'register/index.html'), 'utf8');
  const select = register.match(/<select[^>]+id="preferred_language"[\s\S]*?<\/select>/);
  assert.ok(select, 'registration has a preferred language select');
  const codes = [...select[0].matchAll(/value="([^"]*)"/g)].map((m) => m[1]).filter(Boolean);
  assert.deepEqual(codes.sort(), ['en', 'hi']);
});

test('footer legal and support pages exist with verified facts and pending notices', () => {
  const appJs = fs.readFileSync(path.join(ROOT, 'assets/js/app.js'), 'utf8');
  for (const href of ['/contact/', '/privacy/', '/terms/', '/refund-policy/', '/grievance/']) {
    assert.ok(appJs.includes(`href="${href}"`), `footer should link to ${href}`);
  }

  const required = {
    'contact/index.html': ['Published contact channels', 'Not yet published', 'data-contact-channels'],
    'privacy/index.html': ['90 days by default', 'original uploaded file', 'Authorised LawQik admin, staff and finance roles', 'Formal policy status: pending'],
    'terms/index.html': ['Formal terms status: pending', 'never advocate advice', 'non-withdrawable', 'applied before tax'],
    'refund-policy/index.html': ['original payment method', 'Once a consultation has started', 'non-withdrawable', 'Formal policy status: pending'],
    'grievance/index.html': ['Formal grievance details: pending', 'Grievance Officer', 'contact page'],
  };
  for (const [file, markers] of Object.entries(required)) {
    const html = fs.readFileSync(path.join(ROOT, file), 'utf8');
    for (const marker of markers) {
      assert.ok(html.includes(marker), `${file} should contain "${marker}"`);
    }
    assert.ok(html.includes('/assets/js/legal.js'), `${file} should load legal.js`);
  }
  const legalJs = fs.readFileSync(path.join(ROOT, 'assets/js/legal.js'), 'utf8');
  assert.match(legalJs, /\/apps\/client\/contacts/);
  assert.match(legalJs, /safeHref/);
});

test('checkout keeps the issued payment and refund terms appear before payment', () => {
  const checkoutJs = fs.readFileSync(path.join(ROOT, 'assets/js/checkout.js'), 'utf8');
  for (const snippet of [
    'const stored = Pending.get();',
    'payment: stored && stored.payment ? stored.payment : null,',
    'checkout: stored && stored.checkout ? stored.checkout : null,',
    "if (type === 'manual') payManual();",
    "else if (type === 'razorpay_order') payRazorpay();",
  ]) {
    assert.ok(checkoutJs.includes(snippet), `checkout should contain ${snippet}`);
  }
  for (const label of ['written_advice', 'document_analysis', 'document_analysis_review', 'drafting', 'ai_credits', 'consultation']) {
    assert.ok(checkoutJs.includes(`'${label}'`), `checkout refund terms should cover ${label}`);
  }
  for (const term of ['original payment method', 'non-withdrawable', 'not refunded', 'generated report is deleted', 'completed draft can no longer be cancelled']) {
    assert.ok(checkoutJs.includes(term), `checkout refund terms should mention ${term}`);
  }
  assert.ok((checkoutJs.match(/refundTermsMarkup\(\)/g) || []).length >= 2, 'refund terms should render in both the review and payment steps');
});

test('home fee labels only add GST when the fee API returns tax', () => {
  const homeJs = fs.readFileSync(path.join(ROOT, 'assets/js/home.js'), 'utf8');
  for (const snippet of ["/document-analysis/fees", "/drafting/types", 'tax > 0', '+ GST']) {
    assert.ok(homeJs.includes(snippet), `home fee loader should contain ${snippet}`);
  }
});

test('service illustrations are distinct, topic-specific and cache-busted', () => {
  const illustrations = [
    ['hero-consultation.svg', '0 0 800 816', ['Advocate', 'Client', 'Laptop on the desk']],
    ['consultation.svg', '0 0 800 560', ['Call controls', 'Advocate (main call)', 'Client picture-in-picture']],
    ['written-advice.svg', '0 0 800 560', ['Envelope behind', 'Letter sheet', 'Fountain pen']],
    ['document-review.svg', '0 0 800 560', ['Magnifying glass', 'highlighted clause', 'Risk callouts']],
    ['legal-drafting.svg', '0 0 800 560', ['Parchment scroll', 'Quill pen', 'Ink bottle']],
    ['ai-lawyer.svg', '0 0 800 560', ['AI orb mascot', 'Suggestion chips', 'circuit']],
    ['business-services.svg', '0 0 800 560', ['storefront', 'office tower', 'Compliance clipboard']],
    ['community-qa.svg', '0 0 800 560', ['Giant question bubble', 'Giant answer bubble', 'Advocate (right)']],
  ];
  const seenBodies = new Set();
  const backgrounds = new Set();
  for (const [file, viewBox, topics] of illustrations) {
    const full = path.join(ROOT, 'assets/img', file);
    assert.ok(fs.existsSync(full), `${file} should exist`);
    const svg = fs.readFileSync(full, 'utf8');
    assert.ok(seenBodies.size === 0 || !seenBodies.has(svg), `${file} duplicates another illustration`);
    seenBodies.add(svg);
    assert.match(svg, new RegExp(`viewBox="${viewBox}"`), `${file} should keep its viewBox`);
    assert.match(svg, /role="img"[^>]*aria-label="[^"]+"/, `${file} needs an aria-label`);
    assert.ok(!/<image\b|href="https?:/.test(svg), `${file} should be self-contained vector art`);
    for (const topic of topics) {
      assert.ok(svg.toLowerCase().includes(topic.toLowerCase()), `${file} should depict ${topic}`);
    }
    const firstStop = svg.match(/<stop offset="0" stop-color="(#[0-9A-Fa-f]{6})"/);
    assert.ok(firstStop, `${file} should define a background gradient`);
    backgrounds.add(firstStop[1].toUpperCase());
  }
  assert.ok(backgrounds.size >= 6, 'illustrations should use a varied set of background tones');

  const illustrationNames = new Set(illustrations.map(([name]) => name));
  let illustrationRefs = 0;
  for (const file of [...walk(ROOT, (f) => f.endsWith('.html')), path.join(ROOT, 'assets/css/style.css')]) {
    const text = fs.readFileSync(file, 'utf8');
    for (const match of text.matchAll(/\/assets\/img\/([a-z0-9-]+\.svg)(\?[^"')\s>]*)?/g)) {
      if (!illustrationNames.has(match[1])) continue;
      assert.equal(match[2], '?v=2', `${rel(file)} references ${match[1]} without a cache-busting version`);
      illustrationRefs += 1;
    }
  }
  assert.ok(illustrationRefs > 0, 'existing illustration references remain versioned');
  const home = fs.readFileSync(path.join(ROOT, 'index.html'), 'utf8');
  for (const name of ['instant', 'review', 'drafting', 'ai']) {
    assert.ok(home.includes(`/assets/img/service-${name}-photo.jpg`));
  }
});

test('Homepage help options link to services and photos have descriptive alt text', () => {
  const home = fs.readFileSync(path.join(ROOT, 'index.html'), 'utf8');
  const css = fs.readFileSync(path.join(ROOT, 'assets/css/style.css'), 'utf8');

  for (const [file, width, height] of [
    ['legal-help-instantly.png', 1344, 756],
    ['document-review-slide.png', 1672, 941],
    ['free-question-slide.png', 1672, 941],
  ]) {
    const full = path.join(ROOT, 'assets/img', file);
    assert.ok(fs.existsSync(full), `${file} should stay in assets/img`);
    const bytes = fs.readFileSync(full);
    assert.deepEqual([...bytes.subarray(0, 8)], [0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a], `${file} should be a PNG`);
    assert.equal(bytes.readUInt32BE(16), width, `${file} width`);
    assert.equal(bytes.readUInt32BE(20), height, `${file} height`);
  }

  const heroStart = home.indexOf('<section class="hero-home">');
  const heroEnd = home.indexOf('</section>', heroStart);
  const hero = home.slice(heroStart, heroEnd);
  assert.match(hero, /action="\/lawyers\/" method="get"/);
  assert.ok(hero.includes('id="heroAppCta" href="/app/"'));
  assert.ok(hero.includes('Verified advocates'));

  const helpStart = home.indexOf('id="insights"');
  const help = home.slice(helpStart, home.indexOf('</section>', helpStart));
  for (const href of ['/services/instant-legal-advice/', '/services/document-review/', '/ask-a-free-question/']) {
    assert.ok(help.includes(`href="${href}"`), `help options should link to ${href}`);
  }

  const communityStart = home.indexOf('id="community"');
  const communityEnd = home.indexOf('</section>', communityStart);
  assert.ok(home.slice(communityStart, communityEnd).includes('community-mobile.jpg'), 'community should have its own image');

  const faqStart = home.indexOf('id="common-questions"');
  const faqEnd = home.indexOf('</section>', faqStart);
  assert.ok(home.slice(faqStart, faqEnd).includes('faq-consultation.jpg'), 'FAQ should show an advocate explaining a document');

  const photos = Array.from(home.matchAll(/src="(\/assets\/img\/[^"?]+\.jpg)/g), m => m[1]);
  assert.equal(new Set(photos).size, photos.length, 'Homepage photos must be unique');
  for (const photo of photos) assert.ok(fs.existsSync(path.join(ROOT, photo)), photo);
  const reinstatedRefs = [...home.matchAll(/src="\/assets\/img\/(?:legal-help-instantly|document-review-slide|free-question-slide|community-mobile|faq-consultation)\.jpg(?:\?v=\d+)?"\s+alt="([^"]+)"/g)];
  assert.equal(reinstatedRefs.length, 2, 'community and FAQ photos should have descriptive alt text');
  for (const match of reinstatedRefs) {
    assert.ok(match[1].trim().length > 10, 'reinstated artwork needs meaningful alt text');
  }
});

test('main menu merges admin-managed services, document types and service-card settings', () => {
  const appJs = fs.readFileSync(path.join(ROOT, 'assets/js/app.js'), 'utf8');
  for (const marker of [
    "'/apps/client/contacts'",
    'contacts.service_cards',
    'contacts.custom_services',
    'contacts.document_types',
    'featured_business',
    'document_drafting',
    'buildMenu(contacts)',
    "const desktop = $('#serviceMenu')",
    "const mobile = $('#mobileServiceGroups')",
    'serviceMenuMarkup(resolvedMenu)',
    'mobileServicesMarkup(resolvedMenu)',
    'loadMenuServices();',
  ]) {
    assert.ok(appJs.includes(marker), `dynamic main menu should include ${marker}`);
  }
  assert.ok(!appJs.includes('loadMenuSpecialists'), 'old specialist-only menu loader should be removed');
  assert.ok(!appJs.includes("tag: '6 services'"), 'service metadata should not hardcode six services');

  const start = appJs.indexOf('  const SERVICE_CATEGORIES = [');
  const end = appJs.indexOf('  let resolvedMenu = null;');
  assert.ok(start > 0 && end > start, 'menu builder functions should be discoverable');
  const escapeHtml = (value) =>
    String(value ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  const builder = new Function(
    'esc',
    'icon',
    `${appJs.slice(start, end)}; return { buildMenu, serviceMenuMarkup, mobileServicesMarkup, businessMenu };`,
  )(escapeHtml, () => '<svg></svg>');

  const contacts = {
    service_cards: {
      'Chat with a Lawyer': { label: 'Chat now', active: true, position: 9 },
      'Find a Lawyer': { label: 'Find a Lawyer', active: false, position: 1 },
      'Written Advice': { label: 'Written opinion', active: true, position: 2 },
    },
    custom_services: [
      { public_id: 'PUB_BIZ', title: 'Factory Licence', description: 'Factory licence help', featured_business: true, document_drafting: false },
      { public_id: 'PUB_DRAFT', title: 'Will Draft', description: 'Will drafting', featured_business: false, document_drafting: true },
      { public_id: 'PUB_SPEC', title: 'Arbitration Help', description: 'Arbitration support', featured_business: false, document_drafting: false },
    ],
    document_types: [
      { name: 'New Admin Doc Type' },
      { name: 'Contract Review' },
      { name: 'New Admin Doc Type' },
    ],
  };
  const menu = builder.buildMenu(contacts);
  const consult = menu.categories.find((category) => category.title === 'Consult a lawyer');
  assert.ok(consult, 'consult category should remain');
  const consultNames = consult.items.map((item) => item.name);
  assert.ok(consultNames.includes('Chat now'), 'admin label should rename a menu item');
  assert.ok(!consultNames.includes('Find a Lawyer'), 'admin active=false should hide a menu item');
  assert.ok(!consultNames.includes('Written opinion'), 'renaming retired written advice must not recreate it');
  assert.ok(consultNames.includes('Audio consultation'), 'built-in services should remain');
  assert.equal(consultNames[consultNames.length - 1], 'Chat now', 'admin position should reorder items');

  const byKey = Object.fromEntries([...menu.categories, ...menu.extras].map((extra) => [extra.key, extra]));
  const docTypes = byKey['document-types'];
  assert.ok(docTypes, 'admin document types should be added');
  const docTypeLinks = docTypes.items.map((item) => `${item.name}|${item.href}`);
  assert.ok(docTypeLinks.includes('New Admin Doc Type|/services/document-review/?document=New%20Admin%20Doc%20Type'));
  assert.equal(docTypes.items.filter((item) => item.name === 'New Admin Doc Type').length, 1, 'duplicate document types are removed');
  assert.ok(!docTypes.items.some((item) => item.name === 'Contract Review'), 'document types already in the base menu are not duplicated');

  assert.deepEqual(menu.groups[0].items.map((item) => item.name), ['Factory Licence']);
  assert.ok(menu.groups[0].items[0].href.includes('/services/business-services/?service=PUB_BIZ'));
  assert.deepEqual(byKey['document-drafting'].items.map((item) => item.name), ['Draft a document', 'Will Draft']);
  assert.ok(byKey['document-drafting'].items[1].href.includes('/legal-drafting/?service=PUB_DRAFT'));
  assert.deepEqual(byKey['specialists'].items.map((item) => item.name), ['Arbitration Help']);
  assert.ok(byKey['specialists'].items[0].href.includes('?service=PUB_SPEC'));

  const desktopHtml = builder.serviceMenuMarkup(menu);
  assert.ok(!desktopHtml.includes('/services/business-services/') && !desktopHtml.includes('Contract review'));
  assert.ok(builder.businessMenu(menu.groups).includes('Contract review'));
  assert.ok(!builder.businessMenu(menu.groups).includes('Will Draft'));
  assert.ok(!desktopHtml.includes('Factory Licence') && desktopHtml.includes('New Admin Doc Type'));
  assert.ok(desktopHtml.includes('Chat now') && !desktopHtml.includes('>Find a Lawyer<'));
  const mobileHtml = builder.mobileServicesMarkup(menu);
  assert.equal(mobileHtml, desktopHtml);
  assert.ok(!mobileHtml.includes('Factory Licence') && mobileHtml.includes('Will Draft') && mobileHtml.includes('Arbitration Help'));

  const mixed = builder.buildMenu({ custom_services: [
    { public_id: 'GST', title: 'GST Filing', document_drafting: true },
    { public_id: 'LIC', title: 'Trade Licence' },
  ] });
  assert.doesNotMatch(builder.serviceMenuMarkup(mixed), /GST Filing|Trade Licence/);
  assert.match(builder.businessMenu(mixed.groups), /GST Filing/);
  assert.match(builder.businessMenu(mixed.groups), /Trade Licence/);

  const xss = builder.buildMenu({
    custom_services: [{ public_id: 'PUB_XSS', title: '<img src=x onerror=alert(1)>', description: 'x' }],
  });
  const xssHtml = builder.serviceMenuMarkup(xss);
  assert.ok(xssHtml.includes('&lt;img src=x onerror=alert(1)&gt;'));
  assert.ok(!xssHtml.includes('<img src=x'));

  const fallback = builder.buildMenu(null);
  assert.ok(JSON.stringify(fallback.categories).includes('/services/instant-legal-advice/'));
  assert.ok(JSON.stringify(fallback.categories).includes('/lawyers/'));
  assert.ok(JSON.stringify(fallback.categories).includes('/qa/'));
  assert.ok(builder.businessMenu(fallback.groups).includes('All business services'));
  const businessMenu = builder.buildMenu({ custom_services: ['GST Filing', 'Trademark Renewal', 'FSSAI State Licence', 'Private Limited Company Registration'].map((title, id) => ({
    title, public_id: 'SVC' + id, total_minor: 79900, featured_business: true,
  })) });
  for (const legal of [builder.serviceMenuMarkup(businessMenu), builder.mobileServicesMarkup(businessMenu)]) {
    assert.ok(!legal.includes('GST Filing'));
    const html = builder.businessMenu(businessMenu.groups);
    for (const heading of ['Company registration', 'GST and tax', 'Trademarks and IP', 'Licences and permits']) assert.ok(html.includes(heading));
    assert.equal(html.split('₹799').length - 1, 4);
    assert.equal(html.split('GST Filing').length - 1, 1);
  }
});

test('public pages avoid unsupported claims and backend wording', () => {
  const files = [
    ...walk(ROOT, (file) => file.endsWith('.html')),
    ...walk(path.join(ROOT, 'assets'), (file) => /\.(js|css)$/.test(file)),
  ];
  for (const file of files) {
    const text = fs.readFileSync(file, 'utf8');
    assert.ok(!/backend|Backend/.test(text), `${rel(file)} still contains backend wording`);
    assert.ok(!/within 12 hours/i.test(text), `${rel(file)} contains an unsupported 12-hour claim`);
    assert.ok(!/delete a report earlier|delete a report sooner/i.test(text), `${rel(file)} claims a report-delete UI that does not exist`);
  }
});

test('app preview has three service links on each side and a download fallback', () => {
  const html = fs.readFileSync(path.join(ROOT, 'index.html'), 'utf8');
  const promo = html.split('id="get-the-app"')[1].split('</section>')[0];
  const sides = promo.split('class="app-preview"');
  assert.equal(sides.length, 2);
  for (const side of sides) assert.equal(side.match(/class="service-ribbon" href="/g)?.length, 3);
  assert.match(promo, /id="appDownloadCta"[^>]+href="\/app\/"/);
  assert.ok(fs.existsSync(path.join(ROOT, 'assets/img/lawqik-app-screen.png')));
});

test('the public question page keeps private account fields separate from publishing', () => {
  const page = fs.readFileSync(path.join(ROOT, 'ask-a-free-question/index.html'), 'utf8');
  const question = page.split('id="qaAskForm"')[1].split('</form>')[0];
  for (const field of ['qaRegion', 'qaAskCategory', 'qaAskTitle', 'qaAskBody', 'qaAlias']) assert.ok(question.includes(field));
  const regions = question.split('id="qaRegion"')[1].split('</select>')[0];
  assert.equal((regions.match(/<option>/g) || []).length, 36);
  assert.ok(regions.includes('Keep private') && regions.includes('Kerala'));
  assert.doesNotMatch(question, /type="(email|tel|password)"/);
  assert.match(page, /form="qaAskForm" id="qaAskSubmit" disabled/);
  const shared = fs.readFileSync(path.join(ROOT, 'assets/js/app.js'), 'utf8');
  assert.ok(shared.match(/href="\/ask-a-free-question\/"/g).length >= 2);
  for (const label of ['Legal Services', 'Business Services']) assert.ok(shared.includes('<summary>' + label));
});
