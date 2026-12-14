/**
 * Prints, for each corpus entry it reads on stdin, what `containsXLink()` of
 * `resources/js/lib/app/xLinks.ts` answers, as JSON, so
 * `XLinkDetectionParityTest` can diff it against `ContentSanitizer::containsXLink()`.
 * The TLDs come with the corpus, as the editor receives them in its page props.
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

const { containsXLink } = await import(new URL('lib/app/xLinks.ts', base).href);
const input: { tlds: string[]; corpus: string[] } = JSON.parse(fs.readFileSync(0, 'utf8'));
const tlds = new Set<string>(input.tlds);

console.log(JSON.stringify(input.corpus.map((text) => containsXLink(text, tlds))));
