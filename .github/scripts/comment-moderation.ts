import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';

const OUTSIDE_ASSOCIATIONS = ['NONE', 'FIRST_TIME_CONTRIBUTOR', 'FIRST_TIMER'];
const NEW_ACCOUNT_DAYS = 60;
const DAY_MS = 86_400_000;
const TRUSTED_HOSTS = [
    'trypost.it',
    'getcomposer.org',
    'nodejs.org',
    'php.new',
    'get.docker.com',
];
const TRUSTED_GITHUB_OWNERS = ['trypostit'];

const URL_PATTERN = /https?:\/\/[^\s<>()[\]"'`|]+/giu;
const INSTALL_COMMAND =
    /\b(?:curl|wget|irm|iwr|invoke-restmethod|invoke-webrequest)\b(?:\s+-{1,2}[\w-]+)*\s+["']?(https?:\/\/[^\s"'|)]+)["']?(?:\s+-{1,2}[\w-]+)*\s*\|\s*(?:sudo\s+)?(?:iex|invoke-expression|bash|sh|zsh)\b/giu;
const EXECUTABLE_EXTENSIONS =
    /\.(?:exe|msi|scr|bat|cmd|ps1|vbs|vbe|wsf|hta|lnk|jar|apk|dmg|pkg|iso|img|appimage)$/iu;
const ARCHIVE_EXTENSIONS = /\.(?:zip|rar|7z|tar|tgz|gz|xz)$/iu;
const ARCHIVE_PASSWORD = /\b(?:password|passcode|pass|pwd)\b\s*[:=]/iu;
const INVISIBLE_CHARACTERS = /[\u00ad\u200b-\u200f\u2060-\u2064\ufeff]/gu;
const POWERSHELL_ESCAPE = /(?<=\w)`(?=\w)/gu;
const TRAILING_PUNCTUATION = /[.,;:!?]+$/u;
const NAMED_ENTITIES: Record<string, string> = {
    amp: '&',
    lt: '<',
    gt: '>',
    quot: '"',
    apos: "'",
    nbsp: ' ',
};

const RULES: { name: string; pattern: RegExp }[] = [
    { name: 'powershell-run', pattern: /\b(?:iex|invoke-expression)\b/iu },
    {
        name: 'powershell-download',
        pattern:
            /\b(?:irm|iwr|invoke-restmethod|invoke-webrequest|downloadstring|downloadfile|start-bitstransfer)\b/iu,
    },
    {
        name: 'encoded-command',
        pattern:
            /\bpowershell(?:\.exe)?\b[^\n]*\s-(?:e|ec|enc|encodedcommand)\b|\bfrombase64string\b|\s-w(?:indowstyle)?\s+hidden\b/iu,
    },
    {
        name: 'pipe-to-shell',
        pattern:
            /\b(?:curl|wget)\b[^\n]*\|\s*(?:sudo\s+)?(?:ba|z|da|k)?sh\b|\b(?:ba|z)?sh\s+(?:-c\s+)?["']?\$\(\s*(?:curl|wget)\b|\bbash\s+<\(\s*(?:curl|wget)\b|\bbase64\s+(?:-d|--decode)\b[^\n]*\|\s*(?:ba|z)?sh\b/iu,
    },
    {
        name: 'system-binary',
        pattern:
            /\bmshta(?:\.exe)?\b|\bcertutil\b[^\n]*-urlcache\b|\bbitsadmin\b[^\n]*\/transfer\b|\bregsvr32\b[^\n]*\/i:|\brundll32\b[^\n]*(?:javascript:|https?:)/iu,
    },
    {
        name: 'run-dialog',
        pattern:
            /\b(?:win|windows)(?:\s*key)?\s*\+\s*[rx]\b|\bpaste\s+(?:this|that|it|the\s+following|the\s+command|the\s+line|below)?\s*(?:in|into)\s+(?:a\s+|an\s+|the\s+)?(?:admin\s+|elevated\s+)?(?:windows\s+)?(?:powershell|terminal|command\s+prompt|cmd|run\s+(?:box|dialog))\b/iu,
    },
];

const DELETE_DISCUSSION_COMMENT =
    'mutation($id: ID!) { deleteDiscussionComment(input: { id: $id }) { comment { id } } }';

const gh = (args: string[]): string =>
    execFileSync('gh', args, {
        encoding: 'utf8',
        stdio: ['ignore', 'pipe', 'pipe'],
    });

const codePoint = (value: number, original: string): string => {
    if (Number.isInteger(value) && value >= 0 && value <= 0x10ffff) {
        return String.fromCodePoint(value);
    }

    return original;
};

const normalize = (body: string): string =>
    body
        .replace(/&#x([0-9a-f]+);?/giu, (original, hex: string) =>
            codePoint(Number.parseInt(hex, 16), original),
        )
        .replace(/&#(\d+);?/gu, (original, decimal: string) =>
            codePoint(Number.parseInt(decimal, 10), original),
        )
        .replace(
            /&([a-z]+);/giu,
            (original, entity: string) =>
                NAMED_ENTITIES[entity.toLowerCase()] ?? original,
        )
        .replace(INVISIBLE_CHARACTERS, '')
        .replace(POWERSHELL_ESCAPE, '')
        .normalize('NFKC');

const parseLink = (link: string): URL | undefined => {
    try {
        return new URL(link.replace(TRAILING_PUNCTUATION, ''));
    } catch {
        return undefined;
    }
};

const pathSegments = (url: URL): string[] =>
    url.pathname
        .split('/')
        .filter((segment) => segment !== '')
        .map((segment) => {
            try {
                return decodeURIComponent(segment);
            } catch {
                return segment;
            }
        });

const isTrustedLink = (url: URL): boolean => {
    const host = url.hostname.toLowerCase();

    if (
        TRUSTED_HOSTS.some(
            (trusted) => host === trusted || host.endsWith(`.${trusted}`),
        )
    ) {
        return true;
    }

    if (host !== 'github.com') {
        return false;
    }

    const [owner, , section, action] = pathSegments(url);

    return (
        TRUSTED_GITHUB_OWNERS.includes(owner?.toLowerCase() ?? '') &&
        section === 'releases' &&
        action === 'download'
    );
};

const isGitHubAttachment = (url: URL): boolean =>
    url.hostname.toLowerCase() === 'github.com' &&
    pathSegments(url)[0] === 'user-attachments';

const linkFinding = (url: URL, hasPassword: boolean): string | null => {
    const segments = pathSegments(url);

    if (segments.some((segment) => EXECUTABLE_EXTENSIONS.test(segment))) {
        return 'executable-link';
    }

    if (!segments.some((segment) => ARCHIVE_EXTENSIONS.test(segment))) {
        return null;
    }

    if (hasPassword || !isGitHubAttachment(url)) {
        return 'archive-link';
    }

    return null;
};

const findLures = (body: string): string[] => {
    const normalized = normalize(body);
    const hasPassword = ARCHIVE_PASSWORD.test(normalized);
    const withoutTrustedInstalls = normalized.replace(
        INSTALL_COMMAND,
        (command, link: string) => {
            const url = parseLink(link);

            if (url !== undefined && isTrustedLink(url)) {
                return ' ';
            }

            return command;
        },
    );
    const linkFindings = [...normalized.matchAll(URL_PATTERN)]
        .map(([link]) => parseLink(link))
        .filter((url): url is URL => url !== undefined && !isTrustedLink(url))
        .map((url) => linkFinding(url, hasPassword))
        .filter((finding): finding is string => finding !== null);

    return [
        ...new Set([
            ...RULES.filter((rule) =>
                rule.pattern.test(withoutTrustedInstalls),
            ).map((rule) => rule.name),
            ...linkFindings,
        ]),
    ];
};

const accountAgeDays = (login: string): number => {
    const createdAt = Date.parse(
        JSON.parse(gh(['api', `users/${login}`])).created_at,
    );

    return Math.floor((Date.now() - createdAt) / DAY_MS);
};

const deleteComment = (payload: {
    repository: { full_name: string };
    comment: { id: number; node_id: string };
    discussion?: unknown;
}): void => {
    if (payload.discussion !== undefined) {
        gh([
            'api',
            'graphql',
            '-f',
            `query=${DELETE_DISCUSSION_COMMENT}`,
            '-f',
            `id=${payload.comment.node_id}`,
        ]);

        return;
    }

    gh([
        'api',
        '-X',
        'DELETE',
        `repos/${payload.repository.full_name}/issues/comments/${payload.comment.id}`,
    ]);
};

const payload = JSON.parse(readFileSync(process.argv[2], 'utf8'));
const { login, type } = payload.comment.user;

if (
    type === 'Bot' ||
    !OUTSIDE_ASSOCIATIONS.includes(payload.comment.author_association)
) {
    process.exit(0);
}

const findings = findLures(payload.comment.body ?? '');

if (findings.length === 0 || accountAgeDays(login) >= NEW_ACCOUNT_DAYS) {
    process.exit(0);
}

process.stdout.write(
    `Deleted comment body: ${JSON.stringify(payload.comment.body)}\n`,
);
deleteComment(payload);
process.stdout.write(
    `::notice::Deleted a comment by ${login} (${findings.join(', ')}).\n`,
);
