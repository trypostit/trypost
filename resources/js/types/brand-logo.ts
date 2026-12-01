import type { Component } from 'vue';

/** A brand's mark; a one-color mark gets `fill-current` in `logoClass` so it follows the theme. */
export interface BrandLogo {
    logo: Component;
    logoClass?: string;
}
