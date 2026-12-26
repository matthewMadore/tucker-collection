<script setup lang="ts">
import { Head, Link, router, usePoll } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import { show } from '@/actions/App/Http/Controllers/GalleryController';
import { refresh } from '@/actions/App/Http/Controllers/StatsController';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';

/**
 * The snapshot the analytics pipeline published (its contract is in
 * analytics/docs/data-model.md). Rates are null until enough visitors are
 * behind them to mean something.
 */
type Stats = {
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

const props = defineProps<{
    stats: Stats | null;
    lastUpdatedAt: string | null;
    nextUpdateAt: string;
    activeRun: { status: 'requested' | 'running'; requested_at: string } | null;
    canRefresh: boolean;
    lastFailure: {
        finished_at: string | null;
        failed_check: string | null;
    } | null;
}>();

const funnelLabels: Record<string, string> = {
    viewed_piece: 'Viewed a piece',
    opened_photo: 'Opened another photo',
    clicked_ask: 'Clicked "Ask about this piece"',
    sent_message: 'Sent a message',
};

const deviceLabels: Record<string, string> = {
    mobile: 'Phone',
    tablet: 'Tablet',
    desktop: 'Computer',
};

const number = (value: number): string => value.toLocaleString();
const percent = (value: number | null): string =>
    value === null ? '–' : `${Math.round(value * 100)}%`;
const dateTime = (iso: string): string =>
    new Date(iso).toLocaleString(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short',
    });
const day = (iso: string): string =>
    new Date(`${iso}T12:00:00`).toLocaleDateString(undefined, {
        month: 'short',
        day: 'numeric',
    });

const busiestDay = computed(() =>
    Math.max(1, ...(props.stats?.daily.map((d) => d.page_views) ?? [1])),
);
const funnelTop = computed(() =>
    Math.max(1, props.stats?.funnel[0]?.visitors ?? 1),
);

/**
 * While a run is waiting or running, check every few seconds, so the page
 * shows the new numbers as soon as they're published.
 */
const { start, stop } = usePoll(
    4000,
    { only: ['stats', 'lastUpdatedAt', 'activeRun', 'lastFailure'] },
    { autoStart: false },
);

watch(
    () => props.activeRun,
    (run) => (run ? start() : stop()),
    { immediate: true },
);

function requestRefresh(): void {
    router.post(refresh.url(), {}, { preserveScroll: true });
}
</script>

<template>
    <Head title="Stats" />

    <article class="mx-auto grid max-w-5xl gap-8 p-4 pb-12">
        <header class="grid gap-3">
            <h1 class="text-3xl font-semibold">Stats</h1>
            <p class="text-muted-foreground">
                What visitors look at and click on this site, counted
                anonymously.
                <template v-if="stats">
                    Totals cover the last {{ stats.period_days }} days.
                </template>
            </p>
            <p class="text-sm" data-test="last-updated">
                <span v-if="lastUpdatedAt">
                    Last updated {{ dateTime(lastUpdatedAt) }}.
                </span>
                <span v-else>Not updated yet.</span>
                Next update {{ dateTime(nextUpdateAt) }}.
            </p>

            <div v-if="canRefresh" class="flex flex-wrap items-center gap-3">
                <Dialog>
                    <DialogTrigger as-child>
                        <Button
                            variant="outline"
                            :disabled="activeRun !== null"
                            data-test="update-analytics"
                        >
                            Update analytics now
                        </Button>
                    </DialogTrigger>
                    <DialogContent class="always-light">
                        <DialogHeader>
                            <DialogTitle>Update the analytics now?</DialogTitle>
                            <DialogDescription>
                                This recalculates every number on this page and
                                takes about a minute. Visitors keep seeing the
                                current numbers until it finishes. It also runs
                                by itself every hour.
                            </DialogDescription>
                        </DialogHeader>
                        <DialogFooter class="gap-2">
                            <DialogClose as-child>
                                <Button variant="secondary">Cancel</Button>
                            </DialogClose>
                            <DialogClose as-child>
                                <Button
                                    data-test="confirm-update"
                                    @click="requestRefresh"
                                >
                                    Update now
                                </Button>
                            </DialogClose>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
                <p
                    v-if="activeRun"
                    role="status"
                    class="text-muted-foreground text-sm"
                    data-test="run-status"
                >
                    {{
                        activeRun.status === 'running'
                            ? 'Updating…'
                            : 'Update requested. It usually starts within a few seconds.'
                    }}
                </p>
                <p
                    v-else-if="lastFailure"
                    class="text-sm text-amber-700"
                    data-test="last-failure"
                >
                    The last update didn't finish (failed check:
                    {{ lastFailure.failed_check ?? 'error' }}), so these are the
                    numbers from before it.
                </p>
            </div>
        </header>

        <p v-if="!stats" class="text-muted-foreground" data-test="no-stats">
            No stats yet. They appear after the first update.
        </p>

        <template v-else>
            <section
                class="grid grid-cols-2 gap-3 md:grid-cols-4"
                aria-label="Totals"
            >
                <div
                    v-for="tile in [
                        {
                            label: 'Visitors',
                            value: number(stats.totals.visitors),
                        },
                        { label: 'Visits', value: number(stats.totals.visits) },
                        {
                            label: 'Page views',
                            value: number(stats.totals.page_views),
                        },
                        {
                            label: 'Pages per visit',
                            value:
                                stats.totals.pages_per_visit === null
                                    ? '–'
                                    : stats.totals.pages_per_visit.toFixed(1),
                        },
                    ]"
                    :key="tile.label"
                    class="rounded-xl border bg-white p-4"
                >
                    <p class="text-muted-foreground text-sm">
                        {{ tile.label }}
                    </p>
                    <p class="text-2xl font-semibold">{{ tile.value }}</p>
                </div>
            </section>

            <section class="grid gap-3" aria-labelledby="daily-heading">
                <h2 id="daily-heading" class="text-xl font-semibold">
                    Page views per day
                </h2>
                <div
                    class="flex h-40 items-end gap-0.5 rounded-xl border bg-white p-3"
                    role="img"
                    :aria-label="`Page views per day for the last ${stats.period_days} days`"
                >
                    <div
                        v-for="d in stats.daily"
                        :key="d.date"
                        class="flex-1 rounded-t bg-stone-700"
                        :style="{
                            height: `${(d.page_views / busiestDay) * 100}%`,
                            minHeight: d.page_views ? '2px' : '0',
                        }"
                        :title="`${day(d.date)}: ${d.page_views} page views, ${d.visitors} visitors`"
                    ></div>
                </div>
                <p
                    v-if="stats.daily.length"
                    class="text-muted-foreground flex justify-between text-xs"
                >
                    <span>{{ day(stats.daily[0].date) }}</span>
                    <span>{{
                        day(stats.daily[stats.daily.length - 1].date)
                    }}</span>
                </p>
            </section>

            <section class="grid gap-3" aria-labelledby="funnel-heading">
                <h2 id="funnel-heading" class="text-xl font-semibold">
                    From looking to asking
                </h2>
                <ol class="grid gap-2">
                    <li
                        v-for="step in stats.funnel"
                        :key="step.step"
                        class="grid grid-cols-[minmax(0,14rem)_1fr_auto] items-center gap-3 text-sm"
                    >
                        <span>{{ funnelLabels[step.step] ?? step.step }}</span>
                        <span class="h-3 rounded bg-stone-100">
                            <span
                                class="block h-3 rounded bg-stone-700"
                                :style="{
                                    width: `${(step.visitors / funnelTop) * 100}%`,
                                }"
                            ></span>
                        </span>
                        <span class="tabular-nums">
                            {{ number(step.visitors) }} visitors
                        </span>
                    </li>
                </ol>
                <p class="text-muted-foreground text-sm">
                    Orders in the same period: {{ number(stats.orders) }}.
                </p>
            </section>

            <section class="grid gap-3" aria-labelledby="pieces-heading">
                <h2 id="pieces-heading" class="text-xl font-semibold">
                    Most viewed pieces
                </h2>
                <div class="overflow-x-auto rounded-xl border bg-white">
                    <table
                        class="w-full text-left text-sm"
                        data-test="pieces-table"
                    >
                        <thead class="text-muted-foreground border-b">
                            <tr>
                                <th class="p-3 font-medium">Piece</th>
                                <th class="p-3 text-right font-medium">
                                    Views
                                </th>
                                <th class="p-3 text-right font-medium">
                                    Visitors
                                </th>
                                <th class="p-3 text-right font-medium">
                                    Photo opens
                                </th>
                                <th class="p-3 text-right font-medium">Asks</th>
                                <th class="p-3 text-right font-medium">
                                    Messages
                                </th>
                                <th
                                    class="p-3 text-right font-medium"
                                    title="Visitors who clicked Ask, out of visitors who viewed the piece (shown from 30 visitors)"
                                >
                                    Ask rate
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-if="!stats.pieces.length">
                                <td
                                    colspan="7"
                                    class="text-muted-foreground p-3"
                                >
                                    No piece views yet.
                                </td>
                            </tr>
                            <tr
                                v-for="piece in stats.pieces"
                                :key="piece.piece_id"
                                class="border-b last:border-0"
                            >
                                <td class="p-3">
                                    <Link
                                        :href="show(piece.piece_id)"
                                        class="underline underline-offset-4"
                                        >{{ piece.name }}</Link
                                    >
                                    <span
                                        v-if="piece.sold"
                                        class="text-muted-foreground"
                                    >
                                        · Sold</span
                                    >
                                </td>
                                <td class="p-3 text-right tabular-nums">
                                    {{ number(piece.views) }}
                                </td>
                                <td class="p-3 text-right tabular-nums">
                                    {{ number(piece.visitors) }}
                                </td>
                                <td class="p-3 text-right tabular-nums">
                                    {{ number(piece.photo_opens) }}
                                </td>
                                <td class="p-3 text-right tabular-nums">
                                    {{ number(piece.asks) }}
                                </td>
                                <td class="p-3 text-right tabular-nums">
                                    {{ number(piece.messages) }}
                                </td>
                                <td class="p-3 text-right tabular-nums">
                                    {{ percent(piece.ask_rate) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <div class="grid gap-8 md:grid-cols-2">
                <section
                    class="grid content-start gap-3"
                    aria-labelledby="series-heading"
                >
                    <h2 id="series-heading" class="text-xl font-semibold">
                        Series
                    </h2>
                    <ul class="grid gap-1 text-sm">
                        <li
                            v-if="!stats.series.length"
                            class="text-muted-foreground"
                        >
                            No views yet.
                        </li>
                        <li
                            v-for="series in stats.series"
                            :key="series.name"
                            class="flex justify-between gap-2"
                        >
                            <span>{{ series.name }}</span>
                            <span class="tabular-nums">
                                {{ number(series.views) }} views ·
                                {{ number(series.visitors) }} visitors
                            </span>
                        </li>
                    </ul>
                </section>

                <section
                    class="grid content-start gap-3"
                    aria-labelledby="filters-heading"
                >
                    <h2 id="filters-heading" class="text-xl font-semibold">
                        What visitors filter for
                    </h2>
                    <ul class="grid gap-1 text-sm">
                        <li
                            v-if="!stats.filters.length"
                            class="text-muted-foreground"
                        >
                            No filters used yet.
                        </li>
                        <li
                            v-for="filter in stats.filters"
                            :key="filter.label"
                            class="flex justify-between gap-2"
                        >
                            <span>{{ filter.label }}</span>
                            <span class="tabular-nums"
                                >{{ number(filter.uses) }} times</span
                            >
                        </li>
                    </ul>
                </section>

                <section
                    class="grid content-start gap-3"
                    aria-labelledby="referrers-heading"
                >
                    <h2 id="referrers-heading" class="text-xl font-semibold">
                        Where visitors come from
                    </h2>
                    <ul class="grid gap-1 text-sm">
                        <li
                            v-if="!stats.referrers.length"
                            class="text-muted-foreground"
                        >
                            No visits yet.
                        </li>
                        <li
                            v-for="referrer in stats.referrers"
                            :key="referrer.source"
                            class="flex justify-between gap-2"
                        >
                            <span>{{ referrer.source }}</span>
                            <span class="tabular-nums"
                                >{{ number(referrer.visits) }} visits</span
                            >
                        </li>
                    </ul>
                </section>

                <section
                    class="grid content-start gap-3"
                    aria-labelledby="devices-heading"
                >
                    <h2 id="devices-heading" class="text-xl font-semibold">
                        Devices
                    </h2>
                    <ul class="grid gap-1 text-sm">
                        <li
                            v-if="!stats.devices.length"
                            class="text-muted-foreground"
                        >
                            No visitors yet.
                        </li>
                        <li
                            v-for="device in stats.devices"
                            :key="device.device"
                            class="flex justify-between gap-2"
                        >
                            <span>{{
                                deviceLabels[device.device] ?? device.device
                            }}</span>
                            <span class="tabular-nums">
                                {{ percent(device.share) }} ({{
                                    number(device.visitors)
                                }})
                            </span>
                        </li>
                    </ul>
                </section>
            </div>

            <section class="grid gap-3" aria-labelledby="cover-heading">
                <h2 id="cover-heading" class="text-xl font-semibold">
                    Photos people open most
                </h2>
                <p class="text-muted-foreground text-sm">
                    When visitors open one of a piece's other photos much more
                    than the rest, it might make a better first photo. Shown
                    once a piece has 30 photo opens.
                </p>
                <ul class="grid gap-1 text-sm">
                    <li
                        v-if="!stats.cover_candidates.length"
                        class="text-muted-foreground"
                    >
                        Nothing to suggest yet.
                    </li>
                    <li
                        v-for="candidate in stats.cover_candidates"
                        :key="candidate.piece_id"
                    >
                        <Link
                            :href="show(candidate.piece_id)"
                            class="underline underline-offset-4"
                            >{{ candidate.name }}</Link
                        >: photo {{ candidate.position + 1 }} gets
                        {{ percent(candidate.share) }} of
                        {{ number(candidate.photo_opens) }} photo opens.
                    </li>
                </ul>
            </section>
        </template>
    </article>
</template>
