<script setup lang="ts">
import { Head, Link, setLayoutProps, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import {
    destroy,
    show,
    update,
    updateStatus,
} from '@/actions/App/Http/Controllers/ArtPieceController';
import { show as publicShow } from '@/actions/App/Http/Controllers/GalleryController';
import ArtPieceImageEditor from '@/components/ArtPieceImageEditor.vue';
import ArtPieceImageGallery from '@/components/ArtPieceImageGallery.vue';
import InputError from '@/components/InputError.vue';
import SuggestInput from '@/components/SuggestInput.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index as sales } from '@/actions/App/Http/Controllers/SalesController';
import { dashboard } from '@/routes';
import type { ImageUploadLimits } from '@/types';

const props = defineProps<{
    artPiece: {
        id: number;
        name: string;
        description: string;
        /** The series name, or null. */
        series: string | null;
        /** The scene name, or null, and the piece's place in it. */
        scene: string | null;
        scene_position: number | null;
        price_cents: number;
        status: string;
        allowed_statuses: string[];
        has_open_order: boolean;
        can_delete: boolean;
        images: {
            id: number;
            url: string;
            thumbnail_url: string;
            original_url: string;
        }[];
    };
    statuses: {
        value: string;
        label: string;
    }[];
    imageUploadLimits: ImageUploadLimits;
    /** Existing series to suggest; a new name creates a series. */
    seriesNames: string[];
    /** Existing scenes to suggest; a new name creates a scene. */
    sceneNames: string[];
}>();

setLayoutProps({
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: props.artPiece.name, href: show(props.artPiece.id) },
    ],
});

const statusForm = useForm({
    status: props.artPiece.status,
});

const editing = ref(false);

const detailsForm = useForm({
    name: props.artPiece.name,
    price: (props.artPiece.price_cents / 100).toFixed(2),
    description: props.artPiece.description,
    series: props.artPiece.series ?? '',
    scene: props.artPiece.scene ?? '',
    scene_position: props.artPiece.scene_position?.toString() ?? '',
});

function startEditing(): void {
    detailsForm.defaults({
        name: props.artPiece.name,
        price: (props.artPiece.price_cents / 100).toFixed(2),
        description: props.artPiece.description,
        series: props.artPiece.series ?? '',
        scene: props.artPiece.scene ?? '',
        scene_position: props.artPiece.scene_position?.toString() ?? '',
    });
    detailsForm.reset();
    detailsForm.clearErrors();
    editing.value = true;
}

function saveDetails(): void {
    detailsForm.patch(update.url(props.artPiece.id), {
        preserveScroll: true,
        onSuccess: () => {
            editing.value = false;
        },
    });
}

const deleteForm = useForm({});

// The server rejects deleting a piece that was ever ordered with a `delete` error.
const deleteError = (): string | undefined =>
    (deleteForm.errors as Record<string, string | undefined>).delete;

function deletePiece(): void {
    deleteForm.delete(destroy.url(props.artPiece.id));
}

function changeStatus(status: string): void {
    if (status === props.artPiece.status) {
        return;
    }

    statusForm.status = status;
    statusForm.patch(updateStatus.url(props.artPiece.id), {
        preserveScroll: true,
    });
}
</script>

<template>
    <Head :title="artPiece.name" />

    <div class="grid gap-6 p-4 lg:grid-cols-[2fr_1fr]">
        <div class="grid content-start gap-4">
            <ArtPieceImageGallery
                :name="artPiece.name"
                :images="artPiece.images"
            />
            <ArtPieceImageEditor
                :art-piece-id="artPiece.id"
                :images="artPiece.images"
                :limits="imageUploadLimits"
            />
        </div>

        <section class="grid content-start gap-3" aria-label="Details">
            <form
                v-if="editing"
                class="grid gap-4"
                @submit.prevent="saveDetails"
            >
                <div class="grid gap-2">
                    <Label for="name">Name</Label>
                    <Input id="name" type="text" v-model="detailsForm.name" />
                    <InputError :message="detailsForm.errors.name" />
                </div>

                <div class="grid gap-2">
                    <Label for="price">Price</Label>
                    <Input
                        id="price"
                        type="text"
                        inputmode="decimal"
                        placeholder="0.00"
                        v-model="detailsForm.price"
                    />
                    <InputError :message="detailsForm.errors.price" />
                </div>

                <div class="grid gap-2">
                    <Label for="series">Series</Label>
                    <SuggestInput
                        id="series"
                        v-model="detailsForm.series"
                        :suggestions="seriesNames"
                        placeholder="e.g. The Simpsons (or a new one)"
                    />
                    <InputError :message="detailsForm.errors.series" />
                </div>

                <div class="grid grid-cols-[1fr_7rem] gap-2">
                    <div class="grid gap-2">
                        <Label for="scene">Scene</Label>
                        <SuggestInput
                            id="scene"
                            v-model="detailsForm.scene"
                            :suggestions="sceneNames"
                            placeholder="Optional: a storyboard"
                        />
                        <InputError :message="detailsForm.errors.scene" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="scene_position">Order</Label>
                        <Input
                            id="scene_position"
                            v-model="detailsForm.scene_position"
                            type="number"
                            min="1"
                            max="999"
                            placeholder="Last"
                            :disabled="detailsForm.scene.trim() === ''"
                        />
                        <InputError
                            :message="detailsForm.errors.scene_position"
                        />
                    </div>
                </div>

                <div class="grid gap-2">
                    <Label for="description">Description</Label>
                    <textarea
                        id="description"
                        rows="4"
                        class="border-input placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-ring/50 dark:bg-input/30 w-full min-w-0 rounded-md border bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:ring-[3px] md:text-sm"
                        v-model="detailsForm.description"
                    ></textarea>
                    <InputError :message="detailsForm.errors.description" />
                </div>

                <div class="flex gap-2">
                    <Button type="submit" :disabled="detailsForm.processing">
                        {{ detailsForm.processing ? 'Saving…' : 'Save' }}
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        @click="editing = false"
                    >
                        Cancel
                    </Button>
                </div>
            </form>

            <template v-else>
                <h1 class="text-xl font-semibold">{{ artPiece.name }}</h1>
                <p class="text-muted-foreground text-sm">
                    {{ artPiece.series ?? 'No series' }}
                    <template v-if="artPiece.scene">
                        · {{ artPiece.scene }}, #{{ artPiece.scene_position }}
                    </template>
                </p>
                <p class="text-lg">
                    ${{ (artPiece.price_cents / 100).toFixed(2) }}
                </p>
                <p
                    v-if="artPiece.description"
                    class="text-muted-foreground whitespace-pre-line"
                >
                    {{ artPiece.description }}
                </p>
                <div>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="startEditing"
                    >
                        Edit details
                    </Button>
                </div>
            </template>
            <p class="text-muted-foreground text-sm">
                {{ artPiece.images.length }}
                {{ artPiece.images.length === 1 ? 'image' : 'images' }}
            </p>

            <div class="grid gap-2 border-t pt-3">
                <p id="status-label" class="text-sm font-medium">Status</p>
                <div
                    role="group"
                    aria-labelledby="status-label"
                    class="grid grid-cols-2 gap-2"
                >
                    <Button
                        v-for="status in statuses"
                        :key="status.value"
                        type="button"
                        :variant="
                            artPiece.status === status.value
                                ? 'default'
                                : 'outline'
                        "
                        :aria-pressed="artPiece.status === status.value"
                        :disabled="
                            statusForm.processing ||
                            (artPiece.status !== status.value &&
                                !artPiece.allowed_statuses.includes(
                                    status.value,
                                ))
                        "
                        @click="changeStatus(status.value)"
                    >
                        {{ status.label }}
                    </Button>
                </div>
                <p
                    v-if="artPiece.has_open_order"
                    class="text-muted-foreground text-sm"
                >
                    This piece has an open order, so its status changes through
                    <Link :href="sales()" class="underline">Sales</Link>.
                </p>
                <InputError :message="statusForm.errors.status" />
                <p class="text-muted-foreground text-sm">
                    <template v-if="artPiece.status === 'draft'">
                        Drafts are only visible to you. Publish to show it in
                        the public gallery.
                    </template>
                    <template v-else>
                        Visible in the public gallery.
                        <Link
                            :href="publicShow(artPiece.id)"
                            class="text-foreground underline underline-offset-4"
                        >
                            View public page
                        </Link>
                    </template>
                </p>
            </div>

            <div class="grid gap-2 border-t pt-3">
                <Dialog v-if="artPiece.can_delete">
                    <DialogTrigger as-child>
                        <Button
                            type="button"
                            variant="destructive"
                            class="justify-self-start"
                        >
                            Delete piece
                        </Button>
                    </DialogTrigger>
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle
                                >Delete “{{ artPiece.name }}”?</DialogTitle
                            >
                            <DialogDescription>
                                The piece and its photos are removed for good.
                                This can't be undone.
                            </DialogDescription>
                        </DialogHeader>
                        <DialogFooter class="gap-2">
                            <DialogClose as-child>
                                <Button variant="secondary">Cancel</Button>
                            </DialogClose>
                            <Button
                                variant="destructive"
                                :disabled="deleteForm.processing"
                                @click="deletePiece"
                            >
                                Delete
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
                <p v-else class="text-muted-foreground text-sm">
                    This piece has been ordered, so it's kept as a sales record.
                    Change it to Draft to hide it.
                </p>
                <InputError :message="deleteError()" />
            </div>
        </section>
    </div>
</template>
