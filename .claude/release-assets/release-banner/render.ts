// Render a release's email banner (1200x630 at 2x) from an HTML file written for that release.
// The file is the banner's own markup and <style> (see examples/), drawn inside a page of
// trypost-site, so it gets the site's fonts (var(--font-heading), var(--font-sans)) and its images
// (/images/trypost/logo-light.png, /images/avatars/*, /images/mockup/posts/*).
//
// Usage:
//   node .claude/release-assets/release-banner/render.ts \
//     --html releases/v2.1.1/banner.html \
//     --out releases/v2.1.1/thumbnail.png
//
// The canvas comes from trypost-site's dev server on port 4390; when nothing answers there, it
// starts `astro dev` in TRYPOST_SITE_DIR (default: the trypost-site folder next to this repo) and
// stops it at the end.

import { spawn, type ChildProcess } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { dirname, join } from 'node:path';
import process from 'node:process';
import { fileURLToPath } from 'node:url';

const here = dirname(fileURLToPath(import.meta.url));
const repoRoot = join(here, '..', '..', '..');
const require = createRequire(join(repoRoot, 'package.json'));
const { chromium } = require('playwright');

const PORT = 4390;
const SITE_URL = `http://localhost:${PORT}`;
const SITE_DIR = process.env.TRYPOST_SITE_DIR ?? join(repoRoot, '..', 'trypost-site');
const WIDTH = 1200;
const HEIGHT = 630;

const args: Record<string, string> = {};
for (let i = 2; i < process.argv.length; i += 2) {
    args[process.argv[i].replace(/^--/, '')] = process.argv[i + 1];
}

if (!args.html || !args.out) {
    console.error('usage: render.ts --html banner.html --out thumbnail.png');
    process.exit(1);
}

const banner = readFileSync(args.html, 'utf8');

const siteAnswers = async (): Promise<boolean> => {
    try {
        await fetch(SITE_URL, { redirect: 'manual' });

        return true;
    } catch {
        return false;
    }
};

const stopSite = (server: ChildProcess): void => {
    try {
        process.kill(-server.pid!);
    } catch {
        // Already stopped.
    }
};

const startSite = async (): Promise<ChildProcess> => {
    const server = spawn('npx', ['astro', 'dev', '--port', String(PORT)], {
        cwd: SITE_DIR,
        env: { ...process.env, TRYPOST_AGENT: '1' },
        stdio: 'ignore',
        detached: true,
    });

    for (let attempt = 0; attempt < 120; attempt++) {
        if (await siteAnswers()) {
            return server;
        }

        await new Promise((resolve) => setTimeout(resolve, 1000));
    }

    stopSite(server);
    throw new Error(`trypost-site did not start on ${SITE_URL} (from ${SITE_DIR})`);
};

let server: ChildProcess | null = null;
if (!(await siteAnswers())) {
    server = await startSite();
}

const browser = await chromium.launch();
try {
    const page = await browser.newPage({ viewport: { width: WIDTH, height: HEIGHT }, deviceScaleFactor: 2 });
    await page.goto(`${SITE_URL}/en`, { waitUntil: 'load', timeout: 120000 });
    // Astro's dev toolbar lives outside <body>, so it is removed on its own.
    await page.evaluate((html: string) => {
        document.querySelectorAll('astro-dev-toolbar').forEach((toolbar) => toolbar.remove());
        document.body.className = '';
        document.body.innerHTML = html;
        window.scrollTo(0, 0);
    }, banner);
    await page.evaluate(() => document.fonts.ready);
    await page.waitForTimeout(1200);
    await page.screenshot({ path: args.out, clip: { x: 0, y: 0, width: WIDTH, height: HEIGHT } });
    console.log(`${args.out}: ${WIDTH * 2}x${HEIGHT * 2}`);
} finally {
    await browser.close();
    if (server) {
        stopSite(server);
    }
}
