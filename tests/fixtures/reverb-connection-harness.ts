/**
 * Runs `reverbConnection()` of `resources/js/lib/app/reverbConnection.ts` over
 * the build settings and page locations given as one JSON list of cases, and
 * prints the answers as JSON, so `ReverbConnectionTest.php` can check them.
 *
 * Node strips type annotations on import; the resolve hook maps the `@/` alias
 * onto `resources/js/**.ts`.
 */
import { registerHooks } from 'node:module';
import path from 'node:path';
import { pathToFileURL } from 'node:url';

const [resourcesDir, casesJson] = process.argv.slice(2);
const root = path.resolve(resourcesDir);

registerHooks({
    resolve: (specifier, context, nextResolve) => {
        if (specifier.startsWith('@/')) {
            return nextResolve(
                pathToFileURL(path.join(root, `${specifier.slice(2)}.ts`)).href,
                context,
            );
        }

        return nextResolve(specifier, context);
    },
});

const { reverbConnection } = await import(
    pathToFileURL(path.join(root, 'lib/app/reverbConnection.ts')).href
);

const cases: {
    settings: Record<string, string | undefined>;
    location: { hostname: string; port: string; protocol: string };
}[] = JSON.parse(casesJson);

console.log(
    JSON.stringify(
        cases.map(({ settings, location }) =>
            reverbConnection(settings, location),
        ),
    ),
);
