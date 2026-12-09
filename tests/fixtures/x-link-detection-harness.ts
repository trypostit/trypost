/**
 * Runs `resources/js/lib/app/xLinks.ts` over a corpus and prints, for each entry,
 * whether it holds a link as JSON, so `XLinkDetectionParityTest` can diff the
 * TypeScript against the PHP it mirrors. The TLD set is handed in by the PHP side,
 * as the editor receives it in its page props.
 */
import fs from 'node:fs';

const [tldsFile, detectorFile, corpusFile] = process.argv.slice(2);

const tlds = new Set<string>(JSON.parse(fs.readFileSync(tldsFile, 'utf8')));
const source = fs.readFileSync(detectorFile, 'utf8');
const pattern = new RegExp(source.match(/const LINK_PATTERN =\s*\/(.*)\/giu;/s)?.[1] ?? '', 'giu');

const containsXLink = (text: string): boolean => {
    for (const match of text.matchAll(pattern)) {
        if (match[2] !== '' || tlds.has(match[4].toLowerCase())) {
            return true;
        }
    }

    return false;
};

console.log(JSON.stringify((JSON.parse(fs.readFileSync(corpusFile, 'utf8')) as string[]).map(containsXLink)));
