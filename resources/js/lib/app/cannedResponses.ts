import { transform } from '@/lib/helpers';

export interface CannedResponse {
    id: string;
    name: string;
    content: string;
}

export interface CannedResponsePerson {
    name: string | null;
    username: string | null;
}

export const CANNED_RESPONSE_NAME_MAX_LENGTH = 100;
export const CANNED_RESPONSE_CONTENT_MAX_LENGTH = 1000;

export const CANNED_RESPONSE_VARIABLES = [
    'name',
    'first_name',
    'username',
] as const;

export type CannedResponseVariable = (typeof CANNED_RESPONSE_VARIABLES)[number];

const PLACEHOLDER = /\{(\w+)\}/g;

const handleOf = (username: string | null): string =>
    transform(username, (value) => value.trim().replace(/^@+/, ''), '');

const firstWordOf = (name: string): string => name.split(' ')[0];

/** A missing name falls back to the handle; with neither the variable is left empty. */
const variableValues = (
    person: CannedResponsePerson,
): Record<string, string> => {
    const handle = handleOf(person.username);
    const name = transform(person.name, (value) => value.trim(), handle);

    return {
        name,
        first_name: firstWordOf(name),
        username: handle,
    };
};

/** The canned response's text with {name}, {first_name} and {username} filled in; any other braces stay as typed. */
export const fillCannedResponse = (
    content: string,
    person: CannedResponsePerson,
): string => {
    const values = variableValues(person);

    return content.replace(PLACEHOLDER, (placeholder, variable: string) => {
        if (!Object.hasOwn(values, variable)) {
            return placeholder;
        }

        return values[variable];
    });
};

/**
 * `text` with `insertion` put at the textarea's selection (or at the end),
 * and where the caret goes after it.
 */
export const insertAtSelection = (
    text: string,
    insertion: string,
    element: HTMLTextAreaElement | HTMLInputElement | null,
): { text: string; caret: number } => {
    const start = element?.selectionStart ?? text.length;
    const end = element?.selectionEnd ?? text.length;

    return {
        text: `${text.slice(0, start)}${insertion}${text.slice(end)}`,
        caret: start + insertion.length,
    };
};
