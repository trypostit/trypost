import { isString } from '@/lib/helpers';

export const errorBody = (error: unknown): Record<string, unknown> => {
    const data = (error as { response?: { data?: unknown } } | null)?.response
        ?.data;

    if (!isString(data)) {
        return {};
    }

    try {
        return JSON.parse(data) ?? {};
    } catch {
        return {};
    }
};

export const errorStatus = (error: unknown): number | undefined =>
    (error as { response?: { status?: number } } | null)?.response?.status;

export const extractErrorMessage = (error: unknown): string | null => {
    const message = errorBody(error).message;

    if (!isString(message)) {
        return null;
    }

    return message;
};
