#!/usr/bin/env node
/**
 * LawQik website dev/preview server.
 *
 * - Serves the static marketing site from this folder.
 * - Proxies /api/* to the existing Laravel backend so the browser talks to a
 *   single origin (no CORS changes required in the backend).
 *
 * Usage:
 *   node server.js                 # http://127.0.0.1:8090 -> API https://lawqik-production.up.railway.app
 *   PORT=9000 API_ORIGIN=http://127.0.0.1:8001 node server.js
 *
 * Port 8090 is chosen so the website does not collide with the backend's local
 * Reverb broadcast port (8080 in backend/.env).
 *
 * Zero dependencies.
 */
import { publicResponse } from './public-pages.js';
import http from 'node:http';
import https from 'node:https';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __filename = fileURLToPath(import.meta.url);
const ROOT = path.dirname(__filename);
const PORT = Number(process.env.PORT || 8090);
const HOST = process.env.HOST || '127.0.0.1';
const API_ORIGIN = (process.env.API_ORIGIN || 'https://lawqik-production.up.railway.app').replace(/\/+$/, '');
const API_URL = new URL(API_ORIGIN);

const MIME = {
  '.html': 'text/html; charset=utf-8',
  '.css': 'text/css; charset=utf-8',
  '.js': 'text/javascript; charset=utf-8',
  '.mjs': 'text/javascript; charset=utf-8',
  '.json': 'application/json; charset=utf-8',
  '.svg': 'image/svg+xml',
  '.png': 'image/png',
  '.jpg': 'image/jpeg',
  '.jpeg': 'image/jpeg',
  '.webp': 'image/webp',
  '.gif': 'image/gif',
  '.ico': 'image/x-icon',
  '.woff': 'font/woff',
  '.woff2': 'font/woff2',
  '.txt': 'text/plain; charset=utf-8',
  '.map': 'application/json; charset=utf-8',
  '.webmanifest': 'application/manifest+json',
};

function log(...args) {
  const stamp = new Date().toISOString().slice(11, 19);
  console.log(`[${stamp}]`, ...args);
}

function sendJson(res, status, payload) {
  const body = JSON.stringify(payload);
  res.writeHead(status, {
    'Content-Type': 'application/json; charset=utf-8',
    'Content-Length': Buffer.byteLength(body),
    'Cache-Control': 'no-store',
  });
  res.end(body);
}

function proxyApi(req, res, pathname) {
  const targetPath = `${pathname}${req.url.includes('?') ? req.url.slice(req.url.indexOf('?')) : ''}`;
  const headers = { ...req.headers, host: API_URL.host };
  delete headers['accept-encoding'];
  delete headers.connection;

  const transport = API_URL.protocol === 'https:' ? https : http;
  const upstream = transport.request(
    {
      protocol: API_URL.protocol,
      hostname: API_URL.hostname,
      port: API_URL.port || (API_URL.protocol === 'https:' ? 443 : 80),
      method: req.method,
      path: targetPath,
      headers,
    },
    (upstreamRes) => {
      const responseHeaders = { ...upstreamRes.headers };
      delete responseHeaders['transfer-encoding'];
      delete responseHeaders.connection;
      res.writeHead(upstreamRes.statusCode || 502, responseHeaders);
      upstreamRes.pipe(res);
    },
  );

  upstream.on('error', (error) => {
    log('API proxy error:', error.message);
    if (!res.headersSent) {
      sendJson(res, 502, {
        success: false,
        message: 'The LawQik API server is not reachable.',
        error: {
          code: 'API_UNREACHABLE',
          message:
            'The LawQik API server is not reachable. Start the backend on ' +
            API_ORIGIN +
            ' and try again.',
          details: [],
        },
        meta: { request_id: null, timestamp: new Date().toISOString() },
      });
    } else {
      res.destroy();
    }
  });

  upstream.setTimeout(15000, () => upstream.destroy(new Error('API request timed out')));
  req.on('aborted', () => upstream.destroy());
  req.pipe(upstream);
}

function resolveStatic(pathname) {
  let decoded;
  try {
    decoded = decodeURIComponent(pathname);
  } catch {
    return null;
  }
  if (decoded.includes('\0')) return null;

  const relative = decoded.replace(/^\/+/, '');
  const candidate = path.resolve(ROOT, relative);
  if (candidate !== ROOT && !candidate.startsWith(ROOT + path.sep)) return null;

  const candidates = [];
  if (decoded.endsWith('/')) {
    candidates.push(path.join(candidate, 'index.html'));
  } else {
    candidates.push(candidate);
    if (!path.extname(candidate)) {
      candidates.push(path.join(candidate, 'index.html'));
      candidates.push(`${candidate}.html`);
    }
  }

  for (const file of candidates) {
    try {
      const stat = fs.statSync(file);
      if (stat.isFile()) return { file, stat };
    } catch {
      /* keep looking */
    }
  }
  return null;
}

function serveStatic(req, res, pathname) {
  if (req.method !== 'GET' && req.method !== 'HEAD') {
    res.writeHead(405, { Allow: 'GET, HEAD', 'Content-Type': 'text/plain; charset=utf-8' });
    res.end('Method not allowed');
    return;
  }

  const found = resolveStatic(pathname);
  if (!found) {
    const notFound = path.join(ROOT, '404.html');
    if (fs.existsSync(notFound)) {
      const body = fs.readFileSync(notFound);
      res.writeHead(404, {
        'Content-Type': 'text/html; charset=utf-8',
        'Content-Length': body.length,
        'Cache-Control': 'no-cache',
      });
      res.end(req.method === 'HEAD' ? undefined : body);
      return;
    }
    res.writeHead(404, { 'Content-Type': 'text/plain; charset=utf-8' });
    res.end('Not found');
    return;
  }

  const ext = path.extname(found.file).toLowerCase();
  const type = MIME[ext] || 'application/octet-stream';
  const isAsset = pathname.startsWith('/assets/');
  const isImage = ['.png', '.jpg', '.jpeg', '.webp', '.svg', '.gif', '.ico'].includes(ext);
  const cache = isImage && isAsset ? 'public, max-age=3600' : 'no-cache';

  res.writeHead(200, {
    'Content-Type': type,
    'Content-Length': found.stat.size,
    'Cache-Control': cache,
    'X-Content-Type-Options': 'nosniff',
  });
  if (req.method === 'HEAD') {
    res.end();
    return;
  }
  fs.createReadStream(found.file).pipe(res);
}

const server = http.createServer(async (req, res) => {
  const started = Date.now();
  const url = new URL(req.url || '/', `http://${req.headers.host || 'localhost'}`);
  const pathname = url.pathname;

  res.on('finish', () => {
    const ms = Date.now() - started;
    if (!pathname.startsWith('/assets/') || res.statusCode >= 400) {
      log(`${req.method} ${pathname} -> ${res.statusCode} (${ms}ms)`);
    }
  });

  if (pathname === '/healthz') {
    sendJson(res, 200, { status: 'ok', api_origin: API_ORIGIN });
    return;
  }

  if (pathname === '/api' || pathname.startsWith('/api/') || pathname.startsWith('/customer/google/')) {
    proxyApi(req, res, pathname);
    return;
  }

  if (req.method === 'GET' || req.method === 'HEAD') {
    try {
      const page = await publicResponse(url, API_URL);
      if (page?.redirect) {
        res.writeHead(page.status || 302, { Location: page.redirect, 'Cache-Control': 'no-store' });
        return res.end();
      }
      if (page?.body) {
        res.writeHead(200, {
          'Content-Type': (page.type || 'text/html') + '; charset=utf-8',
          'Cache-Control': 'no-cache',
          'Content-Length': Buffer.byteLength(page.body),
          'X-Content-Type-Options': 'nosniff',
        });
        return res.end(req.method === 'HEAD' ? undefined : page.body);
      }
    } catch (error) {
      const missing = error.status === 404;
      const body = missing ? fs.readFileSync(path.join(ROOT, '404.html')) :
        'This page is temporarily unavailable. Please try again shortly.';
      res.writeHead(missing ? 404 : 503, {
        'Content-Type': missing ? 'text/html; charset=utf-8' : 'text/plain; charset=utf-8',
        'Cache-Control': 'no-store',
        ...(!missing && { 'Retry-After': '60' }),
      });
      return res.end(req.method === 'HEAD' ? undefined : body);
    }
  }
  serveStatic(req, res, pathname);
});

server.listen(PORT, HOST, () => {
  log(`LawQik website running at http://${HOST === '0.0.0.0' ? 'localhost' : HOST}:${PORT}`);
  log(`Proxying /api/* to ${API_ORIGIN}`);
});
