/**
 * Prints, for each entry of a corpus, what `containsXLink()` of
 * `resources/js/lib/app/xLinks.ts` answers, as JSON, so
 * `XLinkDetectionParityTest` can diff it against `ContentSanitizer::containsXLink()`.
 * The TLD set is handed in by the PHP side, as the editor receives it in its
 * page props.
 */
import fs from 'node:fs';
import { registerHooks } from 'node:module';
import { pathToFileURL } from 'node:url';

const [tldsFile, jsRoot, corpusFile] = process.argv.slice(2);
const base = pathToFileURL(`${jsRoot}/`).href;

registerHooks({
    resolve: (specifier, context, next) =>
        specifier.startsWith('@/') ? next(new URL(`${specifier.slice(2)}.ts`, base).href, context) : next(specifier, context),
});

const { containsXLink } = await import(new URL('lib/app/xLinks.ts', base).href);
const tlds = new Set<string>(JSON.parse(fs.readFileSync(tldsFile, 'utf8')));
const corpus: string[] = JSON.parse(fs.readFileSync(corpusFile, 'utf8'));

console.log(JSON.stringify(corpus.map((text) => containsXLink(text, tlds))));
