<script setup lang="ts">
import { Form, Head, InfiniteScroll, Link } from '@inertiajs/vue3';
import {
    show,
    updateGalleryPosition,
} from '@/actions/App/Http/Controllers/ArtPieceController';
import ArtPieceCardText from '@/components/ArtPieceCardText.vue';
import ArtPieceFilterMenus from '@/components/ArtPieceFilterMenus.vue';
import InputError from '@/components/InputError.vue';
import PlaceholderPattern from '@/components/PlaceholderPattern.vue';
import StoreArtPiece from '@/components/StoreArtPiece.vue';
import type { ArtPieceFilterProps, ImageUploadLimits } from '@/types';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { dashboard } from '@/routes';
import { dollars } from '@/lib/format';
import ReorderList from '@/components/ReorderList.vue';
import { rankColours } from '@/lib/galleryRank';
import { Spinner } from '@/components/ui/spinner';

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

defineProps<
    ArtPieceFilterProps & {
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
                /** The card's description, and whether the piece's page says more. */
                description: string;
                has_more_description: boolean;
            }[];
            current_page: number;
            last_page: number;
            prev_page_url: string | null;
            next_page_url: string | null;
        };
        /** Admin only, beside the gallery's menus (ArtPieceFilterProps). */
        draftsOnly: boolean;
        hasDrafts: boolean;
        /** How many pieces are ranked: ranks 1 to this come first. */
        rankedCount: number;
        /** Every piece in gallery order, in reorder mode (?reorder=1); else null. */
        reorderPieces:
            | {
                  id: number;
                  name: string;
                  gallery_position: number | null;
                  photo_url: string | null;
              }[]
            | null;
        imageUploadLimits: ImageUploadLimits;
        /** Existing series, suggested in the add form. */
        seriesNames: string[];
        /** Existing characters, suggested in the add form. */
        characterNames: string[];
        /** The most a description can be (the add form counts down to it). */
        descriptionMax: number;
    }
>();
</script>

<template>
    <Head title="Dashboard" />
    <h1 class="sr-only">Dashboard</h1>

    <!-- Reorder mode swaps the cards for a list to drag (ReorderList). -->
    <div class="flex flex-wrap items-center gap-2">
        <template v-if="reorderPieces === null">
            <StoreArtPiece
                :limits="imageUploadLimits"
                :series-names="seriesNames"
                :character-names="characterNames"
                :description-max="descriptionMax"
            />
            <Button v-if="artPieces.data.length > 1" as-child variant="outline">
                <Link
                    :href="dashboard({ query: { reorder: 1 } })"
                    data-test="reorder-start"
                    >Reorder</Link
                >
            </Button>
            <ArtPieceFilterMenus
                :page="dashboard"
                class="ml-auto"
                :series-filters="seriesFilters"
                :selected-series="selectedSeries"
                :character-filters="characterFilters"
                :selected-character="selectedCharacter"
                :sold-only="soldOnly"
                :has-sold="hasSold"
                :scenes-only="scenesOnly"
                :has-scenes="hasScenes"
                :drafts-only="draftsOnly"
                :has-drafts="hasDrafts"
                :sort="sort"
                :sort-options="sortOptions"
            />
        </template>
        <Button v-else as-child class="m-4">
            <Link :href="dashboard()" data-test="reorder-done">Done</Link>
        </Button>
    </div>

    <div
        class="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4"
    >
        <ReorderList
            v-if="reorderPieces !== null"
            :pieces="reorderPieces"
            :ranked-count="rankedCount"
        />
        <template v-else>
            <p v-if="artPieces.data.length === 0">
                {{
                    $page.url.includes('?')
                        ? 'No pieces match this filter.'
                        : 'No art pieces yet.'
                }}
            </p>

            <InfiniteScroll
                data="artPieces"
                only-next
                preserve-url
                :buffer="800"
                class="grid gap-4"
            >
                <div class="grid auto-rows-min gap-4 md:grid-cols-3">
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
                        >
                            <div class="relative aspect-video overflow-hidden">
                                <img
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
                                    class="absolute top-2 left-2 gap-1.5"
                                    data-test="rank-badge"
                                >
                                    <span
                                        aria-hidden="true"
                                        class="size-2 rounded-full"
                                        :class="
                                            rankColours(
                                                artPiece.gallery_position,
                                            ).dot
                                        "
                                    ></span>
                                    #{{ artPiece.gallery_position }}
                                </Badge>
                            </div>
                            <!-- The public gallery card's text, plus the status. -->
                            <ArtPieceCardText
                                :series="artPiece.series"
                                :characters="artPiece.characters"
                                :description="artPiece.description"
                                :has-more-description="
                                    artPiece.has_more_description
                                "
                                :price-line="dollars(artPiece.price_cents)"
                                :image-count="artPiece.images.length"
                                class="p-3 pb-0"
                            >
                                <template #badge>
                                    <Badge
                                        variant="secondary"
                                        class="shrink-0"
                                        >{{ artPiece.status }}</Badge
                                    >
                                </template>
                            </ArtPieceCardText>
                        </Link>

                        <!--
                            Empty or 0 unranks it; a number moves it there. Then the
                            page goes to the top, where a ranked or unranked
                            piece lands; it stays put on an error, to show it.
                        -->
                        <Form
                            v-bind="updateGalleryPosition.form(artPiece.id)"
                            :options="{ preserveScroll: 'errors' }"
                            class="grid gap-1 p-3"
                            #default="{ errors, processing }"
                        >
                            <div class="flex items-center gap-2">
                                <!-- Each rank its own colour; unranked grey (rankColours). -->
                                <span
                                    aria-hidden="true"
                                    class="size-2.5 shrink-0 rounded-full"
                                    :class="
                                        rankColours(artPiece.gallery_position)
                                            .dot
                                    "
                                    data-test="rank-dot"
                                ></span>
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
                                    min="0"
                                    placeholder="None"
                                    :default-value="
                                        artPiece.gallery_position ?? ''
                                    "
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

                <template #loading>
                    <div class="text-muted-foreground flex justify-center py-6">
                        <Spinner />
                        <span class="sr-only">Loading more pieces</span>
                    </div>
                </template>
            </InfiniteScroll>
        </template>
    </div>
</template>
