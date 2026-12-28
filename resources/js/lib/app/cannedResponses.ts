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

export const CANNED_RESPONSE_VARIABLES = ['name', 'first_name', 'username'] as const;

export type CannedResponseVariable = (typeof CANNED_RESPONSE_VARIABLES)[number];

import { filled } from '@/lib/helpers';

const stripAt = (username: string | null): string => {
    if (!filled(username)) {
        return '';
    }

    return username.trim().replace(/^@+/, '');
};

const trimmedName = (name: string | null): string => {
    if (!filled(name)) {
        return '';
    }

    return name.trim();
};

const orUsername = (value: string, username: string): string => {
    if (filled(value)) {
        return value;
    }

    return username;
};

/**
 * The value each variable takes for the person being answered: the full
 * name, its first word, and the handle without "@". A missing name falls
 * back to the handle; with neither the variable is left empty.
 */
export const cannedResponseValues = (
    person: CannedResponsePerson,
): Record<CannedResponseVariable, string> => {
    const username = stripAt(person.username);
    const name = trimmedName(person.name);

    return {
        name: orUsername(name, username),
        first_name: orUsername(name.split(/\s+/)[0] ?? '', username),
        username,
    };
};

/** The canned response's text with {name}, {first_name} and {username} filled in. */
export const fillCannedResponse = (
    content: string,
    person: CannedResponsePerson,
): string => {
    const values = cannedResponseValues(person);

    return content.replace(
        /\{(name|first_name|username)\}/g,
        (_match, variable: CannedResponseVariable) => values[variable],
    );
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
