/** Money helpers. Amounts are integer cents with an explicit currency (HLD C3). */

const usd = new Intl.NumberFormat('en-US', {
    style: 'currency',
    currency: 'USD',
});

/** 499 → "$4.99". */
export function formatUsd(cents: number): string {
    return usd.format(cents / 100);
}

/**
 * Derived price per credit (HLD A4.2 §6, computed, never stored): rounded to three
 * decimals with trailing zeros trimmed to at least two, matching the HLD pricing
 * table (499/50 → "$0.10", 999/150 → "$0.067", 1999/400 → "$0.05").
 */
export function pricePerCredit(priceCents: number, credits: number): string {
    if (credits <= 0) {
        return '';
    }

    const dollars = (Math.round((priceCents / credits) * 10) / 1000).toFixed(3);
    const trimmed = dollars.replace(/0$/, '');

    return `$${trimmed}`;
}
