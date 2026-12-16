export interface ActiveSession {
    id: string;
    user_agent: string | null;
    ip: string | null;
    last_active: string;
    is_current: boolean;
}
