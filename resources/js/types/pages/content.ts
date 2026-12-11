import type { ContentDetail, ContentSummary } from '../generation';
import type { Paginated } from '../pagination';

/**
 * A Content History row: the summary and a 200-character snippet only. Row
 * Copy fetches the full text on demand (D-050), so the page props and the
 * browser history never hold 20 full articles.
 */
export type ContentListItem = ContentSummary;

/** The full text of one item, from `GET /content/{id}` as JSON (owner only). */
export type ContentCopy = {
    id: string;
    content_html: string;
    content_text: string;
};

/** Active History filters as sent back by the server (all optional). */
export type ContentHistoryFilters = {
    q: string | null;
    /** Template filter value from `options.templates`. */
    template: string | null;
    /** Tone filter value from `options.tones`. */
    tone: string | null;
    /** Inclusive dates, YYYY-MM-DD. */
    from: string | null;
    to: string | null;
};

/** A filter choice; `available: false` = deleted, shown from the snapshot name. */
export type ContentFilterOption = {
    value: string;
    label: string;
    available: boolean;
};

/** Props for `user/ContentHistory` (HLD U3): ContentController@index in Stage D. */
export type ContentHistoryPageProps = {
    contents: Paginated<ContentListItem>;
    filters: ContentHistoryFilters;
    options: {
        templates: ContentFilterOption[];
        tones: ContentFilterOption[];
    };
    /** False only when the user has no content at all ("No content yet"). */
    hasContent: boolean;
};

/** Props for `user/ContentDetail` (HLD U3a): owner only, 404 otherwise. */
export type ContentDetailPageProps = {
    content: ContentDetail;
};
