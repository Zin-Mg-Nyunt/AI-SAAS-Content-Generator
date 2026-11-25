#!/usr/bin/env node
/**
 * Production build verification (D-015). Run after `npm run build`:
 *
 *   node scripts/verify-build.mjs
 *
 * Fails (exit code 1) when the build in public/build contains preview-only code:
 *   - a manifest entry from a frontend path listed in .preview-only-paths
 *   - the preview sentinel (`__PREVIEW_ONLY__` / `data-preview-only`) in any built file
 * and checks that the real application pages are still in the build.
 */
import { existsSync, readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';

const root = process.cwd();
const buildDir = join(root, 'public/build');
const manifestPath = join(buildDir, 'manifest.json');
const failures = [];

function fail(message) {
    failures.push(message);
}

function readPreviewOnlyPaths() {
    return readFileSync(join(root, '.preview-only-paths'), 'utf8')
        .split('\n')
        .map((line) => line.trim())
        .filter((line) => line !== '' && !line.startsWith('#'));
}

function filesIn(directory) {
    return readdirSync(directory, { withFileTypes: true }).flatMap((entry) =>
        entry.isDirectory()
            ? filesIn(join(directory, entry.name))
            : [join(directory, entry.name)],
    );
}

if (!existsSync(manifestPath)) {
    console.error(
        'FAIL  public/build/manifest.json not found. Run `npm run build` first.',
    );
    process.exit(1);
}

const manifest = JSON.parse(readFileSync(manifestPath, 'utf8'));
const frontendPreviewPaths = readPreviewOnlyPaths().filter((path) =>
    path.startsWith('resources/'),
);

// 1. No preview-only module may appear anywhere in the manifest.
for (const [key, chunk] of Object.entries(manifest)) {
    const referenced = [
        key,
        chunk.src,
        ...(chunk.imports ?? []),
        ...(chunk.dynamicImports ?? []),
    ].filter(Boolean);

    for (const reference of referenced) {
        const match = frontendPreviewPaths.find(
            (path) => reference === path || reference.startsWith(`${path}/`),
        );

        if (match) {
            fail(
                `manifest references preview-only module ${reference} (listed under ${match})`,
            );
        }
    }
}

// 2. No preview sentinel in any built asset.
const sentinels = ['__PREVIEW_ONLY__', 'data-preview-only'];

for (const file of filesIn(buildDir)) {
    if (!/\.(js|mjs|css|html)$/.test(file)) {
        continue;
    }

    const content = readFileSync(file, 'utf8');

    for (const sentinel of sentinels) {
        if (content.includes(sentinel)) {
            fail(
                `${file.replace(`${root}/`, '')} contains the preview sentinel "${sentinel}"`,
            );
        }
    }
}

// 3. The real application pages must still be built (UI preserved).
const pageEntries = Object.keys(manifest).filter((key) =>
    key.startsWith('resources/js/pages/'),
);

if (pageEntries.length === 0) {
    fail('no application pages found in the manifest');
}

if (!manifest['resources/js/app.ts']) {
    fail('resources/js/app.ts entry missing from the manifest');
}

if (failures.length > 0) {
    for (const failure of failures) {
        console.error(`FAIL  ${failure}`);
    }

    console.error(
        `\nProduction build verification failed (${failures.length} problem(s)).`,
    );
    process.exit(1);
}

console.log(
    `PASS  no preview-only modules in the manifest (${Object.keys(manifest).length} entries checked)`,
);
console.log('PASS  no preview sentinel in built assets');
console.log(
    `PASS  ${pageEntries.length} application pages present in the build`,
);
