#!/usr/bin/env node
/**
 * Read-only static server for the approved design reference: the in-repo copy
 * tests/e2e/parity/reference (D:\VTH-Frontend with the owner-approved wording).
 *
 * Used only by the Playwright parity project. It never writes to the
 * reference directory: only GET and HEAD are accepted, paths are resolved
 * inside the root, and files are streamed read-only.
 */
import { createReadStream, statSync } from 'node:fs';
import { createServer } from 'node:http';
import { extname, join, normalize, resolve, sep } from 'node:path';

const root = resolve(process.env.VTH_REFERENCE_DIR ?? 'tests/e2e/parity/reference');
const port = Number(process.env.PORT ?? 5190);

const types = {
    '.html': 'text/html; charset=utf-8',
    '.css': 'text/css; charset=utf-8',
    '.js': 'text/javascript; charset=utf-8',
    '.png': 'image/png',
    '.jpg': 'image/jpeg',
    '.jpeg': 'image/jpeg',
    '.svg': 'image/svg+xml',
    '.woff2': 'font/woff2',
    '.json': 'application/json',
};

createServer((request, response) => {
    if (request.method !== 'GET' && request.method !== 'HEAD') {
        response.writeHead(405, { Allow: 'GET, HEAD' }).end();
        return;
    }

    const pathname = decodeURIComponent(new URL(request.url ?? '/', 'http://localhost').pathname);
    const relative = normalize(pathname === '/' ? '/index.html' : pathname);
    const file = join(root, relative);

    if (file !== root && !file.startsWith(root + sep)) {
        response.writeHead(403).end();
        return;
    }

    let stats;

    try {
        stats = statSync(file);
    } catch {
        response.writeHead(404, { 'Content-Type': 'text/plain' }).end('Not found');
        return;
    }

    if (!stats.isFile()) {
        response.writeHead(404, { 'Content-Type': 'text/plain' }).end('Not found');
        return;
    }

    response.writeHead(200, {
        'Content-Type': types[extname(file).toLowerCase()] ?? 'application/octet-stream',
        'Content-Length': stats.size,
        'Cache-Control': 'no-store',
    });

    if (request.method === 'HEAD') {
        response.end();
        return;
    }

    createReadStream(file, { flags: 'r' }).pipe(response);
}).listen(port, '127.0.0.1', () => {
    console.log(`Reference design (read-only) at http://127.0.0.1:${port} from ${root}`);
});
