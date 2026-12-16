export type PaymentKind = 'subscription' | 'wallet';

export interface Payment {
    id: string;
    date: string;
    kind: PaymentKind;
    total: string;
    invoice_url: string;
}

export interface PaymentPage {
    data: Payment[];
}
