<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import {
    destroy,
    replace,
    rotate,
    store,
} from '@/actions/App/Http/Controllers/ArtPieceImageController';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import type { ImageUploadLimits } from '@/types';

type Image = {
    id: number;
    url: string;
    small_url: string;
    thumbnail_url: string;
};

const props = defineProps<{
    artPieceId: number;
    images: Image[];
    limits: ImageUploadLimits;
}>();

const room = computed(() => props.limits.max_images - props.images.length);
const accept = computed(() =>
    props.limits.accepted_extensions.map((ext) => `.${ext}`).join(','),
);

const addInput = ref<HTMLInputElement | null>(null);
const addForm = useForm<{ images: File[] }>({ images: [] });

function addPhotos(event: Event): void {
    const input = event.target as HTMLInputElement;
    addForm.images = Array.from(input.files ?? []);

    if (addForm.images.length === 0) {
        return;
    }

    addForm.post(store.url(props.artPieceId), {
        preserveScroll: true,
        onFinish: () => {
            input.value = '';
        },
    });
}

/**
 * Laravel keys per-file errors as "images.0", "images.1", ...
 */
const addError = computed(() => {
    const errors = addForm.errors as Record<string, string | undefined>;

    return (
        errors.images ??
        Object.entries(errors).find(([key]) => key.startsWith('images.'))?.[1]
    );
});

const replaceInput = ref<HTMLInputElement | null>(null);
const replacing = ref<Image | null>(null);
const replaceForm = useForm<{ image: File | null }>({ image: null });

function chooseReplacement(image: Image): void {
    replacing.value = image;
    replaceForm.clearErrors();
    replaceInput.value?.click();
}

function replacePhoto(event: Event): void {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];

    if (!file || !replacing.value) {
        return;
    }

    replaceForm.image = file;
    replaceForm.post(
        replace.url({ artPiece: props.artPieceId, image: replacing.value.id }),
        {
            preserveScroll: true,
            onFinish: () => {
                input.value = '';
            },
        },
    );
}

// The photo being rotated, so only its buttons show as busy.
const rotatingId = ref<number | null>(null);

/**
 * A quarter turn: 90 is clockwise (right), -90 counterclockwise (left).
 */
function rotatePhoto(image: Image, degrees: 90 | -90): void {
    rotatingId.value = image.id;
    router.post(
        rotate.url({ artPiece: props.artPieceId, image: image.id }),
        { degrees },
        {
            preserveScroll: true,
            onFinish: () => {
                rotatingId.value = null;
            },
        },
    );
}

function removePhoto(image: Image, position: number): void {
    if (!window.confirm(`Remove photo ${position}? This can't be undone.`)) {
        return;
    }

    router.delete(
        destroy.url({ artPiece: props.artPieceId, image: image.id }),
        { preserveScroll: true },
    );
}
</script>

<template>
    <section class="grid gap-3 border-t pt-3" aria-labelledby="photos-heading">
        <div class="flex items-center justify-between gap-2">
            <h2 id="photos-heading" class="text-sm font-medium">
                Photos ({{ images.length }} of {{ limits.max_images }})
            </h2>
            <Button
                type="button"
                variant="outline"
                size="sm"
                :disabled="room <= 0 || addForm.processing"
                @click="addInput?.click()"
            >
                {{ addForm.processing ? 'Adding…' : 'Add photos' }}
            </Button>
            <input
                ref="addInput"
                type="file"
                multiple
                class="hidden"
                :accept="accept"
                data-test="add-photos-input"
                @change="addPhotos"
            />
        </div>
        <InputError :message="addError" />

        <ul v-if="images.length" class="grid gap-3 sm:grid-cols-2">
            <li
                v-for="(image, index) in images"
                :key="image.id"
                class="flex gap-3 rounded-md border p-2"
            >
                <img
                    :src="image.small_url"
                    :alt="`Photo ${index + 1}`"
                    loading="lazy"
                    decoding="async"
                    class="size-20 shrink-0 rounded object-cover"
                />
                <div class="grid content-start gap-1">
                    <p class="text-muted-foreground text-xs">
                        Photo {{ index + 1 }}{{ index === 0 ? ' · cover' : '' }}
                    </p>
                    <div class="flex flex-wrap gap-1">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            :disabled="rotatingId !== null"
                            :aria-label="`Rotate photo ${index + 1} left`"
                            @click="rotatePhoto(image, -90)"
                        >
                            ↺ Left
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            :disabled="rotatingId !== null"
                            :aria-label="`Rotate photo ${index + 1} right`"
                            @click="rotatePhoto(image, 90)"
                        >
                            Right ↻
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            :disabled="replaceForm.processing"
                            @click="chooseReplacement(image)"
                        >
                            Replace
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            @click="removePhoto(image, index + 1)"
                        >
                            Remove
                        </Button>
                    </div>
                </div>
            </li>
        </ul>
        <p v-else class="text-muted-foreground text-sm">No photos yet.</p>

        <input
            ref="replaceInput"
            type="file"
            class="hidden"
            :accept="accept"
            data-test="replace-photo-input"
            @change="replacePhoto"
        />
        <InputError :message="replaceForm.errors.image" />
    </section>
</template>
