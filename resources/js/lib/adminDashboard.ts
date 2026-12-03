import { relativeTime } from '@/lib/dashboard';
import type {
    DashboardRange,
    ModelHealthTile,
    OutcomeCounts,
    UsageSeries,
} from '@/types';

/** Admin Dashboard and Contact Messages helpers (HLD A7). */

export const DASHBOARD_RANGES: { value: DashboardRange; label: string }[] = [
    { value: 'today', label: 'Today' },
    { value: '7d', label: 'Last 7 Days' },
    { value: '30d', label: 'Last 30 Days' },
    { value: 'month', label: 'This Month' },
    { value: 'year', label: 'This Year' },
    { value: 'custom', label: 'Custom' },
];

export type UsageBar = OutcomeCounts & { start: string; total: number };

/** One stacked bar per bucket, for all models or the chosen one. */
export function usageBars(
    series: UsageSeries,
    modelId: string | null,
): UsageBar[] {
    return series.buckets.map((bucket) => {
        const sum = { completed: 0, incomplete: 0, failed: 0 };

        for (const [id, counts] of Object.entries(bucket.models)) {
            if (modelId === null || id === modelId) {
                sum.completed += counts.completed;
                sum.incomplete += counts.incomplete;
                sum.failed += counts.failed;
            }
        }

        return {
            start: bucket.start,
            ...sum,
            total: sum.completed + sum.incomplete + sum.failed,
        };
    });
}

/** A round axis maximum that divides into four equal steps. */
export function niceMax(value: number): number {
    if (value <= 4) {
        return 4;
    }

    const step = value / 4;
    const magnitude = 10 ** Math.floor(Math.log10(step));
    const nice = [1, 1.25, 2, 2.5, 5, 10].find((n) => n * magnitude >= step)!;

    return Math.ceil(nice * magnitude) * 4;
}

/** Bucket label: "14:00" for hours, "24 Oct" for days (server time, UTC). */
export function bucketLabel(start: string, unit: 'hour' | 'day'): string {
    return new Intl.DateTimeFormat('en-GB', {
        timeZone: 'UTC',
        ...(unit === 'hour'
            ? { hour: '2-digit', minute: '2-digit', hour12: false }
            : { day: 'numeric', month: 'short' }),
    }).format(new Date(start));
}

/** "98.4%", "1.2 s"; a dash when there is nothing to show. */
export function formatRate(rate: number | null): string {
    return rate === null ? '—' : `${(rate * 100).toFixed(1)}%`;
}

export function formatLatency(ms: number | null): string {
    return ms === null ? '—' : `${(ms / 1000).toFixed(1)} s`;
}

/** "6 s ago" mid-sentence: "just now", "yesterday", but "Nov 13" keeps its capital. */
export function observedAgo(iso: string, now: Date): string {
    return relativeTime(iso, now).replace(/^(Just|Yesterday)/, (word) =>
        word.toLowerCase(),
    );
}

/**
 * HLD A7 "No traffic": a healthy model without recent traffic says so instead
 * of showing a fresh Healthy badge. Null = show the badge.
 */
export function noTrafficNote(
    tile: Pick<
        ModelHealthTile,
        'status' | 'success_rate_last_hour' | 'last_observed_at'
    >,
    now: Date | null,
): string | null {
    if (tile.status !== 'healthy' || tile.success_rate_last_hour !== null) {
        return null;
    }

    if (tile.last_observed_at === null || now === null) {
        return 'No recent traffic';
    }

    return `No recent traffic · last observed ${observedAgo(tile.last_observed_at, now)}: Healthy`;
}

const ACTIONS: Record<string, string> = {
    'user.suspended': 'suspended',
    'user.unsuspended': 'unsuspended',
    'user.deleted': 'deleted',
    'credits.adjusted': 'adjusted credits for',
    'template.updated': 'updated',
    'settings.updated': 'changed',
    'provider.updated': 'updated',
    'tone.deactivated': 'deactivated',
    'package.created': 'created',
    'category.created': 'created',
    'maintenance.enabled': 'turned maintenance on in',
    'maintenance.disabled': 'turned maintenance off in',
};

/** "suspended", "updated"…; unknown actions are shown as words. */
export function activityVerb(action: string): string {
    return ACTIONS[action] ?? action.replace(/[._]/g, ' ');
}

/** Reply opens the admin's own email app; the site sends nothing (HLD A7). */
export function replyHref(email: string, subject: string): string {
    const address = encodeURIComponent(email).replace('%40', '@');

    return `mailto:${address}?subject=${encodeURIComponent(`Re: ${subject}`)}`;
}

/**
 * The page URL without `message`, so a reload after closing the drawer does not
 * open it again. Takes and returns a relative URL (path, query, hash).
 */
export function withoutMessageParam(url: string): string {
    const parsed = new URL(url, 'http://localhost');
    parsed.searchParams.delete('message');

    return `${parsed.pathname}${parsed.search}${parsed.hash}`;
}
