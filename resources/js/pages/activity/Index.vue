<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { show } from '@/actions/App/Http/Controllers/ArtPieceController';
import { index } from '@/actions/App/Http/Controllers/AuditEntryController';
import { dateTime } from '@/lib/format';
import Pager from '@/components/Pager.vue';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Activity', href: index() }],
    },
});

type Entry = {
    id: number;
    who: string;
    /** What happened, e.g. "changed the status of". */
    did: string;
    /** What it was done to; null for the admin's own account events. */
    subject: string | null;
    /** The piece's id, to link to it (null for orders). */
    art_piece_id: number | null;
    /** What changed: before and after, as they read on the page. */
    changes: { field: string; before: string | null; after: string | null }[];
    ip_address: string | null;
    at: string;
};

defineProps<{
    entries: {
        data: Entry[];
        current_page: number;
        last_page: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
}>();
</script>

<template>
    <Head title="Activity" />
    <h1 class="sr-only">Activity</h1>

    <!-- The admin audit trail: who changed what, newest first. -->
    <div class="grid gap-4 p-4">
        <p v-if="entries.data.length === 0">No changes recorded yet.</p>

        <ol class="grid gap-3 wrap-anywhere">
            <li
                v-for="entry in entries.data"
                :key="entry.id"
                data-test="audit-entry"
                class="grid gap-1 rounded-xl border p-4"
            >
                <p>
                    <span class="font-medium">{{ entry.who }}</span>
                    {{ entry.did }}
                    <Link
                        v-if="entry.art_piece_id !== null"
                        :href="show(entry.art_piece_id)"
                        class="underline underline-offset-4"
                        >{{ entry.subject }}</Link
                    >
                    <span v-else-if="entry.subject !== null">{{
                        entry.subject
                    }}</span>
                </p>
                <ul
                    v-if="entry.changes.length > 0"
                    class="text-muted-foreground text-sm"
                >
                    <li v-for="change in entry.changes" :key="change.field">
                        <span class="capitalize">{{ change.field }}</span
                        >:
                        <template v-if="change.before !== null">
                            <s>{{ change.before }}</s> →
                        </template>
                        {{ change.after ?? 'none' }}
                    </li>
                </ul>
                <p class="text-muted-foreground text-xs">
                    {{ dateTime(entry.at) }}
                    <template v-if="entry.ip_address">
                        · {{ entry.ip_address }}</template
                    >
                </p>
            </li>
        </ol>

        <Pager :page="entries" />
    </div>
</template>
