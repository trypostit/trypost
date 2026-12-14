/**
 * Runs `currencyFromMicros()` of `resources/js/lib/money.ts` over the amounts of a corpus
 * and prints the results as JSON, so `MicrosParityTest.php` can diff them against `Micros::format()`.
 */
import fs from 'node:fs';
import path from 'node:path';
import { pathToFileURL } from 'node:url';

const [moneyFile, corpusFile] = process.argv.slice(2);

const { currencyFromMicros } = await import(pathToFileURL(path.resolve(moneyFile)).href);

const corpus = JSON.parse(fs.readFileSync(corpusFile, 'utf8')) as { micros: number }[];

console.log(JSON.stringify(corpus.map(({ micros }) => currencyFromMicros(micros))));
