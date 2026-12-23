import { execFileSync } from 'node:child_process';
import { readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';

const TRUSTED_BOTS = ['dependabot[bot]', 'github-actions[bot]'];
const TRUSTED_ASSOCIATIONS = ['OWNER', 'MEMBER', 'COLLABORATOR'];
const TRUSTED_PERMISSIONS = ['admin', 'maintain', 'write'];
const LABEL_EXTERNAL = 'external';
const LABEL_NEEDS_ISSUE = 'needs-approved-issue';
const LABEL_APPROVED = 'approved';
const LABEL_EXEMPT = 'policy-exempt';
const LABEL_INVALID = 'invalid';
const STATUS_CONTEXT = 'Contribution policy';
const COMMENT_MARKER = '<!-- contribution-policy -->';
const COMMENT_AUTHOR = 'github-actions[bot]';
const CLOSE_AFTER_DAYS = 7;
const DAY_MS = 86_400_000;
const FORM_DIR = '.github/ISSUE_TEMPLATE';
const EMPTY_ANSWER = '_No response_';

const repository = process.env.GITHUB_REPOSITORY ?? '';
const [owner, name] = repository.split('/');
const policyUrl = `https://github.com/${repository}/blob/main/CONTRIBUTING.md#what-you-can-send`;

type FormField = {
    type: string;
    label: string;
    required: boolean;
    requiredOptions: string[];
};

type PullRequest = {
    number: number;
    author: string;
    association: string;
    sha: string;
    state: string;
    labels: string[];
};

// Only newlines go: a trailing tab is an empty last `@tsv` column, such as no labels.
const gh = (args: string[], input?: string): string =>
    execFileSync('gh', args, {
        encoding: 'utf8',
        input,
        stdio: ['pipe', 'pipe', 'pipe'],
        maxBuffer: 64 * 1024 * 1024,
    }).replace(/\n+$/, '');

const read = (path: string, jq: string): string =>
    gh(['api', path, '--jq', jq]);

const readLines = (path: string, jq: string): string[] =>
    gh(['api', '--paginate', path, '--jq', jq])
        .split('\n')
        .filter((line) => line !== '');

const isTrusted = (login: string, association: string): boolean => {
    if (
        TRUSTED_BOTS.includes(login) ||
        TRUSTED_ASSOCIATIONS.includes(association)
    ) {
        return true;
    }

    try {
        return TRUSTED_PERMISSIONS.includes(
            read(
                `repos/${repository}/collaborators/${login}/permission`,
                '.permission',
            ),
        );
    } catch {
        return false;
    }
};

const addLabel = (number: number, label: string, labels: string[]): void => {
    if (labels.includes(label)) {
        return;
    }

    gh([
        'api',
        '-X',
        'POST',
        `repos/${repository}/issues/${number}/labels`,
        '-f',
        `labels[]=${label}`,
    ]);
};

const comment = (number: number, body: string): void => {
    gh(
        [
            'api',
            '-X',
            'POST',
            `repos/${repository}/issues/${number}/comments`,
            '-F',
            'body=@-',
        ],
        body,
    );
};

const upsertPolicyComment = (
    number: number,
    body: string,
    createIfMissing: boolean,
): void => {
    const text = `${COMMENT_MARKER}\n${body}`;
    const [existing] = readLines(
        `repos/${repository}/issues/${number}/comments?per_page=100`,
        `.[] | select(.user.login == "${COMMENT_AUTHOR}" and (.body | contains("${COMMENT_MARKER}"))) | .id`,
    );

    if (existing !== undefined) {
        gh(
            [
                'api',
                '-X',
                'PATCH',
                `repos/${repository}/issues/comments/${existing}`,
                '-F',
                'body=@-',
            ],
            text,
        );

        return;
    }

    if (createIfMissing) {
        comment(number, text);
    }
};

const setStatus = (
    sha: string,
    state: 'success' | 'failure',
    description: string,
): void => {
    gh([
        'api',
        '-X',
        'POST',
        `repos/${repository}/statuses/${sha}`,
        '-f',
        `state=${state}`,
        '-f',
        `context=${STATUS_CONTEXT}`,
        '-f',
        `description=${description}`,
        '-f',
        `target_url=${policyUrl}`,
    ]);
};

const linkedIssues = (number: number): number[] => {
    const query =
        'query($owner:String!,$name:String!,$number:Int!){repository(owner:$owner,name:$name){pullRequest(number:$number){closingIssuesReferences(first:50){nodes{number}}}}}';

    return gh([
        'api',
        'graphql',
        '-f',
        `query=${query}`,
        '-F',
        `owner=${owner}`,
        '-F',
        `name=${name}`,
        '-F',
        `number=${number}`,
        '--jq',
        '.data.repository.pullRequest.closingIssuesReferences.nodes[].number',
    ])
        .split('\n')
        .filter((value) => value !== '')
        .map(Number);
};

const isApprovedIssue = (issue: number): boolean => {
    try {
        const [isPullRequest, labels] = read(
            `repos/${repository}/issues/${issue}`,
            '[(.pull_request != null), (.labels | map(.name) | join(","))] | @tsv',
        ).split('\t');

        return (
            isPullRequest === 'false' &&
            labels.split(',').includes(LABEL_APPROVED)
        );
    } catch {
        return false;
    }
};

const loadPullRequest = (number: number): PullRequest => {
    const [author, association, sha, state, labels] = read(
        `repos/${repository}/pulls/${number}`,
        '[.user.login, .author_association, .head.sha, .state, (.labels | map(.name) | join(","))] | @tsv',
    ).split('\t');

    return {
        number,
        author,
        association,
        sha,
        state,
        labels: labels.split(',').filter((label) => label !== ''),
    };
};

const failureComment = (author: string): string =>
    [
        `@${author}, thank you for the pull request. A maintainer marked it as a feature or a change to how TryPost works.`,
        '',
        `Changes of this type need an issue with the \`${LABEL_APPROVED}\` label before we review the code. To continue:`,
        '',
        '1. Open a feature request, or find the issue that already describes this change.',
        `2. Wait until a maintainer adds the \`${LABEL_APPROVED}\` label to that issue.`,
        '3. Link the issue in the description of this pull request, for example `Closes #123`.',
        '',
        `If this pull request does not link an approved issue in ${CLOSE_AFTER_DAYS} days, it closes automatically. See [What you can send](${policyUrl}).`,
    ].join('\n');

const checkPullRequest = (number: number): boolean => {
    const pr = loadPullRequest(number);

    if (isTrusted(pr.author, pr.association)) {
        if (pr.state === 'open') {
            setStatus(pr.sha, 'success', 'Trusted author.');
        }

        return true;
    }

    if (pr.state !== 'open') {
        return true;
    }

    addLabel(number, LABEL_EXTERNAL, pr.labels);

    if (pr.labels.includes(LABEL_EXEMPT)) {
        setStatus(
            pr.sha,
            'success',
            'A maintainer exempted this pull request.',
        );
        upsertPolicyComment(
            number,
            'A maintainer exempted this pull request. The contribution policy check passes.',
            false,
        );

        return true;
    }

    if (!pr.labels.includes(LABEL_NEEDS_ISSUE)) {
        setStatus(pr.sha, 'success', 'No approved issue is necessary.');
        upsertPolicyComment(
            number,
            'This pull request does not need an approved issue. The contribution policy check passes.',
            false,
        );

        return true;
    }

    const approved = linkedIssues(number).find(isApprovedIssue);

    if (approved !== undefined) {
        setStatus(pr.sha, 'success', `Linked to approved issue #${approved}.`);
        upsertPolicyComment(
            number,
            `This pull request links approved issue #${approved}. The contribution policy check passes.`,
            false,
        );

        return true;
    }

    setStatus(pr.sha, 'failure', 'Link an issue that has the approved label.');
    upsertPolicyComment(number, failureComment(pr.author), true);

    return false;
};

const waitingSince = (number: number): number | undefined => {
    const times = readLines(
        `repos/${repository}/issues/${number}/events?per_page=100`,
        `.[] | select((.event == "labeled" and .label.name == "${LABEL_NEEDS_ISSUE}") or .event == "reopened") | [.created_at, .event, .actor.login] | @tsv`,
    )
        .map((line) => line.split('\t'))
        .filter(
            ([, event, actor]) => event === 'labeled' || isTrusted(actor, ''),
        )
        .map(([createdAt]) => createdAt)
        .sort();

    if (times.length === 0) {
        return undefined;
    }

    return Date.parse(times[times.length - 1]);
};

const closeWaitingPullRequest = (number: number): void => {
    const since = waitingSince(number);

    if (since === undefined || Date.now() - since < CLOSE_AFTER_DAYS * DAY_MS) {
        return;
    }

    const { author } = loadPullRequest(number);

    comment(
        number,
        `@${author}, this pull request did not link an issue with the \`${LABEL_APPROVED}\` label in ${CLOSE_AFTER_DAYS} days, so it is closed. When a maintainer approves the issue, link it and ask a maintainer to reopen this pull request. See [What you can send](${policyUrl}).`,
    );
    gh([
        'api',
        '-X',
        'PATCH',
        `repos/${repository}/pulls/${number}`,
        '-f',
        'state=closed',
    ]);
};

const sweep = (): void => {
    readLines(
        `repos/${repository}/issues?state=open&labels=${LABEL_NEEDS_ISSUE}&per_page=100`,
        '.[] | select(.pull_request != null) | .number',
    )
        .map(Number)
        .filter((number) => !checkPullRequest(number))
        .forEach(closeWaitingPullRequest);
};

const unquote = (value: string): string =>
    value.trim().replace(/^"(.*)"$/, '$1');

const loadForms = (): FormField[][] =>
    readdirSync(FORM_DIR)
        .filter((file) => file.endsWith('.yml') && file !== 'config.yml')
        .map((file) => {
            const fields: FormField[] = [];
            let option = '';

            readFileSync(join(FORM_DIR, file), 'utf8')
                .split('\n')
                .forEach((line) => {
                    const type = /^ {2}- type: (\w+)/.exec(line);

                    if (type) {
                        fields.push({
                            type: type[1],
                            label: '',
                            required: false,
                            requiredOptions: [],
                        });

                        return;
                    }

                    const current = fields[fields.length - 1];

                    if (current === undefined) {
                        return;
                    }

                    const label = /^ {6}label: (.+)$/.exec(line);
                    const optionLabel = /^ {8}- label: (.+)$/.exec(line);

                    if (label) {
                        current.label = unquote(label[1]);
                    }

                    if (/^ {6}required: true\s*$/.test(line)) {
                        current.required = true;
                    }

                    if (optionLabel) {
                        option = unquote(optionLabel[1]);
                    }

                    if (/^ {10}required: true\s*$/.test(line)) {
                        current.required = true;
                        current.requiredOptions.push(option);
                    }
                });

            return fields.filter(
                (field) => field.type !== 'markdown' && field.label !== '',
            );
        });

const formSections = (body: string): Map<string, string> => {
    const sections = new Map<string, string>();
    const parts = body.replace(/\r\n/g, '\n').split(/^### (.+)$/m);

    for (let index = 1; index < parts.length; index += 2) {
        sections.set(parts[index].trim(), parts[index + 1].trim());
    }

    return sections;
};

const isUnanswered = (
    field: FormField,
    sections: Map<string, string>,
): boolean => {
    const answer = sections.get(field.label);

    if (answer === undefined || answer === '' || answer === EMPTY_ANSWER) {
        return true;
    }

    if (field.type === 'checkboxes') {
        const checked = [...answer.matchAll(/^- \[[xX]\] (.+)$/gm)].map(
            (match) => match[1].trim(),
        );

        return field.requiredOptions.some(
            (option) => !checked.includes(option),
        );
    }

    if (field.type === 'dropdown') {
        return false;
    }

    return !/[\p{L}\p{N}].*[\p{L}\p{N}]/su.test(answer);
};

const missingAnswers = (
    form: FormField[],
    sections: Map<string, string>,
): string[] =>
    form
        .filter((field) => field.required && isUnanswered(field, sections))
        .map((field) => field.label);

const checkIssue = (number: number): void => {
    const [author, association, isPullRequest, labelList] = read(
        `repos/${repository}/issues/${number}`,
        '[.user.login, .author_association, (.pull_request != null), (.labels | map(.name) | join(","))] | @tsv',
    ).split('\t');
    const labels = labelList.split(',');

    if (isPullRequest === 'true' || isTrusted(author, association)) {
        return;
    }

    addLabel(number, LABEL_EXTERNAL, labels);

    const sections = formSections(
        read(`repos/${repository}/issues/${number}`, '.body // ""'),
    );
    const results = loadForms().map((form) => ({
        missing: missingAnswers(form, sections),
        present: form.filter((field) => sections.has(field.label)).length,
    }));

    if (results.some((result) => result.missing.length === 0)) {
        return;
    }

    const closest = results.sort(
        (left, right) => right.present - left.present,
    )[0];
    let reason = 'This issue was not created from an issue form.';

    if (closest !== undefined && closest.present > 0) {
        reason = `These required answers are missing or empty: ${closest.missing.map((label) => `**${label}**`).join(', ')}.`;
    }

    comment(
        number,
        [
            `@${author}, thank you for the report. ${reason}`,
            '',
            `We accept issues only from the [bug report or feature request forms](https://github.com/${repository}/issues/new/choose), with every required answer, so that we can act on them. Open a new issue from a form. For questions and open ideas, use [Discussions](https://github.com/${repository}/discussions). See [What you can send](${policyUrl}).`,
        ].join('\n'),
    );
    addLabel(number, LABEL_INVALID, labels);
    gh([
        'api',
        '-X',
        'PATCH',
        `repos/${repository}/issues/${number}`,
        '-f',
        'state=closed',
        '-f',
        'state_reason=not_planned',
    ]);
};

const [command, numberArgument] = process.argv.slice(2);

if (command === 'pr') {
    checkPullRequest(Number(numberArgument));
} else if (command === 'issue') {
    checkIssue(Number(numberArgument));
} else if (command === 'sweep') {
    sweep();
} else {
    process.stderr.write(
        'Usage: node .github/scripts/contribution-policy.ts <pr <number> | issue <number> | sweep>\n',
    );
    process.exit(1);
}
