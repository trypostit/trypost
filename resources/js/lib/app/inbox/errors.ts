import { toast } from 'vue-sonner';

import { filled } from '@/lib/helpers';

export const toastFirstError = (errors: Record<string, string>): void => {
    const message = Object.values(errors)[0];

    if (filled(message)) {
        toast.error(message);
    }
};
