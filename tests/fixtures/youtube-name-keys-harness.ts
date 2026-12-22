/**
 * Prints `YOUTUBE_NAME_KEYS` of `resources/js/lib/app/youtubeNameKeys.ts` as
 * JSON, so `YouTubeNameKeysTest.php` can check them against the lang files.
 */
import path from 'node:path';
import { pathToFileURL } from 'node:url';

const [sourceFile] = process.argv.slice(2);

const { YOUTUBE_NAME_KEYS } = await import(pathToFileURL(path.resolve(sourceFile)).href);

console.log(JSON.stringify(YOUTUBE_NAME_KEYS));
