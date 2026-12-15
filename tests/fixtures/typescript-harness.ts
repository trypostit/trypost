/**
 * Calls one exported function of a module under `resources/js` once per argument
 * list it reads on stdin (`{ module, function, calls }`) and prints the answers as
 * JSON, so a parity test can diff them against the PHP side. `@/` imports resolve
 * as Vite resolves them.
 */
import fs from 'node:fs';
import { registerHooks } from 'node:module';
import { pathToFileURL } from 'node:url';

const [jsRoot] = process.argv.slice(2);
const base = pathToFileURL(`${jsRoot}/`).href;

registerHooks({
    resolve: (specifier, context, next) =>
        specifier.startsWith('@/') ? next(new URL(`${specifier.slice(2)}.ts`, base).href, context) : next(specifier, context),
});

const input: { module: string; function: string; calls: unknown[][] } = JSON.parse(fs.readFileSync(0, 'utf8'));
const exported = await import(new URL(`${input.module}.ts`, base).href);
const call = exported[input.function];

if (typeof call !== 'function') {
    throw new Error(`${input.module} exports no function named ${input.function}`);
}

console.log(JSON.stringify(input.calls.map((args) => call(...args))));
