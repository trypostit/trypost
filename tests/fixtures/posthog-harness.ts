import { registerHooks } from 'node:module';
import path from 'node:path';
import { pathToFileURL } from 'node:url';

const [resourcesDir] = process.argv.slice(2);
const appFile = pathToFileURL(path.join(resourcesDir, 'posthog.ts')).href;
const sdkModule = 'data:text/javascript,export default globalThis.postHogStub';

registerHooks({
    resolve: (specifier, context, nextResolve) => {
        if (specifier === 'posthog-js') {
            return { url: sdkModule, shortCircuit: true };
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
const location = { pathname: '/operations/users' };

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

const { syncPostHogAfterVisit, syncPostHogContext } = await import(appFile);
const normalPage = { props: { postHogCapture: true } };
const privatePage = { props: { postHogCapture: false } };
const eventAllowed = (): boolean => filter({ event: '$snapshot' }) !== null;

syncPostHogContext(privatePage);
const privateBootInitializations = initializations;

location.pathname = '/calendar';
syncPostHogContext(normalPage);
const normalPageInitializations = initializations;
const normalEventAllowed = eventAllowed();

location.pathname = '/operations/users';
const eventDuringNavigationAllowed = eventAllowed();
syncPostHogContext(privatePage);
const privatePageEventAllowed = eventAllowed();

location.pathname = '/operations-guide';
syncPostHogAfterVisit(normalPage);
const publicPageEventAllowed = eventAllowed();

console.log(
    JSON.stringify({
        privateBootInitializations,
        normalPageInitializations,
        normalEventAllowed,
        eventDuringNavigationAllowed,
        privatePageEventAllowed,
        publicPageEventAllowed,
        recordingDisabled,
        consentChanges,
    }),
);
