<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { nextTick, ref } from 'vue';
import { show } from '@/actions/App/Http/Controllers/GalleryController';
import ArtPieceImageGallery from '@/components/ArtPieceImageGallery.vue';
import BuyArtPiece from '@/components/BuyArtPiece.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { track } from '@/lib/analytics';
import { contact, home } from '@/routes';

defineProps<{
    artPiece: {
        id: number;
        name: string;
        description: string;
        price_cents: number;
        status: string;
        status_label: string;
        images: {
            id: number;
            url: string;
            thumbnail_url: string;
            original_url: string;
        }[];
    };
    /** Its storyboard, if it's part of one: every public piece, in order. */
    scene: {
        name: string;
        pieces: {
            id: number;
            name: string;
            /** The large copy, for the storyboard's big drawings. */
            cover_image_url: string | null;
            cover_thumbnail_url: string | null;
            is_current: boolean;
        }[];
    } | null;
    stripeKey: string | null;
    holdMinutes: number;
}>();

/**
 * The storyboard opens below the piece: its drawings large, one per row in
 * order, with thumbnails beside them to jump to one.
 */
const storyboardOpen = ref(false);

async function toggleStoryboard(): Promise<void> {
    storyboardOpen.value = !storyboardOpen.value;

    if (storyboardOpen.value) {
        await nextTick();
        document
            .getElementById('storyboard')
            ?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
}

function jumpTo(pieceId: number): void {
    document
        .getElementById(`storyboard-${pieceId}`)
        ?.scrollIntoView({ behavior: 'smooth', block: 'start' });
}
</script>

<template>
    <Head :title="artPiece.name" />

    <div class="grid gap-4 p-4">
        <Link :href="home()" class="text-muted-foreground text-sm">
            ← Back to gallery
        </Link>

        <div class="grid gap-6 lg:grid-cols-[2fr_1fr]">
            <ArtPieceImageGallery
                :name="artPiece.name"
                :images="artPiece.images"
                @select="
                    (image, index) =>
                        track('photo_view', {
                            art_piece_id: artPiece.id,
                            image_id: image.id,
                            image_position: index,
                        })
                "
            />

            <section class="grid content-start gap-3" aria-label="Details">
                <div class="flex items-start justify-between gap-2">
                    <h1 class="text-xl font-semibold">{{ artPiece.name }}</h1>
                    <Badge v-if="artPiece.status !== 'published'">
                        {{ artPiece.status_label }}
                    </Badge>
                </div>
                <p class="text-lg">
                    ${{ (artPiece.price_cents / 100).toFixed(2) }}
                </p>
                <p
                    v-if="artPiece.description"
                    class="text-muted-foreground whitespace-pre-line"
                >
                    {{ artPiece.description }}
                </p>

                <!-- Part of a storyboard: open the whole scene below. -->
                <Button
                    v-if="scene && scene.pieces.length > 1"
                    variant="outline"
                    class="justify-self-start"
                    data-test="view-storyboard"
                    :aria-expanded="storyboardOpen"
                    aria-controls="storyboard"
                    @click="toggleStoryboard"
                >
                    {{
                        storyboardOpen
                            ? 'Hide storyboard'
                            : `View storyboard (${scene.pieces.length})`
                    }}
                </Button>

                <template v-if="artPiece.status === 'published'">
                    <!-- No buying in gallery-only mode. -->
                    <BuyArtPiece
                        v-if="$page.props.shopEnabled"
                        :key="artPiece.id"
                        :art-piece-id="artPiece.id"
                        :price-cents="artPiece.price_cents"
                        :stripe-key="stripeKey"
                        :hold-minutes="holdMinutes"
                    />
                </template>
                <p v-else class="text-muted-foreground text-sm">
                    {{
                        artPiece.status === 'sold'
                            ? 'This piece has been sold.'
                            : 'This piece is reserved by another buyer.'
                    }}
                </p>

                <Link
                    :href="contact({ query: { piece: artPiece.id } })"
                    class="justify-self-start text-sm underline underline-offset-4"
                    data-test="ask-about-piece"
                    @click="track('ask_clicked', { art_piece_id: artPiece.id })"
                >
                    Ask about this piece
                </Link>
            </section>
        </div>

        <!--
            The storyboard: each drawing large, one per row in order, with a
            column of thumbnails to the right that stays in view and jumps to
            a drawing. The drawing this page is about is outlined.
        -->
        <section
            v-if="scene && storyboardOpen"
            id="storyboard"
            :aria-label="`${scene.name} storyboard`"
            class="grid scroll-mt-4 gap-4 border-t pt-6"
            data-test="storyboard"
        >
            <h2 class="text-lg font-semibold">{{ scene.name }}</h2>
            <div
                class="grid grid-cols-[minmax(0,1fr)_4rem] items-start gap-4 sm:grid-cols-[minmax(0,1fr)_6rem] sm:gap-6"
            >
                <ol class="grid gap-6">
                    <li
                        v-for="(piece, index) in scene.pieces"
                        :id="`storyboard-${piece.id}`"
                        :key="piece.id"
                        class="scroll-mt-4"
                    >
                        <figure class="grid gap-2">
                            <img
                                v-if="piece.cover_image_url"
                                :src="piece.cover_image_url"
                                :alt="piece.name"
                                loading="lazy"
                                decoding="async"
                                class="mx-auto max-h-[80vh] w-auto max-w-full rounded-sm shadow-md"
                                :class="{
                                    'ring-4 ring-stone-900': piece.is_current,
                                }"
                            />
                            <div
                                v-else
                                class="aspect-square w-full rounded-sm bg-stone-100"
                            ></div>
                            <figcaption
                                class="flex justify-between gap-2 text-sm text-stone-600"
                            >
                                <span>
                                    {{ index + 1 }} of
                                    {{ scene.pieces.length }}
                                    <template v-if="piece.is_current">
                                        · this piece
                                    </template>
                                </span>
                                <Link
                                    v-if="!piece.is_current"
                                    :href="show(piece.id)"
                                    class="underline underline-offset-4"
                                >
                                    View this drawing
                                </Link>
                            </figcaption>
                        </figure>
                    </li>
                </ol>

                <nav
                    aria-label="Storyboard drawings"
                    class="sticky top-4 grid gap-2"
                >
                    <button
                        v-for="(piece, index) in scene.pieces"
                        :key="piece.id"
                        type="button"
                        class="block overflow-hidden rounded-sm shadow-sm transition hover:shadow-md focus-visible:ring-2 focus-visible:ring-stone-900 focus-visible:outline-none"
                        :class="{ 'ring-2 ring-stone-900': piece.is_current }"
                        @click="jumpTo(piece.id)"
                    >
                        <img
                            v-if="piece.cover_thumbnail_url"
                            :src="piece.cover_thumbnail_url"
                            alt=""
                            loading="lazy"
                            decoding="async"
                            class="aspect-square w-full object-cover"
                        />
                        <span
                            v-else
                            class="block aspect-square w-full bg-stone-100"
                        ></span>
                        <span class="sr-only">
                            Go to drawing {{ index + 1 }}
                        </span>
                    </button>
                </nav>
            </div>
        </section>
    </div>
</template>
