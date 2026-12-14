/**
 * Runs `currencyFromMicros()` of `resources/js/lib/money.ts` over the amounts it
 * reads on stdin and prints the results as JSON, so `MicrosParityTest.php` can
 * diff them against `Micros::format()`.
 */
import fs from 'node:fs';
import { pathToFileURL } from 'node:url';

const [jsRoot] = process.argv.slice(2);

const { currencyFromMicros } = await import(new URL('lib/money.ts', pathToFileURL(`${jsRoot}/`)).href);
const input: { amounts: number[] } = JSON.parse(fs.readFileSync(0, 'utf8'));

console.log(JSON.stringify(input.amounts.map((micros) => currencyFromMicros(micros))));
