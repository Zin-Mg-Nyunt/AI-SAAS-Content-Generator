import { describe, expect, it } from 'vitest';
import {
    activityVerb,
    bucketLabel,
    formatLatency,
    formatRate,
    niceMax,
    noTrafficNote,
    observedAgo,
    replyHref,
    usageBars,
    withoutMessageParam,
} from '@/lib/adminDashboard';
import type { UsageSeries } from '@/types';

const series: UsageSeries = {
    unit: 'day',
    models: [
        { id: 'a', label: 'a' },
        { id: 'b', label: 'b' },
    ],
    buckets: [
        {
            start: '2026-10-24T00:00:00Z',
            models: {
                a: { completed: 10, incomplete: 2, failed: 1 },
                b: { completed: 5, incomplete: 0, failed: 0 },
            },
        },
    ],
};

describe('usage chart (HLD A7 row 3)', () => {
    it('sums all models or only the chosen one', () => {
        expect(usageBars(series, null)[0]).toMatchObject({
            completed: 15,
            incomplete: 2,
            failed: 1,
            total: 18,
        });
        expect(usageBars(series, 'b')[0]).toMatchObject({ total: 5 });
    });

    it('picks a round axis maximum that covers the data', () => {
        expect(niceMax(0)).toBe(4);
        expect(niceMax(478)).toBe(500);
        expect(niceMax(18)).toBe(20);

        for (const value of [5, 99, 101, 1234]) {
            expect(niceMax(value)).toBeGreaterThanOrEqual(value);
        }
    });

    it('labels hours and days', () => {
        expect(bucketLabel('2026-10-24T14:00:00Z', 'hour')).toBe('14:00');
        expect(bucketLabel('2026-10-24T00:00:00Z', 'day')).toBe('24 Oct');
    });
});

describe('provider health (HLD A7 row 2)', () => {
    const now = new Date('2026-12-03T12:00:00Z');

    it('says there is no recent traffic instead of a fresh Healthy badge', () => {
        expect(
            noTrafficNote(
                {
                    status: 'healthy',
                    success_rate_last_hour: null,
                    last_observed_at: '2026-12-03T09:00:00Z',
                },
                now,
            ),
        ).toBe('No recent traffic · last observed 3 h ago: Healthy');
    });

    it('keeps the badge with traffic or for other statuses', () => {
        expect(
            noTrafficNote(
                {
                    status: 'healthy',
                    success_rate_last_hour: 0.9,
                    last_observed_at: null,
                },
                now,
            ),
        ).toBeNull();
        expect(
            noTrafficNote(
                {
                    status: 'cooling_down',
                    success_rate_last_hour: null,
                    last_observed_at: null,
                },
                now,
            ),
        ).toBeNull();
    });

    it('lowercases words but not month names mid-sentence', () => {
        expect(observedAgo('2026-12-03T11:59:50Z', now)).toBe('just now');
        expect(observedAgo('2026-11-13T12:00:00Z', now)).toBe('Nov 13');
    });

    it('formats rate and latency', () => {
        expect(formatRate(0.984)).toBe('98.4%');
        expect(formatLatency(1200)).toBe('1.2 s');
        expect(formatRate(null)).toBe('—');
    });
});

describe('activity and replies', () => {
    it('words actions', () => {
        expect(activityVerb('user.suspended')).toBe('suspended');
        expect(activityVerb('thing.new_action')).toBe('thing new action');
    });

    it('builds a mailto reply that cannot inject extra headers', () => {
        expect(replyHref('a@example.com', 'Hi & bye')).toBe(
            'mailto:a@example.com?subject=Re%3A%20Hi%20%26%20bye',
        );
        expect(replyHref('a?bcc=x@example.com', 's')).toBe(
            'mailto:a%3Fbcc%3Dx@example.com?subject=Re%3A%20s',
        );
    });
});

describe('closing the message drawer', () => {
    it('removes only the message parameter', () => {
        expect(withoutMessageParam('/admin/messages?message=3')).toBe(
            '/admin/messages',
        );
        expect(
            withoutMessageParam(
                '/admin/messages?status=new&message=3&q=a+b&page=2',
            ),
        ).toBe('/admin/messages?status=new&q=a+b&page=2');
        expect(withoutMessageParam('/admin/messages?status=read')).toBe(
            '/admin/messages?status=read',
        );
    });
});
