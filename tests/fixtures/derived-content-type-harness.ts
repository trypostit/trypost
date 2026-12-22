/**
 * Runs the composer's content type choice for a destination with no type picked
 * (`resolvedDestination()` in `usePostComposition.ts`: the media-derived type,
 * else the platform's first type) over every case and prints the chosen types as
 * JSON, so `DerivedContentTypeParityTest.php` can assert `ContentType::forMedia()`
 * picks the same.
 *
 * Node strips type annotations on import; the resolve hook maps the `@/` alias
 * and extension-less specifiers onto `resources/js/**.ts`, and hands the network
 * logos `usePlatformLogo.ts` imports an empty module, since CI runs the backend
 * tests without `node_modules`.
 */
import fs from 'node:fs';
import { registerHooks } from 'node:module';
import path from 'node:path';
import { pathToFileURL } from 'node:url';

const [resourcesDir, inputFile] = process.argv.slice(2);

const EMPTY_LOGO = 'data:text/javascript,export default {}';

registerHooks({
    resolve: (specifier, context, nextResolve) => {
        if (specifier.startsWith('@/')) {
            return nextResolve(pathToFileURL(path.join(path.resolve(resourcesDir), `${specifier.slice(2)}.ts`)).href, context);
        }

        if (specifier.startsWith('@thesvg/vue/')) {
            return { url: EMPTY_LOGO, shortCircuit: true };
        }

        return nextResolve(specifier, context);
    },
});

const { derivedContentTypeFor } = await import(
    pathToFileURL(path.join(path.resolve(resourcesDir), 'lib/app/derivedContentType.ts')).href
);
const { getContentTypeOptions } = await import(
    pathToFileURL(path.join(path.resolve(resourcesDir), 'composables/usePlatformLogo.ts')).href
);

type Case = { platform: string; media: unknown[] };

const cases: Record<string, Case> = JSON.parse(fs.readFileSync(inputFile, 'utf8'));

const results = Object.fromEntries(
    Object.entries(cases).map(([key, { platform, media }]) => [
        key,
        derivedContentTypeFor(platform, media) ?? getContentTypeOptions(platform)[0]?.value ?? null,
    ]),
);

console.log(JSON.stringify(results));
