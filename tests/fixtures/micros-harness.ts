/**
 * Runs `formatMicros()` of `resources/js/lib/app/micros.ts` over the amounts of a corpus
 * and prints the results as JSON, so `MicrosParityTest.php` can diff them against `Micros::format()`.
 */
import fs from 'node:fs';
import path from 'node:path';
import { pathToFileURL } from 'node:url';

const [microsFile, corpusFile] = process.argv.slice(2);

const { formatMicros } = await import(pathToFileURL(path.resolve(microsFile)).href);

const corpus = JSON.parse(fs.readFileSync(corpusFile, 'utf8')) as { micros: number }[];

console.log(JSON.stringify(corpus.map(({ micros }) => formatMicros(micros))));
