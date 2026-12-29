/**
 * Calls one exported function of a module under `resources/js` once per argument
 * list it reads on stdin (`{ module, function, calls }`) and prints the answers as
 * JSON, so a parity test can diff them against the PHP side. `@/` imports and
 * extensionless paths (Wayfinder's routes, dayjs plugins) resolve as Vite resolves them.
 * An argument `{ "__function_returning": value }` is handed over as a callback that
 * returns that value.
 */
import fs from 'node:fs';
import { registerHooks } from 'node:module';
import { pathToFileURL } from 'node:url';

const [jsRoot] = process.argv.slice(2);
const base = pathToFileURL(`${jsRoot}/`).href;

const SUFFIXES = ['.ts', '.js', '/index.ts', '/index.js'];
const UNRESOLVED = ['ERR_MODULE_NOT_FOUND', 'ERR_UNSUPPORTED_DIR_IMPORT'];

type Resolve = Parameters<
    Parameters<typeof registerHooks>[0]['resolve'] & object
>;

const withSuffix = (
    specifier: string,
    context: Resolve[1],
    next: Resolve[2],
    suffixes: string[],
): ReturnType<Resolve[2]> => {
    const [suffix, ...rest] = suffixes;

    try {
        return next(`${specifier}${suffix}`, context);
    } catch (error) {
        if (
            rest.length === 0 ||
            !UNRESOLVED.includes((error as { code?: string }).code ?? '')
        ) {
            throw error;
        }

        return withSuffix(specifier, context, next, rest);
    }
};

registerHooks({
    resolve: (specifier, context, next) => {
        if (specifier.startsWith('@/')) {
            return withSuffix(
                new URL(specifier.slice(2), base).href,
                context,
                next,
                SUFFIXES,
            );
        }

        return withSuffix(specifier, context, next, ['', ...SUFFIXES]);
    },
});

Object.assign(globalThis, {
    document: {
        documentElement: { dir: 'ltr', lang: 'en' },
        createElement: () => ({}),
    },
});

const input: { module: string; function: string; calls: unknown[][] } =
    JSON.parse(fs.readFileSync(0, 'utf8'));
const exported = await import(new URL(`${input.module}.ts`, base).href);
const call = exported[input.function];

if (typeof call !== 'function') {
    throw new Error(
        `${input.module} exports no function named ${input.function}`,
    );
}

const RETURNING = '__function_returning';

const argument = (value: unknown): unknown => {
    if (value !== null && typeof value === 'object' && RETURNING in value) {
        return () => (value as Record<string, unknown>)[RETURNING];
    }

    return value;
};

console.log(
    JSON.stringify(input.calls.map((args) => call(...args.map(argument)))),
);
