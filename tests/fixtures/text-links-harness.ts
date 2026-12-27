/**
 * Runs `linkSegments()` of `resources/js/lib/app/textLinks.ts` over a list of
 * texts and prints the segments as JSON, so `TextLinksTest.php` can check
 * them. Node strips the types, so the source is loaded as-is.
 */
import path from 'node:path';
import { pathToFileURL } from 'node:url';

const [sourceFile, ...texts] = process.argv.slice(2);

const { linkSegments } = await import(pathToFileURL(path.resolve(sourceFile)).href);

console.log(JSON.stringify(texts.map((text) => linkSegments(text))));
