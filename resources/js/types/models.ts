export type IngestionStatus = 'queued' | 'running' | 'succeeded' | 'failed';

export type ThemesStatus =
    | 'pending'
    | 'running'
    | 'succeeded'
    | 'failed'
    | 'skipped';

export type Storefront = {
    code: string;
    name: string;
};

export type Subject = {
    id: number;
    provider: string;
    external_id: string;
    kind: 'app' | 'product' | 'place' | 'business';
    name: string;
    icon_url: string | null;
    locale: string;
    locale_name: string;
    average_rating: number | null;
    rating_count: number | null;
    developer: string | null;
    review_count: number;
    last_ingested_at: string | null;
    latest_ingestion_id: number | null;
};

export type Ingestion = {
    id: number;
    status: IngestionStatus;
    pages_fetched: number;
    reviews_seen: number;
    reviews_new: number;
    reviews_duplicate: number;
    reviews_updated: number;
    error: string | null;
    themes_status: ThemesStatus | null;
    started_at: string | null;
    finished_at: string | null;
    created_at: string | null;
};

export type Coverage = {
    review_count: number;
    first_review_at: string | null;
    last_review_at: string | null;
    rating_count: number | null;
    reviews_duplicate: number | null;
    pages_fetched: number | null;
    ingested_at: string | null;
};

export type TrendBucket = 'day' | 'week' | 'month';

export type TrendPoint = {
    period: string;
    average: number;
    count: number;
};

export type Theme = {
    id: number;
    kind: 'praise' | 'pain_point';
    label: string;
    summary: string;
    review_count: number;
    review_ids: number[];
};

export type SummaryReview = {
    id: number;
    rating: number;
    title: string | null;
    body: string;
    author: string | null;
    published_at: string;
    version: string | null;
};

export type Readiness = {
    ready: boolean;
    reason:
        | 'too_few_reviews'
        | 'themes_pending'
        | 'themes_failed'
        | 'ingestion_running'
        | null;
    message: string;
};

export type Summary = {
    coverage: Coverage;
    distribution: { rating: number; count: number }[];
    trend: { bucket: TrendBucket; points: TrendPoint[] };
    themes_status: ThemesStatus | null;
    themes_error: string | null;
    themes: Theme[];
    reviews: Record<string, SummaryReview>;
    readiness: Readiness;
};
