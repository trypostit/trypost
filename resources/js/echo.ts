import { configureEcho } from '@laravel/echo-vue';

import { reverbConnection } from '@/lib/app/reverbConnection';

configureEcho({
    broadcaster: 'reverb',
    key: import.meta.env.VITE_REVERB_APP_KEY,
    ...reverbConnection(
        {
            host: import.meta.env.VITE_REVERB_HOST,
            port: import.meta.env.VITE_REVERB_PORT,
            scheme: import.meta.env.VITE_REVERB_SCHEME,
        },
        window.location,
    ),
    enabledTransports: ['ws', 'wss'],
});
