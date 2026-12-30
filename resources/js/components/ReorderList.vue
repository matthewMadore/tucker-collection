<script setup lang="ts">
/**
 * The dashboard's reorder mode: every piece as a small row, in gallery
 * order, dragged by the dotted handle on the right (SortableJS). The handle drags
 * at once, with no press-and-hold, and the rows hold no links, so iPhone's
 * long-press menus never get in the way; swiping anywhere else scrolls.
 *
 * Each rank has its own colour and unranked rows are grey (rankColours):
 * a dot on a computer, the whole row tinted on a phone, so where the ranked
 * run ends shows at a glance.
 *
 * A drag only reorders, never ranks or unranks (placeAfterDrop). The row
 * moves at once (the same rule, worked out here), then the server's saved
 * order replaces the list, so it always ends up showing what was saved.
 */
import { router } from '@inertiajs/vue3';
import { GripVertical } from '@lucide/vue';
import Sortable from 'sortablejs';
import { onBeforeUnmount, onMounted, ref, useTemplateRef, watch } from 'vue';
import {
    updateGalleryPosition,
    updateUnrankedPosition,
} from '@/actions/App/Http/Controllers/ArtPieceController';
import { placeAfterDrop, rankColours } from '@/lib/galleryRank';

type Row = {
    id: number;
    name: string;
    gallery_position: number | null;
    photo_url: string | null;
};

const props = defineProps<{
    pieces: Row[];
    /** How many pieces are ranked: ranks 1 to this come first. */
    rankedCount: number;
}>();

const rows = ref<Row[]>([...props.pieces]);
const saving = ref(false);

watch(
    () => props.pieces,
    (pieces) => {
        rows.value = [...pieces];
    },
);

/** The list after a move, as the server will save it. */
function moved(from: number, to: number): Row[] {
    const next = [...rows.value];
    const [row] = next.splice(from, 1);

    if (row !== undefined) {
        next.splice(to, 0, row);
    }

    return next.map((each, index) => ({
        ...each,
        gallery_position:
            index < props.rankedCount ? index + 1 : each.gallery_position,
    }));
}

const list = useTemplateRef<HTMLElement>('list');
let sortable: Sortable | null = null;

function onDragEnd(event: Sortable.SortableEvent): void {
    const { item, from, oldIndex, newIndex } = event;

    if (
        oldIndex === undefined ||
        newIndex === undefined ||
        oldIndex === newIndex
    ) {
        return;
    }

    // Vue owns the rows: undo SortableJS's move and let the data move them.
    from.removeChild(item);
    from.insertBefore(item, from.children[oldIndex] ?? null);

    const row = rows.value[oldIndex];
    const result =
        row === undefined
            ? null
            : placeAfterDrop(
                  row.gallery_position,
                  oldIndex,
                  newIndex,
                  props.rankedCount,
              );

    if (row === undefined || result === null) {
        return;
    }

    const to =
        'rank' in result
            ? result.rank - 1
            : props.rankedCount + result.unrankedPlace - 1;
    rows.value = moved(oldIndex, to);

    const visit = {
        preserveScroll: true,
        preserveState: true,
        onStart: () => {
            saving.value = true;
        },
        onFinish: () => {
            saving.value = false;
        },
    };

    if ('rank' in result) {
        router.patch(
            updateGalleryPosition.url(row.id),
            { gallery_position: result.rank },
            visit,
        );
    } else {
        router.patch(
            updateUnrankedPosition.url(row.id),
            { unranked_position: result.unrankedPlace },
            visit,
        );
    }
}

onMounted(() => {
    if (list.value === null) {
        return;
    }

    sortable = Sortable.create(list.value, {
        handle: '[data-drag-handle]',
        animation: 150,
        ghostClass: 'opacity-40',
        onEnd: onDragEnd,
    });
});

onBeforeUnmount(() => sortable?.destroy());
</script>

<template>
    <div class="grid grid-cols-1 gap-2">
        <p class="text-muted-foreground text-sm" aria-live="polite">
            {{
                saving
                    ? 'Saving…'
                    : 'Drag a piece by the dots on its right. Each rank has its own colour; grey pieces are unranked. Each stays in its group.'
            }}
        </p>
        <ul
            ref="list"
            class="divide-y rounded-xl border"
            aria-label="Gallery order"
        >
            <li
                v-for="row in rows"
                :key="row.id"
                class="bg-background flex items-center gap-3 py-2 pl-3 select-none [-webkit-touch-callout:none]"
                :class="rankColours(row.gallery_position).row"
                :data-rank="row.gallery_position ?? 0"
                data-test="reorder-row"
            >
                <img
                    v-if="row.photo_url"
                    :src="row.photo_url"
                    alt=""
                    draggable="false"
                    class="pointer-events-none size-12 shrink-0 rounded object-cover"
                />
                <div v-else class="bg-muted size-12 shrink-0 rounded"></div>
                <div class="min-w-0 flex-1">
                    <p class="truncate font-medium">{{ row.name }}</p>
                    <p
                        class="text-muted-foreground flex items-center gap-1.5 text-sm"
                    >
                        <!-- The dot on a computer; a phone tints the row. -->
                        <span
                            aria-hidden="true"
                            class="hidden size-2.5 shrink-0 rounded-full md:inline-block"
                            :class="rankColours(row.gallery_position).dot"
                            data-test="rank-dot"
                        ></span>
                        {{
                            row.gallery_position === null
                                ? 'Unranked'
                                : `#${row.gallery_position}`
                        }}
                    </p>
                </div>
                <button
                    type="button"
                    data-drag-handle
                    :aria-label="`Drag ${row.name}`"
                    class="text-muted-foreground flex min-h-12 w-14 shrink-0 cursor-grab touch-none items-center justify-center self-stretch active:cursor-grabbing"
                >
                    <GripVertical class="size-6" />
                </button>
            </li>
        </ul>
    </div>
</template>
