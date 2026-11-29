import { registerHooks } from 'node:module';
import path from 'node:path';
import { pathToFileURL } from 'node:url';

const [resourcesDir] = process.argv.slice(2);
const appFile = pathToFileURL(path.join(resourcesDir, 'posthog.ts')).href;
const sdkModule = 'data:text/javascript,export default globalThis.postHogStub';
const usersRoute = 'data:text/javascript,export const index = { url: () => "https://app.trypost.test/operations/users" };';

registerHooks({
    resolve: (specifier, context, nextResolve) => {
        if (specifier === 'posthog-js') {
            return { url: sdkModule, shortCircuit: true };
        }

        if (specifier === '@/routes/admin/users') {
            return { url: usersRoute, shortCircuit: true };
        }

        if (specifier.startsWith('@/')) {
            const file = path.join(resourcesDir, `${specifier.slice(2)}.ts`);

            return nextResolve(pathToFileURL(file).href, context);
        }

        return nextResolve(specifier, context);
    },
    load: (url, context, nextLoad) => {
        const loaded = nextLoad(url, context);

        if (url !== appFile) {
            return loaded;
        }

        return {
            ...loaded,
            source: `import.meta.env = { VITE_POSTHOG_ENABLED: 'true', VITE_POSTHOG_API_KEY: 'test' };\n${String(loaded.source)}`,
        };
    },
});

type RecordingConfig = { disable_session_recording: boolean };
type CaptureEvent = { event: string };
type BeforeSend = (event: CaptureEvent) => CaptureEvent | null;

let initializations = 0;
let filter: BeforeSend = (event) => event;
const recordingDisabled: boolean[] = [];
const consentChanges: boolean[] = [];
const location = { origin: 'https://app.trypost.test', pathname: '/operations/users' };

Object.assign(globalThis, {
    window: { location },
    postHogStub: {
        init: (_key: string, config: { before_send?: BeforeSend }) => {
            initializations++;
            if (config.before_send) {
                filter = config.before_send;
            }
        },
        set_config: (config: RecordingConfig) => recordingDisabled.push(config.disable_session_recording),
        has_opted_out_capturing: () => true,
        opt_in_capturing: () => consentChanges.push(true),
        opt_out_capturing: () => consentChanges.push(false),
    },
});

const { syncPostHogContext } = await import(appFile);
const normalPage = { component: 'app/publish/Index', props: { impersonating: false } };
const adminPage = { component: 'admin/users/Index', props: { impersonating: false } };
const impersonatedPage = { ...normalPage, props: { impersonating: true } };
const eventAllowed = (): boolean => filter({ event: '$snapshot' }) !== null;

syncPostHogContext(adminPage);
const privateBootInitializations = initializations;

location.pathname = '/calendar';
syncPostHogContext(normalPage);
const normalPageInitializations = initializations;
const normalEventAllowed = eventAllowed();

location.pathname = '/operations';
const adminRootEventBeforeNavigationAllowed = eventAllowed();
location.pathname = '/operations-guide';
const similarPathEventAllowed = eventAllowed();
location.pathname = '/operations/posts';
const adminEventBeforeNavigationAllowed = eventAllowed();
syncPostHogContext(adminPage);
const adminEventAllowed = eventAllowed();

location.pathname = '/calendar';
syncPostHogContext(normalPage);
syncPostHogContext(impersonatedPage);
const impersonationEventAllowed = eventAllowed();

syncPostHogContext(normalPage);
const restoredPageEventAllowed = eventAllowed();

console.log(JSON.stringify({
    privateBootInitializations,
    normalPageInitializations,
    normalEventAllowed,
    adminRootEventBeforeNavigationAllowed,
    similarPathEventAllowed,
    adminEventBeforeNavigationAllowed,
    adminEventAllowed,
    impersonationEventAllowed,
    restoredPageEventAllowed,
    recordingDisabled,
    consentChanges,
}));
