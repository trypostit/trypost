/**
 * Prints `reaisCentsFor()` of `resources/js/lib/app/topUpCharge.ts` for the
 * dollars and rate given as arguments, so `TopUpChargeParityTest.php` can diff
 * it against `TopUpCharge::inReais()`.
 */
import path from 'node:path';
import { pathToFileURL } from 'node:url';

const [chargeFile, dollars, rate] = process.argv.slice(2);

const { reaisCentsFor } = await import(pathToFileURL(path.resolve(chargeFile)).href);

console.log(reaisCentsFor(Number(dollars), Number(rate)));
