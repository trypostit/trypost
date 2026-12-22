import { readFileSync } from 'node:fs';

const GROUPS = [
    '### Added',
    '### Changed',
    '### Removed',
    '### Fixed',
    '### Security',
];
const BOLD = /\*\*[^*]+\*\*/;
const ACTION_ITEM = /^- \*\*[^*]+\.\*\*$/;

type Item = { line: number; text: string };

const itemsOf = (lines: string[]): Item[] => {
    const items: Item[] = [];

    lines.forEach((line, index) => {
        if (line.startsWith('- ')) {
            items.push({ line: index + 1, text: line });

            return;
        }

        if (line.startsWith('  ') && items.length > 0) {
            items[items.length - 1].text += ` ${line.trim()}`;
        }
    });

    return items;
};

const lineProblem = (
    line: string,
    number: number,
    seenGroup: boolean,
): string | null => {
    if (line.trim() === '') {
        return null;
    }

    if (line.startsWith('#')) {
        if (GROUPS.includes(line.trimEnd())) {
            return null;
        }

        return `line ${number}: "${line}" is not a group. Use ${GROUPS.join(', ')}.`;
    }

    if (!seenGroup) {
        return `line ${number}: put the item under a group (${GROUPS.join(', ')}).`;
    }

    if (line.startsWith('- ') || line.startsWith('  ')) {
        return null;
    }

    return `line ${number}: start an item with "- ", and indent its next lines by two spaces.`;
};

const fragmentProblems = (content: string): string[] => {
    const lines = content.replace(/\r\n/g, '\n').split('\n');
    const problems: string[] = [];
    let seenGroup = false;

    lines.forEach((line, index) => {
        const problem = lineProblem(line, index + 1, seenGroup);

        if (problem !== null) {
            problems.push(problem);
        }

        if (GROUPS.includes(line.trimEnd())) {
            seenGroup = true;
        }
    });

    const items = itemsOf(lines);

    if (items.length === 0) {
        problems.push('the file has no "- " item.');
    }

    items
        .filter((item) => BOLD.test(item.text) && !ACTION_ITEM.test(item.text))
        .forEach((item) => {
            problems.push(
                `line ${item.line}: bold is only for an action after the upgrade: the whole item, ending with a full stop.`,
            );
        });

    return problems;
};

const problems = process.argv
    .slice(2)
    .flatMap((path) =>
        fragmentProblems(readFileSync(path, 'utf8')).map(
            (problem) => `- ${path}: ${problem}`,
        ),
    );

if (problems.length > 0) {
    process.stderr.write(
        [
            'These release notes are not ready:',
            ...problems,
            '',
            'See changelog.d/README.md.',
            '',
        ].join('\n'),
    );
    process.exit(1);
}
