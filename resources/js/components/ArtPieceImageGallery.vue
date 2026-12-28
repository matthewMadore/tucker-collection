<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import PlaceholderPattern from '@/components/PlaceholderPattern.vue';

const props = defineProps<{
    name: string;
    images: {
        id: number;
        /** The large copy, for showing the photo big. */
        url: string;
        /** The little-square copy, for thumbnail strips. */
        small_url: string;
        thumbnail_url: string;
        /** The photo as uploaded, full size. */
        original_url: string;
    }[];
    /** Which photo to show first (0 is the cover). */
    initialIndex?: number;
}>();

const emit = defineEmits<{
    /** A visitor chose a photo (for analytics on the public page). */
    select: [image: { id: number }, index: number];
}>();

const imageIndex = ref(props.initialIndex ?? 0);

function selectImage(index: number) {
    const image = props.images[index];

    if (!image) {
        return;
    }

    imageIndex.value = index;
    emit('select', image, index);
}

const selectedImage = computed(() => props.images[imageIndex.value]);

// After a photo is removed, don't point past the end of the list.
watch(
    () => props.images.length,
    (count) => {
        if (imageIndex.value >= count) {
            imageIndex.value = Math.max(count - 1, 0);
        }
    },
);
</script>

<template>
    <section class="grid content-start gap-3" aria-label="Images">
        <a
            v-if="selectedImage"
            :href="selectedImage.original_url"
            target="_blank"
            rel="noopener"
            class="bg-muted block overflow-hidden rounded-xl border"
            title="Open full size in a new tab"
        >
            <img
                :src="selectedImage.url"
                :alt="`${name}, image ${imageIndex + 1} of ${images.length}`"
                decoding="async"
                class="max-h-[70vh] w-full object-contain"
            />
        </a>
        <div
            v-else
            class="relative aspect-video overflow-hidden rounded-xl border"
        >
            <PlaceholderPattern />
        </div>

        <ul v-if="images.length > 1" class="flex flex-wrap gap-2">
            <li v-for="(image, index) in images" :key="image.id">
                <button
                    type="button"
                    class="block size-16 overflow-hidden rounded-md border-2 sm:size-20"
                    :class="
                        imageIndex === index
                            ? 'border-primary'
                            : 'border-transparent opacity-70 hover:opacity-100'
                    "
                    :aria-current="imageIndex === index"
                    @click="selectImage(index)"
                >
                    <img
                        :src="image.small_url"
                        :alt="`Show image ${index + 1}`"
                        loading="lazy"
                        decoding="async"
                        class="size-full object-cover"
                    />
                </button>
            </li>
        </ul>
    </section>
</template>
