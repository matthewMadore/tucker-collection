<script setup lang="ts">
import { Head, InfiniteScroll, Link } from '@inertiajs/vue3';
import { ArrowDownUp, ChevronDown } from '@lucide/vue';
import { computed } from 'vue';
import GalleryCard from '@/components/GalleryCard.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Spinner } from '@/components/ui/spinner';
import { track } from '@/lib/analytics';
import { home } from '@/routes';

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
    characters: string[];
};

const props = defineProps<{
    artPieces: {
        data: GalleryPiece[];
    };
    /** Series with public pieces, alphabetically. */
    seriesFilters: { value: string; label: string }[];
    /** The series shown, or null for all of them. */
    selectedSeries: string | null;
    /** Characters in gallery pieces, alphabetically. */
    characterFilters: { value: string; label: string }[];
    /** The character shown, or null for everyone. */
    selectedCharacter: string | null;
    /** Whether only sold pieces are shown (the main gallery hides them). */
    soldOnly: boolean;
    /** Whether anything has sold, to offer the Sold filter. */
    hasSold: boolean;
    /** Whether only scene pieces are shown. */
    scenesOnly: boolean;
    /** Whether any gallery piece is a scene, to offer the Scenes filter. */
    hasScenes: boolean;
    /** The order: "featured" (the usual) or "most-viewed". */
    sort: string;
    sortOptions: { value: string; label: string }[];
    /** How wide a card shows, for its photo's srcset. */
    cardImageSizes: string;
}>();

/** The sort to keep when changing the filter (none for the usual order). */
const sortQuery = computed(() =>
    props.sort === 'featured' ? {} : { sort: props.sort },
);

/** The filter to keep when changing the sort. */
const filterQuery = computed(() => {
    if (props.soldOnly) {
        return { show: 'sold' };
    }

    if (props.scenesOnly) {
        return { show: 'scenes' };
    }

    if (props.selectedSeries !== null) {
        return { series: props.selectedSeries };
    }

    return props.selectedCharacter !== null
        ? { character: props.selectedCharacter }
        : {};
});

function sortHref(value: string) {
    return home({
        query: {
            ...filterQuery.value,
            ...(value === 'featured' ? {} : { sort: value }),
        },
    });
}

/** On the Sold list the usual order is "most recently sold". */
function sortLabel(option: { value: string; label: string }): string {
    return props.soldOnly && option.value === 'featured'
        ? 'Recently sold'
        : option.label;
}

const currentSortLabel = computed(() => {
    const option = props.sortOptions.find(
        (sortOption) => sortOption.value === props.sort,
    );

    return option ? sortLabel(option) : 'Sort';
});

const filterLabel = computed(() => {
    if (props.scenesOnly) {
        return 'Scenes';
    }

    if (props.soldOnly) {
        return 'Sold';
    }

    return (
        props.seriesFilters.find(
            (filter) => filter.value === props.selectedSeries,
        )?.label ??
        props.characterFilters.find(
            (filter) => filter.value === props.selectedCharacter,
        )?.label ??
        null
    );
});

const showingAll = computed(
    () =>
        props.selectedSeries === null &&
        props.selectedCharacter === null &&
        !props.soldOnly &&
        !props.scenesOnly,
);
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
        <!--
            Filter: one button with a menu (All, each series, each
            character, Sold). The choices are links, so a filtered gallery
            has its own address.
        -->
        <div class="flex flex-wrap justify-end gap-2">
            <!-- Sort: the usual order or most viewed, with any filter. -->
            <DropdownMenu>
                <DropdownMenuTrigger as-child>
                    <Button
                        variant="outline"
                        class="bg-white shadow-sm"
                        data-test="gallery-sort"
                    >
                        <ArrowDownUp class="size-4" />
                        {{ currentSortLabel }}
                        <ChevronDown class="size-4" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" class="always-light min-w-40">
                    <DropdownMenuItem
                        v-for="option in sortOptions"
                        :key="option.value"
                        as-child
                    >
                        <Link
                            :href="sortHref(option.value)"
                            class="w-full cursor-pointer"
                            :aria-current="
                                sort === option.value ? 'page' : undefined
                            "
                            :class="{ 'font-semibold': sort === option.value }"
                        >
                            {{ sortLabel(option) }}
                        </Link>
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>

            <DropdownMenu>
                <DropdownMenuTrigger as-child>
                    <Button
                        variant="outline"
                        class="bg-white shadow-sm"
                        data-test="series-filter"
                    >
                        {{ filterLabel ?? 'Filter' }}
                        <ChevronDown class="size-4" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent
                    align="end"
                    class="always-light max-h-[70vh] min-w-48 overflow-y-auto"
                >
                    <DropdownMenuItem as-child>
                        <Link
                            :href="home({ query: sortQuery })"
                            class="w-full cursor-pointer"
                            @click="track('filter_used', { filter: 'all' })"
                            :aria-current="showingAll ? 'page' : undefined"
                            :class="{ 'font-semibold': showingAll }"
                        >
                            All
                        </Link>
                    </DropdownMenuItem>
                    <template v-if="seriesFilters.length > 0">
                        <DropdownMenuSeparator />
                        <DropdownMenuLabel
                            class="text-muted-foreground text-xs font-normal"
                        >
                            Series
                        </DropdownMenuLabel>
                    </template>
                    <DropdownMenuItem
                        v-for="filter in seriesFilters"
                        :key="filter.value"
                        as-child
                    >
                        <Link
                            :href="
                                home({
                                    query: {
                                        series: filter.value,
                                        ...sortQuery,
                                    },
                                })
                            "
                            class="w-full cursor-pointer"
                            @click="
                                track('filter_used', { filter: filter.value })
                            "
                            :aria-current="
                                selectedSeries === filter.value
                                    ? 'page'
                                    : undefined
                            "
                            :class="{
                                'font-semibold':
                                    selectedSeries === filter.value,
                            }"
                        >
                            {{ filter.label }}
                        </Link>
                    </DropdownMenuItem>
                    <template v-if="characterFilters.length > 0">
                        <DropdownMenuSeparator />
                        <DropdownMenuLabel
                            class="text-muted-foreground text-xs font-normal"
                        >
                            Characters
                        </DropdownMenuLabel>
                    </template>
                    <DropdownMenuItem
                        v-for="filter in characterFilters"
                        :key="`character-${filter.value}`"
                        as-child
                    >
                        <Link
                            :href="
                                home({
                                    query: {
                                        character: filter.value,
                                        ...sortQuery,
                                    },
                                })
                            "
                            class="w-full cursor-pointer"
                            data-test="character-filter-item"
                            @click="
                                track('filter_used', {
                                    filter: `character:${filter.value}`,
                                })
                            "
                            :aria-current="
                                selectedCharacter === filter.value
                                    ? 'page'
                                    : undefined
                            "
                            :class="{
                                'font-semibold':
                                    selectedCharacter === filter.value,
                            }"
                        >
                            {{ filter.label }}
                        </Link>
                    </DropdownMenuItem>
                    <DropdownMenuSeparator v-if="hasScenes || hasSold" />
                    <DropdownMenuItem v-if="hasScenes" as-child>
                        <Link
                            :href="
                                home({
                                    query: { show: 'scenes', ...sortQuery },
                                })
                            "
                            class="w-full cursor-pointer"
                            @click="track('filter_used', { filter: 'scenes' })"
                            :aria-current="scenesOnly ? 'page' : undefined"
                            :class="{ 'font-semibold': scenesOnly }"
                        >
                            Scenes
                        </Link>
                    </DropdownMenuItem>
                    <DropdownMenuItem v-if="hasSold" as-child>
                        <Link
                            :href="
                                home({ query: { show: 'sold', ...sortQuery } })
                            "
                            class="w-full cursor-pointer"
                            @click="track('filter_used', { filter: 'sold' })"
                            :aria-current="soldOnly ? 'page' : undefined"
                            :class="{ 'font-semibold': soldOnly }"
                        >
                            Sold
                        </Link>
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>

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
