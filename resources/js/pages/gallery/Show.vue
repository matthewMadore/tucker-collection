<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import ArtPieceImageGallery from '@/components/ArtPieceImageGallery.vue';
import BuyArtPiece from '@/components/BuyArtPiece.vue';
import { Badge } from '@/components/ui/badge';
import { track } from '@/lib/analytics';
import { contact, home } from '@/routes';
import { dollars } from '@/lib/format';

defineProps<{
    artPiece: {
        id: number;
        name: string;
        description: string;
        price_cents: number;
        status: string;
        status_label: string;
        is_scene: boolean;
        images: {
            id: number;
            url: string;
            /** The little-square copy, for thumbnail strips. */
            small_url: string;
            thumbnail_url: string;
            original_url: string;
        }[];
        /** Who appears in it; each links to the gallery filtered to them. */
        characters: { value: string; label: string }[];
        /** The show; links to the gallery filtered to it. Null for none. */
        series: { value: string; label: string } | null;
    };
    /** ?photo=3 opens on the third photo (index 2). */
    initialPhotoIndex: number;
    holdMinutes: number;
}>();

/**
 * Keep ?photo= in the address bar in step with the photo shown, so a
 * copied link opens on that photo. The cover needs no ?photo.
 */
function rememberPhoto(index: number): void {
    const url = new URL(window.location.href);

    if (index === 0) {
        url.searchParams.delete('photo');
    } else {
        url.searchParams.set('photo', String(index + 1));
    }

    // Inertia keeps its page in history.state, so pass that along.
    window.history.replaceState(window.history.state, '', url);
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
                :initial-index="initialPhotoIndex"
                @select="
                    (image, index) => {
                        rememberPhoto(index);
                        track('photo_view', {
                            art_piece_id: artPiece.id,
                            image_id: image.id,
                            image_position: index,
                        });
                    }
                "
            />

            <section class="grid content-start gap-3" aria-label="Details">
                <!--
                    No visible title: the show and characters say what it is.
                    The name (built from them) stays as the page's heading
                    for screen readers, and as the browser tab's title.
                -->
                <h1 class="sr-only">{{ artPiece.name }}</h1>
                <div
                    v-if="artPiece.is_scene || artPiece.status !== 'published'"
                    class="flex gap-1"
                >
                    <Badge v-if="artPiece.is_scene" variant="secondary"
                        >Scene</Badge
                    >
                    <Badge v-if="artPiece.status !== 'published'">
                        {{ artPiece.status_label }}
                    </Badge>
                </div>
                <p
                    v-if="artPiece.series"
                    class="text-lg"
                    data-test="piece-series"
                >
                    <span class="text-muted-foreground">Show: </span>
                    <Link
                        :href="
                            home({ query: { series: artPiece.series.value } })
                        "
                        class="underline underline-offset-4"
                        >{{ artPiece.series.label }}</Link
                    >
                </p>
                <p
                    v-if="artPiece.characters.length > 0"
                    class="text-base"
                    data-test="piece-characters"
                >
                    <span class="text-muted-foreground">Characters: </span>
                    <template
                        v-for="(character, index) in artPiece.characters"
                        :key="character.value"
                    >
                        <Link
                            :href="
                                home({ query: { character: character.value } })
                            "
                            class="underline underline-offset-4"
                            >{{ character.label }}</Link
                        ><span v-if="index < artPiece.characters.length - 1"
                            >,
                        </span>
                    </template>
                </p>
                <p class="text-lg">
                    {{ dollars(artPiece.price_cents) }}
                </p>
                <p
                    v-if="artPiece.description"
                    class="text-muted-foreground wrap-anywhere whitespace-pre-line"
                >
                    {{ artPiece.description }}
                </p>

                <template v-if="artPiece.status === 'published'">
                    <!-- No buying in gallery-only mode. -->
                    <BuyArtPiece
                        v-if="$page.props.shopEnabled"
                        :key="artPiece.id"
                        :art-piece-id="artPiece.id"
                        :price-cents="artPiece.price_cents"
                        :stripe-key="$page.props.stripeKey"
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
    </div>
</template>
