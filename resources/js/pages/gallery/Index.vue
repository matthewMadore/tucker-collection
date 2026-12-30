<script setup lang="ts">
import { Head, InfiniteScroll } from '@inertiajs/vue3';
import ArtPieceFilterMenus from '@/components/ArtPieceFilterMenus.vue';
import GalleryCard from '@/components/GalleryCard.vue';
import { Spinner } from '@/components/ui/spinner';
import { home } from '@/routes';
import type { ArtPieceFilterProps } from '@/types';

type GalleryPiece = {
    id: number;
    name: string;
    url: string;
    is_scene: boolean;
    cover_srcset: string;
    price_cents: number;
    status: string;
    status_label: string;
    cover_image_url: string | null;
    image_count: number;
    series: string | null;
    description: string;
    has_more_description: boolean;
};

defineProps<
    ArtPieceFilterProps & {
        artPieces: {
            data: GalleryPiece[];
        };
        /** How wide a card shows, for its photo's srcset. */
        cardImageSizes: string;
    }
>();
</script>

<template>
    <Head title="Gallery" />
    <h1 class="sr-only">The Tucker Collection: gallery</h1>

    <!--
        Laid out like the admin dashboard: the Filter button on its own row at
        the top right (above the art, never over it), then the cards using
        the full width.
    -->
    <div class="grid gap-4 p-4 pb-12">
        <ArtPieceFilterMenus
            :page="home"
            is-public
            :series-filters="seriesFilters"
            :selected-series="selectedSeries"
            :character-filters="characterFilters"
            :selected-character="selectedCharacter"
            :sold-only="soldOnly"
            :has-sold="hasSold"
            :scenes-only="scenesOnly"
            :has-scenes="hasScenes"
            :sort="sort"
            :sort-options="sortOptions"
        />

        <div class="grid gap-4">
            <p
                v-if="artPieces.data.length === 0"
                class="justify-self-start text-stone-600"
            >
                No art to show yet. Check back soon.
            </p>

            <!--
            Endless scroll: nearing the bottom loads the next batch and
            appends it. The address bar stays as it is.
        -->
            <InfiniteScroll
                data="artPieces"
                only-next
                preserve-url
                :buffer="800"
                class="grid gap-4"
            >
                <!--
                The dashboard's grid: one card per row on phones, three across
                from tablets up.
            -->
                <div class="grid auto-rows-min gap-4 md:grid-cols-3">
                    <GalleryCard
                        v-for="(piece, position) in artPieces.data"
                        :key="piece.id"
                        :piece="piece"
                        :position="position"
                        :image-sizes="cardImageSizes"
                    />
                </div>

                <template #loading>
                    <div class="flex justify-center py-6 text-stone-500">
                        <Spinner />
                        <span class="sr-only">Loading more art</span>
                    </div>
                </template>
            </InfiniteScroll>
        </div>
    </div>
</template>
