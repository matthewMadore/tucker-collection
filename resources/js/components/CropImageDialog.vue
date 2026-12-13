<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { crop } from '@/actions/App/Http/Controllers/ArtPieceImageController';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

const props = defineProps<{
    artPieceId: number;
    image: { id: number; url: string };
}>();

const open = defineModel<boolean>('open', { required: true });

/**
 * Matches CropArtPieceImageRequest::MIN_SIDE, in the photo's own pixels.
 */
const MIN_SIDE = 20;

type Box = { x: number; y: number; width: number; height: number };

const photo = ref<HTMLImageElement | null>(null);
// The box as drawn, in screen pixels relative to the photo's top-left.
const box = ref<Box | null>(null);
let dragStart: { x: number; y: number } | null = null;

const form = useForm<Box>({ x: 0, y: 0, width: 0, height: 0 });

watch(open, (isOpen) => {
    if (isOpen) {
        box.value = null;
        form.clearErrors();
    }
});

function clamp(value: number, min: number, max: number): number {
    return Math.min(Math.max(value, min), max);
}

function pointOnPhoto(event: PointerEvent): { x: number; y: number } {
    const rect = photo.value!.getBoundingClientRect();

    return {
        x: clamp(event.clientX - rect.left, 0, rect.width),
        y: clamp(event.clientY - rect.top, 0, rect.height),
    };
}

function startBox(event: PointerEvent): void {
    if (!photo.value) {
        return;
    }

    (event.currentTarget as HTMLElement).setPointerCapture(event.pointerId);
    dragStart = pointOnPhoto(event);
    box.value = { ...dragStart, width: 0, height: 0 };
}

function resizeBox(event: PointerEvent): void {
    if (!dragStart) {
        return;
    }

    const point = pointOnPhoto(event);
    box.value = {
        x: Math.min(dragStart.x, point.x),
        y: Math.min(dragStart.y, point.y),
        width: Math.abs(point.x - dragStart.x),
        height: Math.abs(point.y - dragStart.y),
    };
}

function endBox(): void {
    dragStart = null;
}

/**
 * The box in the photo's own pixels: the photo is shown scaled down, so
 * screen pixels are multiplied back up before sending.
 */
const photoBox = computed<Box | null>(() => {
    const image = photo.value;

    if (!image || !box.value || image.clientWidth === 0) {
        return null;
    }

    const scaleX = image.naturalWidth / image.clientWidth;
    const scaleY = image.naturalHeight / image.clientHeight;
    const x = Math.round(box.value.x * scaleX);
    const y = Math.round(box.value.y * scaleY);

    return {
        x,
        y,
        width: Math.min(
            Math.round(box.value.width * scaleX),
            image.naturalWidth - x,
        ),
        height: Math.min(
            Math.round(box.value.height * scaleY),
            image.naturalHeight - y,
        ),
    };
});

const canSave = computed(
    () =>
        photoBox.value !== null &&
        photoBox.value.width >= MIN_SIDE &&
        photoBox.value.height >= MIN_SIDE,
);

const serverError = computed(() => {
    const errors = form.errors as Record<string, string | undefined>;

    return errors.crop ?? errors.x ?? errors.y ?? errors.width ?? errors.height;
});

function save(): void {
    if (!photoBox.value) {
        return;
    }

    form.transform(() => photoBox.value!).post(
        crop.url({ artPiece: props.artPieceId, image: props.image.id }),
        {
            preserveScroll: true,
            onSuccess: () => {
                open.value = false;
            },
        },
    );
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-3xl">
            <DialogHeader>
                <DialogTitle>Crop photo</DialogTitle>
                <DialogDescription>
                    Drag across the photo to choose the part to keep.
                </DialogDescription>
            </DialogHeader>

            <div class="flex justify-center">
                <div class="relative inline-block overflow-hidden rounded-md">
                    <img
                        ref="photo"
                        :src="image.url"
                        alt="Photo to crop"
                        draggable="false"
                        class="block max-h-[60vh] max-w-full select-none"
                    />
                    <div
                        class="absolute inset-0 cursor-crosshair touch-none"
                        data-test="crop-area"
                        @pointerdown="startBox"
                        @pointermove="resizeBox"
                        @pointerup="endBox"
                        @pointercancel="endBox"
                    >
                        <div
                            v-if="box && box.width > 0 && box.height > 0"
                            class="pointer-events-none absolute border-2 border-white shadow-[0_0_0_9999px_rgba(0,0,0,0.55)]"
                            :style="{
                                left: `${box.x}px`,
                                top: `${box.y}px`,
                                width: `${box.width}px`,
                                height: `${box.height}px`,
                            }"
                        ></div>
                    </div>
                </div>
            </div>

            <p v-if="photoBox" class="text-muted-foreground text-sm">
                {{ photoBox.width }} × {{ photoBox.height }} pixels
            </p>
            <InputError :message="serverError" />

            <DialogFooter class="gap-2">
                <DialogClose as-child>
                    <Button variant="secondary">Cancel</Button>
                </DialogClose>
                <Button :disabled="!canSave || form.processing" @click="save">
                    {{ form.processing ? 'Cropping…' : 'Crop' }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
