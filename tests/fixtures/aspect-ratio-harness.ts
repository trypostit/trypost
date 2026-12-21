/**
 * Runs `aspectRatioIssue()` from `resources/js/lib/app/aspectRatio.ts` over the
 * cases `AspectRatioParityTest.php` sends (a ratio and its network's bounds) and
 * prints the warning each one shows, so the test can compare it with the
 * server's message.
 *
 * Node strips type annotations on import; the resolve hook maps the `@/` alias
 * onto `resources/js/**.ts`.
 */
import fs from 'node:fs';
import { registerHooks } from 'node:module';
import path from 'node:path';
import { pathToFileURL } from 'node:url';

const [resourcesDir, inputFile] = process.argv.slice(2);

registerHooks({
    resolve: (specifier, context, nextResolve) =>
        specifier.startsWith('@/')
            ? nextResolve(pathToFileURL(path.join(path.resolve(resourcesDir), `${specifier.slice(2)}.ts`)).href, context)
            : nextResolve(specifier, context),
});

const { aspectRatioIssue } = await import(pathToFileURL(path.join(path.resolve(resourcesDir), 'lib/app/aspectRatio.ts')).href);

type Case = { width: number; height: number; min: number; max: number };

const cases: Case[] = JSON.parse(fs.readFileSync(inputFile, 'utf8'));

const warnings = cases.map(({ width, height, min, max }) => {
    const issue = aspectRatioIssue(width / height, min, max);

    if (issue === null) {
        return null;
    }

    return { key: issue.key, current: issue.current.toFixed(2), [issue.boundName]: issue.bound.toFixed(2) };
});

console.log(JSON.stringify(warnings));
