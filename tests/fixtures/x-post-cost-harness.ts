/**
 * Prints `xPostCostMicros()` of `resources/js/lib/app/xPostCost.ts` for each
 * post it reads on stdin, as JSON, so `XPostCostParityTest.php` can diff it
 * against `PriceUnpaidXPost::execute()`. The TLDs and the prices come with the
 * posts, as the composer receives them in its page props.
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

const { xPostCostMicros } = await import(new URL('lib/app/xPostCost.ts', base).href);
const input: { tlds: string[]; prices: Record<string, number>; posts: unknown[][] } = JSON.parse(fs.readFileSync(0, 'utf8'));
const tlds = new Set<string>(input.tlds);

console.log(JSON.stringify(input.posts.map((segments) => xPostCostMicros(segments, tlds, input.prices))));
