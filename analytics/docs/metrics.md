# Metric dictionary

Status: **built (2026-12-26) and running hourly in production**. Every number on the Stats page, defined once, so
the page, the SQL and the tests agree. All counts exclude bots, removed
duplicates and logged-in admins (see [events.md](events.md)). Periods are
in the store's time zone. Counts are shown as they are, however small.

## Traffic

| Metric              | Definition                                                                                                                 |
| ------------------- | -------------------------------------------------------------------------------------------------------------------------- |
| **Page views**      | `page_view` events.                                                                                                        |
| **Visitors**        | Distinct `visitor_id`s in the period. One browser is one visitor, so the same person on a phone and a laptop counts twice. |
| **Visits**          | Distinct sessions (a new session after 30 minutes without activity).                                                       |
| **Pages per visit** | Page views ÷ visits.                                                                                                       |
| **Device share**    | Visitors per `device_class` ÷ all visitors.                                                                                |
| **Top referrers**   | Visits whose first event came from another site, grouped by `referrer_host`. Direct visits are listed as "Direct".         |

## Pieces

| Metric             | Definition                                                      |
| ------------------ | --------------------------------------------------------------- |
| **Piece views**    | `page_view` events on the piece's page.                         |
| **Piece visitors** | Distinct visitors who viewed the piece's page.                  |
| **Photo opens**    | `photo_view` events for the piece's photos.                     |
| **Asks**           | `ask_clicked` events for the piece.                             |
| **Messages**       | `contact_sent` events about the piece.                          |
| **Sold**           | Whether the piece has a paid order (from `orders`, not events). |

## The interest funnel (per piece and site-wide)

How many visitors who viewed a piece went on to each next step, in the
same visit or a later one within the period:

```
viewed the piece ─► opened another photo ─► clicked "Ask" ─► sent a message ─► bought
```

| Metric           | Definition                                                   |
| ---------------- | ------------------------------------------------------------ |
| **Browse rate**  | Visitors who opened a photo ÷ visitors who viewed the piece. |
| **Ask rate**     | Visitors who clicked Ask ÷ visitors who viewed the piece.    |
| **Message rate** | Visitors who sent a message ÷ visitors who clicked Ask.      |

Rates are shown only when the denominator is at least 30, because a
rate from a handful of visitors is mostly noise.

## Series and filters

| Metric           | Definition                                                                            |
| ---------------- | ------------------------------------------------------------------------------------- |
| **Series views** | Piece views for pieces in the series (by the version of the piece valid at the time). |
| **Filter uses**  | `filter_used` events per filter value.                                                |

## Photo position ("which photo should be the cover?")

| Metric                      | Definition                                                                                                                                           |
| --------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Photo opens by position** | `photo_view` events per `image_position` for a piece.                                                                                                |
| **Open share**              | A position's photo opens ÷ the piece's photo opens.                                                                                                  |
| **Cover candidate**         | The non-cover position with the highest open share, shown only when the piece has at least 30 photo opens and that position's share is at least 40%. |

The cover candidate is a hint, not a verdict: people may open a photo
because it's interesting, not because it should be first.

## Freshness

| Metric           | Definition                                                                |
| ---------------- | ------------------------------------------------------------------------- |
| **Last updated** | `finished_at` of the newest `succeeded` run in `pipeline_runs`.           |
| **Next update**  | The next hour on the hour (the schedule), unless an admin runs it sooner. |
