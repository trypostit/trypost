export const isShiftEnter = (event: KeyboardEvent): boolean =>
    event.key === 'Enter' && event.shiftKey && !event.isComposing;

const IS_MAC = /Mac|iPhone|iPad/.test(navigator.platform);

export const MODIFIER_KEY = IS_MAC ? 'Meta' : 'Control';

export const MODIFIER_KEY_LABEL = IS_MAC ? '⌘' : 'Ctrl';
