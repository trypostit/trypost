import type { Component } from 'vue';

import type { BrandLogo } from '@/types/brand-logo';

/** The MCP apps the in-app card shows connect steps for. */
export type McpClientId = 'claude' | 'chatgpt';

/** A step of the in-app card's dialog: `open` and `login` on Cloud, `add` and `login` on self-hosted. */
export type McpConnectStep = 'add' | 'login' | 'open';

export interface McpClient {
    id: McpClientId;
    label: string;
    /** The mark on neutral surfaces, in its brand color or the text color. */
    logo: Component;
    /** TryPost's page in the client's app directory: the Cloud server is listed there. */
    directoryUrl: string;
    /** Where the user adds a server by hand, for a self-hosted install. */
    connectorUrl: string;
    /** A button filled in the brand's color, with the mark in the button's text color. */
    brandButtonClass: string;
}

/** A connected app's logo, found by a word of the name the app registered with. */
export interface McpAppLogo extends BrandLogo {
    id: string;
    name: string;
}
