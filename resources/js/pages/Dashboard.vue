<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import {
    show,
    updateGalleryPosition,
} from '@/actions/App/Http/Controllers/ArtPieceController';
import InputError from '@/components/InputError.vue';
import PlaceholderPattern from '@/components/PlaceholderPattern.vue';
import StoreArtPiece from '@/components/StoreArtPiece.vue';
import type { ImageUploadLimits } from '@/types';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { dashboard } from '@/routes';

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

defineProps<{
    artPieces: {
        data: {
            id: number;
            name: string;
            price_cents: number;
            status: string;
            /** Its place in the gallery (1 shows first), or null. */
            gallery_position: number | null;
            images: string[];
        }[];
        current_page: number;
        last_page: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    imageUploadLimits: ImageUploadLimits;
    /** Existing series, suggested in the add form. */
    seriesNames: string[];
    /** Existing characters, suggested in the add form. */
    characterNames: string[];
}>();
</script>

<template>
    <Head title="Dashboard" />

    <StoreArtPiece
        :limits="imageUploadLimits"
        :series-names="seriesNames"
        :character-names="characterNames"
    />

    <div
        class="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4"
    >
        <p v-if="artPieces.data.length === 0">No art pieces yet.</p>

        <div class="grid auto-rows-min gap-4 md:grid-cols-3">
            <!--
            Pieces in gallery order. The rank form sits outside the link: a
            form can't go inside one.
        -->
            <div
                v-for="artPiece in artPieces.data"
                :key="artPiece.id"
                class="border-sidebar-border/70 dark:border-sidebar-border hover:border-primary overflow-hidden rounded-xl border transition-colors"
                data-test="dashboard-card"
            >
                <Link
                    :href="show(artPiece.id)"
                    class="focus-visible:ring-ring block focus-visible:ring-2 focus-visible:outline-none"
                >
                    <div class="relative aspect-video">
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
                            class="absolute top-2 left-2"
                        >
                            #{{ artPiece.gallery_position }}
                        </Badge>
                    </div>
                    <div class="p-3 pb-0">
                        <div class="flex items-center justify-between gap-2">
                            <p class="font-medium">{{ artPiece.name }}</p>
                            <Badge variant="secondary">{{
                                artPiece.status
                            }}</Badge>
                        </div>
                        <p>${{ (artPiece.price_cents / 100).toFixed(2) }}</p>
                        <p>
                            {{ artPiece.images.length }}
                            {{
                                artPiece.images.length === 1
                                    ? 'image'
                                    : 'images'
                            }}
                        </p>
                    </div>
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

        <div
            v-if="artPieces.last_page > 1"
            class="flex items-center justify-between"
        >
            <Link
                v-if="artPieces.prev_page_url"
                :href="artPieces.prev_page_url"
                preserve-scroll
            >
                Previous
            </Link>
            <span v-else></span>
            <span>
                Page {{ artPieces.current_page }} of {{ artPieces.last_page }}
            </span>
            <Link
                v-if="artPieces.next_page_url"
                :href="artPieces.next_page_url"
                preserve-scroll
            >
                Next
            </Link>
            <span v-else></span>
        </div>
    </div>
</template>
