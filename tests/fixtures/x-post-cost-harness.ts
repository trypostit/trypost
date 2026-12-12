/**
 * Prints `xPostCostMicros()` of `resources/js/lib/app/xPostCost.ts` for each
 * post of a corpus (a list of segment lists) as JSON, so
 * `XPostCostParityTest.php` can diff it against `XPublishCost::unpaidCostMicros()`.
 * The TLD set and the prices are handed in by the PHP side, as the composer
 * receives them in its page props.
 */
import fs from 'node:fs';
import { registerHooks } from 'node:module';
import { pathToFileURL } from 'node:url';

const [jsRoot, tldsFile, pricesFile, corpusFile] = process.argv.slice(2);
const base = pathToFileURL(`${jsRoot}/`).href;

registerHooks({
    resolve: (specifier, context, next) =>
        specifier.startsWith('@/') ? next(new URL(`${specifier.slice(2)}.ts`, base).href, context) : next(specifier, context),
});

const { xPostCostMicros } = await import(new URL('lib/app/xPostCost.ts', base).href);
const tlds = new Set<string>(JSON.parse(fs.readFileSync(tldsFile, 'utf8')));
const prices = JSON.parse(fs.readFileSync(pricesFile, 'utf8'));
const corpus: unknown[][] = JSON.parse(fs.readFileSync(corpusFile, 'utf8'));

console.log(JSON.stringify(corpus.map((segments) => xPostCostMicros(segments, tlds, prices))));
