export interface CannedResponse {
    id: string;
    name: string;
    content: string;
}

export interface CannedResponsePerson {
    name: string | null;
    username: string | null;
}

export type CannedResponseFormMode = 'create' | 'edit';
