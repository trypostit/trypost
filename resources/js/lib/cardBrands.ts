import { IconCreditCard } from '@tabler/icons-vue';
import AmericanExpress from '@thesvg/vue/american-express';
import DinersClub from '@thesvg/vue/diners-club';
import Discover from '@thesvg/vue/discover';
import Jcb from '@thesvg/vue/jcb';
import Mastercard from '@thesvg/vue/mastercard';
import StripeLink from '@thesvg/vue/stripe-link';
import Visa from '@thesvg/vue/visa';
import type { Component } from 'vue';

import { filled } from '@/lib/helpers';

interface CardBrand {
    name: string;
    logo: Component;
}

/** Card brands as Stripe names them (`card.brand`). A brand the logo package does not have gets the card icon. */
const CARD_BRANDS: Partial<Record<string, CardBrand>> = {
    amex: { name: 'American Express', logo: AmericanExpress },
    cartes_bancaires: { name: 'Cartes Bancaires', logo: IconCreditCard },
    diners: { name: 'Diners Club', logo: DinersClub },
    discover: { name: 'Discover', logo: Discover },
    eftpos_au: { name: 'eftpos', logo: IconCreditCard },
    interac: { name: 'Interac', logo: IconCreditCard },
    jcb: { name: 'JCB', logo: Jcb },
    link: { name: 'Link', logo: StripeLink },
    mastercard: { name: 'Mastercard', logo: Mastercard },
    unionpay: { name: 'UnionPay', logo: IconCreditCard },
    visa: { name: 'Visa', logo: Visa },
};

export const cardBrand = (brand: string): CardBrand => {
    const known = CARD_BRANDS[brand];

    if (filled(known)) {
        return known;
    }

    return {
        name: brand.charAt(0).toUpperCase() + brand.slice(1),
        logo: IconCreditCard,
    };
};
