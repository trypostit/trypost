import CodexOpenai from '@thesvg/vue/codex-openai';
import Cursor from '@thesvg/vue/cursor';
import GoogleSheets from '@thesvg/vue/google-sheets';
import GrokXai from '@thesvg/vue/grok-xai';
import McpModelContextProtocol from '@thesvg/vue/mcp-model-context-protocol';
import N8n from '@thesvg/vue/n8n';
import Notion from '@thesvg/vue/notion';
import Rss from '@thesvg/vue/rss';
import Slack from '@thesvg/vue/slack';
import Trello from '@thesvg/vue/trello';
import Wordpress from '@thesvg/vue/wordpress';
import Zapier from '@thesvg/vue/zapier';

import { DOCS_URL } from '@/lib/app/docs';
import { filled } from '@/lib/helpers';
import { chatGptMcpClient, claudeMcpClient } from '@/lib/mcpClients';
import type {
    Integration,
    IntegrationExample,
    IntegrationId,
    IntegrationStep,
} from '@/types/app/integration';
import type { BrandLogo } from '@/types/brand-logo';

type Translate = (key: string, replacements?: Record<string, string>) => string;

export const N8N_PACKAGE = '@trypost/n8n-nodes-trypost';

/** The invite to TryPost's Zapier app: it is in beta, so only an invited account finds it. */
const ZAPIER_INVITE_URL =
    'https://zapier.com/developer/public-invite/252364/7e8817477860447eadb77bb30ee35fb6/';

const AI_STEPS: IntegrationStep[] = [
    { key: 'listed', actions: [] },
    { key: 'login', actions: [] },
    { key: 'ask', actions: [] },
];

const PROMPTS: IntegrationExample[] = [
    { key: 'week' },
    { key: 'draft' },
];

const N8N_LOGO: BrandLogo = { logo: N8n, logoClass: '[&_path]:fill-current' };

const INTEGRATIONS: Record<IntegrationId, Integration> = {
    chatgpt: {
        id: 'chatgpt',
        brandName: chatGptMcpClient.label,
        copyGroup: 'ai',
        logo: chatGptMcpClient.logo,
        mainAction: 'open',
        openUrl: chatGptMcpClient.directoryUrl,
        selfHostedOpenUrl: chatGptMcpClient.connectorUrl,
        guideUrl: `${DOCS_URL}/ai/chatgpt`,
        steps: AI_STEPS,
        selfHostedSteps: [
            { key: 'manual_chatgpt', actions: ['connector'] },
            { key: 'login', actions: [] },
            { key: 'ask', actions: [] },
        ],
        examples: PROMPTS,
        hasPrompts: true,
    },
    claude: {
        id: 'claude',
        brandName: claudeMcpClient.label,
        copyGroup: 'ai',
        logo: claudeMcpClient.logo,
        mainAction: 'open',
        openUrl: claudeMcpClient.directoryUrl,
        selfHostedOpenUrl: claudeMcpClient.connectorUrl,
        guideUrl: `${DOCS_URL}/ai/claude`,
        steps: AI_STEPS,
        selfHostedSteps: [
            { key: 'manual_claude', actions: ['connector'] },
            { key: 'login', actions: [] },
            { key: 'ask', actions: [] },
        ],
        examples: PROMPTS,
        hasPrompts: true,
    },
    n8n: {
        id: 'n8n',
        brandName: 'n8n',
        copyGroup: 'n8n',
        ...N8N_LOGO,
        mainAction: 'api_key',
        openUrl: 'https://n8n.io/integrations/trypost/',
        steps: [
            { key: 'api_key', actions: ['key_access'] },
            { key: 'n8n_node', actions: ['package', 'open'] },
            { key: 'n8n_credential', actions: [] },
            { key: 'n8n_build', actions: [] },
        ],
        selfHostedSteps: [
            { key: 'api_key', actions: ['key_access'] },
            { key: 'n8n_node', actions: ['package', 'open'] },
            { key: 'n8n_credential_self_hosted', actions: ['base_url'] },
            { key: 'n8n_build', actions: [] },
        ],
        examples: [
            { key: 'sheet', app: { logo: GoogleSheets } },
            { key: 'rss', app: { logo: Rss } },
            { key: 'notion', app: { logo: Notion, logoClass: 'text-black!' } },
            { key: 'agent', app: N8N_LOGO },
        ],
        hasPrompts: false,
    },
    zapier: {
        id: 'zapier',
        brandName: 'Zapier',
        copyGroup: 'zapier',
        logo: Zapier,
        mainAction: 'api_key',
        openUrl: ZAPIER_INVITE_URL,
        steps: [
            { key: 'api_key', actions: ['key_access'] },
            { key: 'zapier_open', actions: ['open'] },
            { key: 'zapier_connection', actions: [] },
            { key: 'zapier_build', actions: [] },
        ],
        examples: [
            { key: 'sheet', app: { logo: GoogleSheets } },
            { key: 'wordpress', app: { logo: Wordpress } },
            { key: 'slack', app: { logo: Slack }, startsInTryPost: true },
            { key: 'trello', app: { logo: Trello } },
        ],
        hasPrompts: false,
    },
    mcp: {
        id: 'mcp',
        copyGroup: 'mcp',
        logo: McpModelContextProtocol,
        heroLogos: [
            { logo: Cursor, logoClass: '[&_path]:fill-current!' },
            { logo: CodexOpenai },
            { logo: GrokXai },
        ],
        guideUrl: `${DOCS_URL}/ai/introduction`,
        steps: [
            { key: 'manual_mcp', actions: ['connector', 'config'] },
            { key: 'login', actions: [] },
            { key: 'ask', actions: [] },
        ],
        examples: PROMPTS,
        hasPrompts: true,
    },
};

export const integrationFor = (id: IntegrationId): Integration =>
    INTEGRATIONS[id];

export const integrationSteps = (
    integration: Integration,
    selfHosted: boolean,
): IntegrationStep[] => {
    if (selfHosted && filled(integration.selfHostedSteps)) {
        return integration.selfHostedSteps;
    }

    return integration.steps;
};

export const integrationOpenUrl = (
    integration: Integration,
    selfHosted: boolean,
): string | undefined => {
    if (selfHosted && filled(integration.selfHostedOpenUrl)) {
        return integration.selfHostedOpenUrl;
    }

    return integration.openUrl;
};

export const integrationName = (
    integration: Integration,
    translate: Translate,
): string => {
    if (filled(integration.brandName)) {
        return integration.brandName;
    }

    return translate(`integrations.${integration.copyGroup}.name`);
};

export const integrationExampleKey = (
    integration: Integration,
    example: string,
): string => {
    if (integration.hasPrompts) {
        return `integrations.prompts.${example}`;
    }

    return `integrations.${integration.copyGroup}.examples.${example}`;
};

export const integrationExamplesHintKey = (integration: Integration): string => {
    if (integration.hasPrompts) {
        return 'integrations.examples_prompts';
    }

    return 'integrations.examples_workflows';
};
