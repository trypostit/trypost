import { useHttp } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref, watch, type Ref } from 'vue';
import { toast } from 'vue-sonner';

export const useChannelSwitch = (
    stored: () => boolean,
    url: () => string,
    failedKey: string,
    isReloading: Ref<boolean> = ref(false),
) => {
    const http = useHttp<{ enabled: boolean }>({ enabled: stored() });
    const enabled = computed(() => http.enabled);

    const isSaving = computed((): boolean => {
        if (http.processing) {
            return true;
        }

        return isReloading.value;
    });

    watch(stored, (value) => {
        if (isSaving.value) {
            return;
        }

        http.enabled = value;
    });

    const setEnabled = async (next: boolean): Promise<boolean> => {
        if (isSaving.value) {
            return false;
        }

        const previous = http.enabled;
        http.enabled = next;

        try {
            await http.put(url());

            return true;
        } catch {
            http.enabled = previous;
            toast.error(trans(failedKey));

            return false;
        }
    };

    const applyStored = (): void => {
        http.enabled = stored();
    };

    return { enabled, isSaving, setEnabled, applyStored };
};
