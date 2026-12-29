import { reactive } from 'vue';

/**
 * Drafts kept outside the components, keyed by what they answer, so a
 * real-time reload of the inbox (or opening another item) never loses what
 * was typed.
 */
export const createInboxDraftStore = () => {
    const drafts = reactive<Record<string, string>>({});
    const sending = reactive<Record<string, boolean>>({});
    const errors = reactive<Record<string, string | undefined>>({});

    const draftFor = (key: string, prefill: string): string =>
        drafts[key] ?? prefill;

    const updateDraft = (key: string, text: string): void => {
        drafts[key] = text;
        errors[key] = undefined;
    };

    const isSending = (key: string): boolean => Boolean(sending[key]);

    const errorFor = (key: string): string | undefined => errors[key];

    const startSending = (key: string): void => {
        sending[key] = true;
        errors[key] = undefined;
    };

    const finishSending = (key: string): void => {
        sending[key] = false;
    };

    const fail = (key: string, error: string | undefined): void => {
        errors[key] = error;
    };

    const forgetDraft = (key: string): void => {
        delete drafts[key];
    };

    return {
        draftFor,
        updateDraft,
        isSending,
        errorFor,
        startSending,
        finishSending,
        fail,
        forgetDraft,
    };
};
