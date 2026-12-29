import { blank, filled, isEmpty, transform } from '@/lib/helpers';
import type { CannedResponsePerson } from '@/types/app/canned-response';

export const CANNED_RESPONSE_NAME_MAX_LENGTH = 100;
export const CANNED_RESPONSE_CONTENT_MAX_LENGTH = 1000;

export const CANNED_RESPONSE_VARIABLES = [
    'name',
    'first_name',
    'username',
] as const;

export type CannedResponseVariable = (typeof CANNED_RESPONSE_VARIABLES)[number];

const PLACEHOLDER = /\{(\w+)\}/g;

export interface CannedResponseSegment {
    text: string;
    isVariable: boolean;
}

const handleOf = (username: string | null): string =>
    transform(username, (value) => value.trim().replace(/^@+/, ''), '');

const firstWordOf = (name: string): string => name.split(' ')[0];

const mentionOf = (handle: string): string => {
    if (blank(handle)) {
        return '';
    }

    return `@${handle}`;
};

/** {username} is the handle as a mention (`@maria`); a missing name falls back to the bare handle; with neither the variables are left empty. */
const variableValues = (
    person: CannedResponsePerson,
): Record<CannedResponseVariable, string> => {
    const handle = handleOf(person.username);
    const name = transform(person.name, (value) => value.trim(), handle);

    return {
        name,
        first_name: firstWordOf(name),
        username: mentionOf(handle),
    };
};

const knownVariable = (name: string): CannedResponseVariable | undefined =>
    CANNED_RESPONSE_VARIABLES.find((candidate) => candidate === name);

/** The canned response's text with {name}, {first_name} and {username} filled in; any other braces stay as typed. */
export const fillCannedResponse = (
    content: string,
    person: CannedResponsePerson,
): string => {
    const values = variableValues(person);

    return content.replace(PLACEHOLDER, (placeholder, variable: string) => {
        const known = knownVariable(variable);

        if (!filled(known)) {
            return placeholder;
        }

        return values[known];
    });
};

export interface TextRange {
    start: number;
    end: number;
}

export type CaretDirection = 'backward' | 'forward';

/** Where each variable `fillCannedResponse` fills sits in the content, in order. */
export const cannedResponseVariableRanges = (content: string): TextRange[] =>
    [...content.matchAll(PLACEHOLDER)]
        .filter((match) => filled(knownVariable(match[1])))
        .map((match) => ({
            start: match.index,
            end: match.index + match[0].length,
        }));

/** The content split into plain runs and the variables `fillCannedResponse` fills, in order. */
export const cannedResponseSegments = (
    content: string,
): CannedResponseSegment[] => {
    const segments: CannedResponseSegment[] = [];
    let plainStart = 0;

    for (const variable of cannedResponseVariableRanges(content)) {
        segments.push({
            text: content.slice(plainStart, variable.start),
            isVariable: false,
        });
        segments.push({
            text: content.slice(variable.start, variable.end),
            isVariable: true,
        });
        plainStart = variable.end;
    }

    segments.push({ text: content.slice(plainStart), isVariable: false });

    return segments.filter((segment) => !isEmpty(segment.text));
};

const isInside = (variable: TextRange, offset: number): boolean => {
    if (offset <= variable.start) {
        return false;
    }

    return offset < variable.end;
};

const overlaps = (variable: TextRange, selection: TextRange): boolean => {
    if (variable.end <= selection.start) {
        return false;
    }

    return variable.start < selection.end;
};

const isBeside = (
    variable: TextRange,
    offset: number,
    direction: CaretDirection,
): boolean => {
    if (isInside(variable, offset)) {
        return true;
    }

    if (direction === 'backward') {
        return offset === variable.end;
    }

    return offset === variable.start;
};

/** The variable a caret at `offset` would step into or delete going in `direction`, if any. */
const variableBeside = (
    content: string,
    offset: number,
    direction: CaretDirection,
): TextRange | null =>
    cannedResponseVariableRanges(content).find((variable) =>
        isBeside(variable, offset, direction),
    ) ?? null;

/** A caret inside a variable moves to its nearest edge; anywhere else it stays. */
export const snapCannedResponseCaret = (
    content: string,
    offset: number,
): number => {
    const variable = cannedResponseVariableRanges(content).find((range) =>
        isInside(range, offset),
    );

    if (!filled(variable)) {
        return offset;
    }

    if (offset - variable.start <= variable.end - offset) {
        return variable.start;
    }

    return variable.end;
};

/** The selection widened so it covers every variable it touches in full. */
export const expandCannedResponseSelection = (
    content: string,
    selection: TextRange,
): TextRange =>
    cannedResponseVariableRanges(content)
        .filter((variable) => overlaps(variable, selection))
        .reduce(
            (wide, variable) => ({
                start: Math.min(wide.start, variable.start),
                end: Math.max(wide.end, variable.end),
            }),
            selection,
        );

/** Where the caret lands when an arrow key jumps over a whole variable, or null to move as usual. */
export const cannedResponseCaretJump = (
    content: string,
    offset: number,
    direction: CaretDirection,
): number | null => {
    const variable = variableBeside(content, offset, direction);

    if (!filled(variable)) {
        return null;
    }

    if (direction === 'backward') {
        return variable.start;
    }

    return variable.end;
};

/** What a delete key removes when it touches a variable, so the variable goes whole; null deletes as usual. */
export const cannedResponseDeletion = (
    content: string,
    selection: TextRange,
    direction: CaretDirection,
): TextRange | null => {
    if (selection.start === selection.end) {
        return variableBeside(content, selection.start, direction);
    }

    const expanded = expandCannedResponseSelection(content, selection);

    if (expanded.start === selection.start && expanded.end === selection.end) {
        return null;
    }

    return expanded;
};

/**
 * `text` with `insertion` put at the textarea's selection (or at the end),
 * and where the caret goes after it.
 */
export const insertAtSelection = (
    text: string,
    insertion: string,
    element: HTMLTextAreaElement | null,
): { text: string; caret: number } => {
    const start = element?.selectionStart ?? text.length;
    const end = element?.selectionEnd ?? text.length;

    return {
        text: `${text.slice(0, start)}${insertion}${text.slice(end)}`,
        caret: start + insertion.length,
    };
};
