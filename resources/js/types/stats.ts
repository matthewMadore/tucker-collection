/**
 * The snapshot the analytics pipeline published (its contract is in
 * analytics/docs/data-model.md; stats-contract.ts checks this type
 * against the pipeline's example payload). Rates are null until enough visitors are
 * behind them to mean something.
 */
export type Stats = {
    period_days: number;
    totals: {
        visitors: number;
        visits: number;
        page_views: number;
        pages_per_visit: number | null;
    };
    daily: { date: string; page_views: number; visitors: number }[];
    funnel: { step: string; visitors: number }[];
    orders: number;
    pieces: {
        piece_id: number;
        name: string;
        series: string | null;
        views: number;
        visitors: number;
        photo_opens: number;
        asks: number;
        messages: number;
        sold: boolean;
        ask_rate: number | null;
    }[];
    series: { name: string; views: number; visitors: number }[];
    filters: { label: string; uses: number }[];
    referrers: { source: string; visits: number }[];
    devices: { device: string; visitors: number; share: number }[];
    cover_candidates: {
        piece_id: number;
        name: string;
        position: number;
        share: number;
        photo_opens: number;
    }[];
};
