import { useEventListener } from '@vueuse/core';
import { ref, type Ref } from 'vue';

import {
    cannedResponseCaretJump,
    cannedResponseDeletion,
    type CaretDirection,
    expandCannedResponseSelection,
    snapCannedResponseCaret,
    type TextRange,
} from '@/lib/app/cannedResponses';
import { filled, isEmpty } from '@/lib/helpers';

const BACKWARD_DELETIONS = ['deleteContentBackward', 'deleteWordBackward'];
const FORWARD_DELETIONS = ['deleteContentForward', 'deleteWordForward'];
const INSERTIONS = [
    'insertText',
    'insertReplacementText',
    'insertFromPaste',
    'insertFromDrop',
    'insertLineBreak',
    'insertParagraph',
];
const LINE_BREAKS = ['insertLineBreak', 'insertParagraph'];
const MODIFIER_KEYS = ['altKey', 'ctrlKey', 'metaKey'] as const;

const selectionOf = (element: HTMLTextAreaElement): TextRange => ({
    start: element.selectionStart,
    end: element.selectionEnd,
});

const isCollapsed = (range: TextRange): boolean => range.start === range.end;

const isSameRange = (first: TextRange, second: TextRange): boolean => {
    if (first.start !== second.start) {
        return false;
    }

    return first.end === second.end;
};

/** The selection a typed text or an insert replaces: a caret outside every variable, a selection over whole ones. */
const settledSelection = (element: HTMLTextAreaElement): TextRange => {
    const selection = selectionOf(element);

    if (!isCollapsed(selection)) {
        return expandCannedResponseSelection(element.value, selection);
    }

    const caret = snapCannedResponseCaret(element.value, selection.start);

    return { start: caret, end: caret };
};

const runEditCommand = (text: string): boolean => {
    if (isEmpty(text)) {
        return document.execCommand('delete');
    }

    return document.execCommand('insertText', false, text);
};

/**
 * The browser's own edit command keeps the field's undo history and fires the
 * `input` event v-model reads; `setRangeText` is the fallback where it is gone.
 */
const replaceRange = (
    element: HTMLTextAreaElement,
    range: TextRange,
    text: string,
): void => {
    element.setSelectionRange(range.start, range.end);

    if (runEditCommand(text)) {
        return;
    }

    element.setRangeText(text, range.start, range.end, 'end');
    element.dispatchEvent(new Event('input', { bubbles: true }));
};

const deletionDirection = (inputType: string): CaretDirection | null => {
    if (BACKWARD_DELETIONS.includes(inputType)) {
        return 'backward';
    }

    if (FORWARD_DELETIONS.includes(inputType)) {
        return 'forward';
    }

    return null;
};

const insertedText = (event: InputEvent): string => {
    if (LINE_BREAKS.includes(event.inputType)) {
        return '\n';
    }

    if (filled(event.data)) {
        return event.data;
    }

    return event.dataTransfer?.getData('text/plain') ?? '';
};

const isRightToLeft = (element: HTMLTextAreaElement): boolean =>
    element.matches(':dir(rtl)');

const visualDirection = (
    direction: CaretDirection,
    element: HTMLTextAreaElement,
): CaretDirection => {
    if (!isRightToLeft(element)) {
        return direction;
    }

    if (direction === 'backward') {
        return 'forward';
    }

    return 'backward';
};

const arrowDirection = (
    event: KeyboardEvent,
    element: HTMLTextAreaElement,
): CaretDirection | null => {
    if (MODIFIER_KEYS.some((modifier) => event[modifier])) {
        return null;
    }

    if (event.key === 'ArrowLeft') {
        return visualDirection('backward', element);
    }

    if (event.key === 'ArrowRight') {
        return visualDirection('forward', element);
    }

    return null;
};

const selectionFocus = (element: HTMLTextAreaElement): number => {
    if (element.selectionDirection === 'backward') {
        return element.selectionStart;
    }

    return element.selectionEnd;
};

const selectionAnchor = (element: HTMLTextAreaElement): number => {
    if (element.selectionDirection === 'backward') {
        return element.selectionEnd;
    }

    return element.selectionStart;
};

const selectBetween = (
    element: HTMLTextAreaElement,
    anchor: number,
    focus: number,
): void => {
    if (focus < anchor) {
        element.setSelectionRange(focus, anchor, 'backward');

        return;
    }

    element.setSelectionRange(anchor, focus, 'forward');
};

/**
 * Makes each variable of a canned response field act as one block: the caret
 * never rests inside one, arrows jump over it, and deleting, typing, cutting or
 * inserting into it takes the whole variable.
 */
export const useCannedResponseVariableEditing = (
    textarea: Readonly<Ref<HTMLTextAreaElement | null>>,
) => {
    const isPointerDown = ref(false);

    const snapCaret = (): void => {
        const element = textarea.value;

        if (!element || document.activeElement !== element) {
            return;
        }

        const selection = selectionOf(element);

        if (!isCollapsed(selection)) {
            return;
        }

        const caret = snapCannedResponseCaret(element.value, selection.start);

        if (caret === selection.start) {
            return;
        }

        element.setSelectionRange(caret, caret);
    };

    const deleteWhole = (
        event: InputEvent,
        element: HTMLTextAreaElement,
        direction: CaretDirection,
    ): void => {
        const deletion = cannedResponseDeletion(
            element.value,
            selectionOf(element),
            direction,
        );

        if (!filled(deletion)) {
            return;
        }

        event.preventDefault();
        replaceRange(element, deletion, '');
    };

    const insertOutside = (
        event: InputEvent,
        element: HTMLTextAreaElement,
    ): void => {
        const settled = settledSelection(element);

        if (isSameRange(settled, selectionOf(element))) {
            return;
        }

        event.preventDefault();
        replaceRange(element, settled, insertedText(event));
    };

    const onBeforeInput = (event: InputEvent): void => {
        const element = textarea.value;

        if (!element || event.isComposing) {
            return;
        }

        const direction = deletionDirection(event.inputType);

        if (filled(direction)) {
            deleteWhole(event, element, direction);

            return;
        }

        if (INSERTIONS.includes(event.inputType)) {
            insertOutside(event, element);
        }
    };

    const moveOverVariable = (
        event: KeyboardEvent,
        element: HTMLTextAreaElement,
        direction: CaretDirection,
    ): void => {
        if (!isCollapsed(selectionOf(element))) {
            return;
        }

        const caret = cannedResponseCaretJump(
            element.value,
            element.selectionStart,
            direction,
        );

        if (!filled(caret)) {
            return;
        }

        event.preventDefault();
        element.setSelectionRange(caret, caret);
    };

    const extendOverVariable = (
        event: KeyboardEvent,
        element: HTMLTextAreaElement,
        direction: CaretDirection,
    ): void => {
        const focus = cannedResponseCaretJump(
            element.value,
            selectionFocus(element),
            direction,
        );

        if (!filled(focus)) {
            return;
        }

        event.preventDefault();
        selectBetween(element, selectionAnchor(element), focus);
    };

    const onKeydown = (event: KeyboardEvent): void => {
        const element = textarea.value;

        if (!element || event.isComposing) {
            return;
        }

        const direction = arrowDirection(event, element);

        if (!filled(direction)) {
            return;
        }

        if (event.shiftKey) {
            extendOverVariable(event, element, direction);

            return;
        }

        moveOverVariable(event, element, direction);
    };

    const onCut = (): void => {
        const element = textarea.value;

        if (!element) {
            return;
        }

        const settled = settledSelection(element);

        element.setSelectionRange(settled.start, settled.end);
    };

    const onPointerDown = (): void => {
        isPointerDown.value = true;
    };

    const insertText = (text: string): void => {
        const element = textarea.value;

        if (!element) {
            return;
        }

        const settled = settledSelection(element);

        element.focus();
        replaceRange(element, settled, text);
    };

    useEventListener(document, 'selectionchange', () => {
        if (isPointerDown.value) {
            return;
        }

        snapCaret();
    });

    useEventListener(window, 'pointerup', () => {
        isPointerDown.value = false;
        snapCaret();
    });

    return { onBeforeInput, onKeydown, onCut, onPointerDown, insertText };
};
