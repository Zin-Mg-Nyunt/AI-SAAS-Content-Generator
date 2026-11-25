import { describe, expect, it } from 'vitest';
import { formatUsd, pricePerCredit } from '@/lib/money';

describe('formatUsd', () => {
    it('formats integer cents as US dollars', () => {
        expect(formatUsd(499)).toBe('$4.99');
        expect(formatUsd(1999)).toBe('$19.99');
        expect(formatUsd(0)).toBe('$0.00');
    });
});

describe('pricePerCredit', () => {
    it('matches the HLD portfolio pricing table', () => {
        expect(pricePerCredit(499, 50)).toBe('$0.10');
        expect(pricePerCredit(999, 150)).toBe('$0.067');
        expect(pricePerCredit(1999, 400)).toBe('$0.05');
    });

    it('returns nothing for a package without credits', () => {
        expect(pricePerCredit(499, 0)).toBe('');
    });
});
