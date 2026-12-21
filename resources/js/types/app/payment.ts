export type PaymentKind = 'subscription' | 'wallet';

export type PaymentDescription =
    | 'started'
    | 'renewal'
    | 'plan_change'
    | 'top_up'
    | 'subscription';

export interface Payment {
    id: string;
    date: string;
    kind: PaymentKind;
    description: PaymentDescription;
    number: string | null;
    total: string;
    refunded: boolean;
    invoice_url: string;
}

export interface PaymentPage {
    data: Payment[];
}
