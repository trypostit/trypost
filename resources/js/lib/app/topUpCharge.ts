export const reaisCentsFor = (dollars: number, rate: number): number =>
    Math.ceil(Number((dollars * 100 * rate).toFixed(6)));
