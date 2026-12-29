import { filled, isEmpty, transform } from '@/lib/helpers';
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

/** A missing name falls back to the handle; with neither the variable is left empty. */
const variableValues = (
    person: CannedResponsePerson,
): Record<CannedResponseVariable, string> => {
    const handle = handleOf(person.username);
    const name = transform(person.name, (value) => value.trim(), handle);

    return {
        name,
        first_name: firstWordOf(name),
        username: handle,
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

/** The content split into plain runs and the variables `fillCannedResponse` fills, in order. */
export const cannedResponseSegments = (
    content: string,
): CannedResponseSegment[] => {
    const segments: CannedResponseSegment[] = [];
    let plainStart = 0;

    for (const match of content.matchAll(PLACEHOLDER)) {
        if (!filled(knownVariable(match[1]))) {
            continue;
        }

        segments.push({
            text: content.slice(plainStart, match.index),
            isVariable: false,
        });
        segments.push({ text: match[0], isVariable: true });
        plainStart = match.index + match[0].length;
    }

    segments.push({ text: content.slice(plainStart), isVariable: false });

    return segments.filter((segment) => !isEmpty(segment.text));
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
