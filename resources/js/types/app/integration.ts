import type { BrandLogo } from '@/types/brand-logo';

/** Mirrors the backend `App\Enums\Integration\Integration`. */
export type IntegrationId = 'chatgpt' | 'claude' | 'n8n' | 'zapier' | 'mcp';

/** What a step gives the user to click or copy. */
export type IntegrationStepAction =
    | 'base_url'
    | 'config'
    | 'connector'
    | 'key_access'
    | 'open'
    | 'package';

export interface IntegrationStep {
    /** The step's copy, `integrations.steps.<key>`. */
    key: string;
    actions: IntegrationStepAction[];
}

export interface IntegrationExample {
    key: string;
    /** The other app in a workflow idea. */
    app?: BrandLogo;
    /** The workflow starts in TryPost and ends in the other app. */
    startsInTryPost?: boolean;
}

export interface Integration extends BrandLogo {
    id: IntegrationId;
    /** The brand name; without one the name is translated, `integrations.<copyGroup>.name`. */
    brandName?: string;
    /** Where its tagline and intro are, `integrations.<copyGroup>`. */
    copyGroup: 'ai' | 'mcp' | 'n8n' | 'zapier';
    /** Shown on its page's cover instead of its own logo. */
    heroLogos?: BrandLogo[];
    /** The page's one main button. */
    mainAction?: 'api_key' | 'open';
    openUrl?: string;
    selfHostedOpenUrl?: string;
    guideUrl?: string;
    steps: IntegrationStep[];
    selfHostedSteps?: IntegrationStep[];
    examples: IntegrationExample[];
    /** Its examples are prompts to paste in the app, not ideas of what to build. */
    hasPrompts: boolean;
}
