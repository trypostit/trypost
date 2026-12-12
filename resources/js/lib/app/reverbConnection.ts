import { filled } from '@/lib/helpers';

type ReverbBuildSettings = {
    host?: string;
    port?: string;
    scheme?: string;
};

type PageLocation = Pick<Location, 'hostname' | 'port' | 'protocol'>;

type ReverbConnection = {
    wsHost: string;
    wsPort: number;
    wssPort: number;
    forceTLS: boolean;
};

export const reverbConnection = (
    settings: ReverbBuildSettings,
    location: PageLocation,
): ReverbConnection => {
    // nginx in the published image proxies same-origin /app/ to Reverb.
    let wsHost = location.hostname;
    let port = location.port;
    let forceTLS = location.protocol === 'https:';
    if (filled(settings.host)) {
        wsHost = settings.host;
        port = settings.port ?? '';
        forceTLS = true;
        if (filled(settings.scheme)) {
            forceTLS = settings.scheme === 'https';
        }
    }

    if (filled(port)) {
        const socketPort = Number(port);

        return { wsHost, wsPort: socketPort, wssPort: socketPort, forceTLS };
    }

    return { wsHost, wsPort: 80, wssPort: 443, forceTLS };
};
