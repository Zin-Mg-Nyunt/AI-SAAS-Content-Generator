import type { ContentDetail, ContentSummary } from '../generation';
import type { Paginated } from '../pagination';

/** A Content History row: the summary plus the full text, so row Copy needs no request. */
export type ContentListItem = ContentSummary & {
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
