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

const postHogStub = {
    init: (_key: string, config: { before_send?: BeforeSend }) => {
        initializations++;
        if (config.before_send) {
            filter = config.before_send;
        }
    },
    set_config: (config: RecordingConfig) => recordingDisabled.push(config.disable_session_recording),
};

Object.assign(globalThis, { postHogStub });

const { syncPostHogContext, syncPostHogTracking } = await import(appFile);
const trackedPage = { props: { tracking: true, auth: { user: null } } };
const privatePage = { props: { tracking: false, auth: { user: null } } };
const eventAllowed = (): boolean => filter({ event: '$snapshot' }) !== null;

syncPostHogContext(privatePage);
const privateBootInitializations = initializations;

syncPostHogContext(trackedPage);
const trackedPageInitializations = initializations;
const trackedEventAllowed = eventAllowed();

syncPostHogTracking(privatePage);
const privatePageEventAllowed = eventAllowed();

syncPostHogTracking(trackedPage);
const backOnTrackedPageEventAllowed = eventAllowed();

console.log(
    JSON.stringify({
        privateBootInitializations,
        trackedPageInitializations,
        trackedEventAllowed,
        privatePageEventAllowed,
        backOnTrackedPageEventAllowed,
        recordingDisabled,
    }),
);
