export type IngestionStatus = 'queued' | 'running' | 'succeeded' | 'failed';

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
    started_at: string | null;
    finished_at: string | null;
    created_at: string | null;
};
