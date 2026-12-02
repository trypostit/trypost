import { isAppleOs } from '@/lib/userAgent';

export const isShiftEnter = (event: KeyboardEvent): boolean =>
    event.key === 'Enter' && event.shiftKey && !event.isComposing;

const USES_COMMAND_KEY = isAppleOs();

export const MODIFIER_KEY = USES_COMMAND_KEY ? 'Meta' : 'Control';

export const MODIFIER_KEY_LABEL = USES_COMMAND_KEY ? '⌘' : 'Ctrl';
