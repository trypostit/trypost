import { computed, type Ref } from 'vue';

import { byteLength, characterCount } from '@/lib/app/characters';
import { InboxTextLengthUnit } from '@/types/app/inbox';

const COUNTER_THRESHOLD = 0.9;

type Translate = (key: string, replacements?: Record<string, string>) => string;

export const useInboxTextLength = (
    text: Ref<string>,
    maxLength: Ref<number>,
    unit: Ref<InboxTextLengthUnit | null | undefined>,
) => {
    const countsBytes = computed(
        () => unit.value === InboxTextLengthUnit.Bytes,
    );

    const length = computed((): number => {
        if (countsBytes.value) {
            return byteLength(text.value);
        }

        return characterCount(text.value);
    });

    const isTooLong = computed((): boolean => {
        if (maxLength.value <= 0) {
            return false;
        }

        return length.value > maxLength.value;
    });

    const showsCounter = computed((): boolean => {
        if (maxLength.value <= 0) {
            return false;
        }

        return length.value >= Math.floor(maxLength.value * COUNTER_THRESHOLD);
    });

    const counterText = (translate: Translate): string | null => {
        if (!showsCounter.value) {
            return null;
        }

        if (countsBytes.value) {
            return translate('inbox.counter.bytes', {
                length: String(length.value),
                max: String(maxLength.value),
            });
        }

        return `${length.value}/${maxLength.value}`;
    };

    return { isTooLong, counterText };
};
