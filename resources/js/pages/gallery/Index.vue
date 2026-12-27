<script setup lang="ts">
import { Head, InfiniteScroll, Link } from '@inertiajs/vue3';
import { ChevronDown } from '@lucide/vue';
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
    price_cents: number;
    status: string;
    status_label: string;
    cover_image_url: string | null;
    image_count: number;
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
}>();

const filterLabel = computed(() => {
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
        !props.soldOnly,
);
</script>

<template>
    <Head title="Gallery" />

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
        <div class="flex justify-end">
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
                            :href="home()"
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
                            :href="home({ query: { series: filter.value } })"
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
                            :href="home({ query: { character: filter.value } })"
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
                    <DropdownMenuSeparator v-if="hasSold" />
                    <DropdownMenuItem v-if="hasSold" as-child>
                        <Link
                            :href="home({ query: { show: 'sold' } })"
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
                        v-for="piece in artPieces.data"
                        :key="piece.id"
                        :piece="piece"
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
