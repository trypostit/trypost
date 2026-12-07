import { filled } from '@/lib/helpers';

/** The `VITE_REVERB_*` values Vite baked into the bundle; any of them may be missing. */
export type ReverbBuildSettings = {
    host?: string;
    port?: string;
    scheme?: string;
};

/** Where the page itself was served from. */
export type PageLocation = Pick<Location, 'hostname' | 'port' | 'protocol'>;

/** The connection options Echo takes for Reverb. */
export type ReverbConnection = {
    wsHost: string;
    wsPort: number;
    wssPort: number;
    forceTLS: boolean;
};

/**
 * Where the browser opens the Reverb socket. A host baked in at build time
 * (`VITE_REVERB_HOST`) wins, with its port and scheme, as before. Without one,
 * the socket goes to the page's own host, port and scheme: the image's nginx
 * proxies `/app/` to Reverb on the app's port, so one published image works on
 * any domain, behind any TLS proxy, with no rebuild.
 */
export const reverbConnection = (
    settings: ReverbBuildSettings,
    location: PageLocation,
): ReverbConnection => {
    if (filled(settings.host)) {
        const port = filled(settings.port) ? Number(settings.port) : undefined;

        return {
            wsHost: settings.host,
            wsPort: port ?? 80,
            wssPort: port ?? 443,
            forceTLS:
                (filled(settings.scheme) ? settings.scheme : 'https') ===
                'https',
        };
    }

    const port = filled(location.port) ? Number(location.port) : undefined;

    return {
        wsHost: location.hostname,
        wsPort: port ?? 80,
        wssPort: port ?? 443,
        forceTLS: location.protocol === 'https:',
    };
};
