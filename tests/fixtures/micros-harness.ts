/**
 * Prints `formatMicros()` of `resources/js/lib/app/micros.ts` for the amount
 * given as an argument, so `MicrosParityTest.php` can diff it against `Micros::format()`.
 */
import path from 'node:path';
import { pathToFileURL } from 'node:url';

const [microsFile, micros] = process.argv.slice(2);

const { formatMicros } = await import(pathToFileURL(path.resolve(microsFile)).href);

console.log(formatMicros(Number(micros)));
