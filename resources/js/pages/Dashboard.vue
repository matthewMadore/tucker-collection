<script setup lang="ts">
import { Form, Head, Link, router } from '@inertiajs/vue3';
import Sortable from 'sortablejs';
import { onBeforeUnmount, onMounted, useTemplateRef } from 'vue';
import {
    show,
    updateGalleryPosition,
    updateUnrankedPosition,
} from '@/actions/App/Http/Controllers/ArtPieceController';
import ArtPieceCardText from '@/components/ArtPieceCardText.vue';
import InputError from '@/components/InputError.vue';
import PlaceholderPattern from '@/components/PlaceholderPattern.vue';
import StoreArtPiece from '@/components/StoreArtPiece.vue';
import type { ImageUploadLimits } from '@/types';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { dashboard } from '@/routes';
import { dollars } from '@/lib/format';
import { placeAfterDrop } from '@/lib/galleryRank';
import Pager from '@/components/Pager.vue';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Dashboard',
                href: dashboard(),
            },
        ],
    },
});

const props = defineProps<{
    artPieces: {
        data: {
            id: number;
            name: string;
            price_cents: number;
            status: string;
            /** Its place in the gallery (1 shows first), or null. */
            gallery_position: number | null;
            images: string[];
            /** The show (series), or null for none. */
            series: string | null;
            characters: string[];
        }[];
        current_page: number;
        /** The first piece's place in the whole list (1-based), or null when empty. */
        from: number | null;
        last_page: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    /** How many pieces are ranked: ranks 1 to this come first. */
    rankedCount: number;
    imageUploadLimits: ImageUploadLimits;
    /** Existing series, suggested in the add form. */
    seriesNames: string[];
    /** Existing characters, suggested in the add form. */
    characterNames: string[];
}>();

/*
 * Drag a card by its photo to reorder the gallery (SortableJS: mouse and
 * touch). On touch screens a drag starts after a short hold (DRAG_HOLD_MS),
 * so a swipe still scrolls and a tap still opens the piece; with a mouse it
 * starts at once. A click that ends a drag is swallowed (justDragged), so
 * letting go never opens the piece. Where it goes comes from placeAfterDrop (a drag only reorders,
 * never ranks or unranks); the card is put back where it
 * was and the server's new order replaces the page, so the page never
 * shows an order the server didn't save.
 */
const cardGrid = useTemplateRef<HTMLElement>('cardGrid');
let sortable: Sortable | null = null;

const DRAG_HOLD_MS = 250;

let justDragged = false;

/** Stops the link opening on the click that finishes a drag. */
function swallowClickAfterDrag(event: MouseEvent): void {
    if (justDragged) {
        event.preventDefault();
        event.stopPropagation();
    }
}

function onDragEnd(event: Sortable.SortableEvent): void {
    const { item, from, oldIndex, newIndex } = event;

    // Past the click the browser may send when the drag ends.
    window.setTimeout(() => {
        justDragged = false;
    }, 0);

    if (
        oldIndex === undefined ||
        newIndex === undefined ||
        oldIndex === newIndex
    ) {
        return;
    }

    from.removeChild(item);
    from.insertBefore(item, from.children[oldIndex] ?? null);

    const piece = props.artPieces.data[oldIndex];

    if (piece === undefined) {
        return;
    }

    const offset = (props.artPieces.from ?? 1) - 1;
    const result = placeAfterDrop(
        piece.gallery_position,
        offset + oldIndex,
        offset + newIndex,
        props.rankedCount,
    );

    if (result === null) {
        return;
    }

    if ('rank' in result) {
        router.patch(
            updateGalleryPosition.url(piece.id),
            { gallery_position: result.rank },
            { preserveScroll: true },
        );
    } else {
        router.patch(
            updateUnrankedPosition.url(piece.id),
            { unranked_position: result.unrankedPlace },
            { preserveScroll: true },
        );
    }
}

onMounted(() => {
    if (cardGrid.value === null) {
        return;
    }

    sortable = Sortable.create(cardGrid.value, {
        handle: '[data-drag-handle]',
        delay: DRAG_HOLD_MS,
        delayOnTouchOnly: true,
        animation: 150,
        ghostClass: 'opacity-40',
        onStart: () => {
            justDragged = true;
        },
        onEnd: onDragEnd,
    });
});

onBeforeUnmount(() => sortable?.destroy());
</script>

<template>
    <Head title="Dashboard" />
    <h1 class="sr-only">Dashboard</h1>

    <StoreArtPiece
        :limits="imageUploadLimits"
        :series-names="seriesNames"
        :character-names="characterNames"
    />

    <div
        class="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4"
    >
        <p v-if="artPieces.data.length === 0">No art pieces yet.</p>

        <div ref="cardGrid" class="grid auto-rows-min gap-4 md:grid-cols-3">
            <!--
            Pieces in gallery order. The rank form sits outside the link: a
            form can't go inside one.
        -->
            <div
                v-for="artPiece in artPieces.data"
                :key="artPiece.id"
                class="border-sidebar-border/70 dark:border-sidebar-border hover:border-primary flex flex-col overflow-hidden rounded-xl border transition-colors"
                data-test="dashboard-card"
            >
                <Link
                    :href="show(artPiece.id)"
                    class="focus-visible:ring-ring flex flex-1 flex-col focus-visible:ring-2 focus-visible:outline-none"
                    @click.capture="swallowClickAfterDrag"
                >
                    <!--
                        The photo is the drag handle (hold, then move, on a
                        phone). No long-press link menu or image saving on
                        it, so holding starts a drag instead.
                    -->
                    <div
                        data-drag-handle
                        title="Drag to reorder"
                        class="relative aspect-video cursor-grab overflow-hidden select-none [-webkit-touch-callout:none] active:cursor-grabbing"
                    >
                        <img
                            draggable="false"
                            v-if="artPiece.images.length > 0"
                            :src="artPiece.images[0]"
                            :alt="artPiece.name"
                            loading="lazy"
                            decoding="async"
                            class="size-full object-cover"
                        />
                        <PlaceholderPattern v-else />
                        <Badge
                            v-if="artPiece.gallery_position !== null"
                            class="absolute top-2 left-2"
                        >
                            #{{ artPiece.gallery_position }}
                        </Badge>
                    </div>
                    <!-- The public gallery card's text, plus the status. -->
                    <ArtPieceCardText
                        :name="artPiece.name"
                        :series="artPiece.series"
                        :characters="artPiece.characters"
                        :price-line="dollars(artPiece.price_cents)"
                        :image-count="artPiece.images.length"
                        class="p-3 pb-0"
                    >
                        <template #badge>
                            <Badge variant="secondary" class="shrink-0">{{
                                artPiece.status
                            }}</Badge>
                        </template>
                    </ArtPieceCardText>
                </Link>

                <!-- Empty unranks it; a number moves it there. -->
                <Form
                    v-bind="updateGalleryPosition.form(artPiece.id)"
                    :options="{ preserveScroll: true }"
                    class="grid gap-1 p-3"
                    #default="{ errors, processing }"
                >
                    <div class="flex items-center gap-2">
                        <Label
                            :for="`gallery-position-${artPiece.id}`"
                            class="text-muted-foreground text-sm font-normal"
                        >
                            Gallery rank
                        </Label>
                        <Input
                            :id="`gallery-position-${artPiece.id}`"
                            :key="artPiece.gallery_position ?? 'none'"
                            name="gallery_position"
                            type="number"
                            inputmode="numeric"
                            min="1"
                            placeholder="None"
                            :default-value="artPiece.gallery_position ?? ''"
                            class="h-8 w-20"
                        />
                        <Button
                            type="submit"
                            size="sm"
                            variant="outline"
                            :disabled="processing"
                        >
                            Move
                        </Button>
                    </div>
                    <InputError :message="errors.gallery_position" />
                </Form>
            </div>
        </div>

        <Pager :page="artPieces" />
    </div>
</template>
