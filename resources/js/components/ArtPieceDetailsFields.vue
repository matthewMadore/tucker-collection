<script setup lang="ts">
/**
 * A piece's details fields, shared by the add dialog (StoreArtPiece) and
 * the edit form on the admin piece page: name, price, series, "This is a
 * scene", characters and description, each with its error.
 *
 * It fills in the parent's Inertia form (the usual Inertia pattern for a
 * form split across components); the parent submits it.
 */
import InputError from '@/components/InputError.vue';
import NamesInput from '@/components/NamesInput.vue';
import SuggestInput from '@/components/SuggestInput.vue';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { listError } from '@/lib/utils';

defineProps<{
    /** The parent's useForm(); these are the fields this component fills. */
    form: {
        name: string;
        price: string;
        series: string;
        is_scene: boolean;
        characters: string[];
        description: string;
        errors: Partial<Record<string, string>>;
    };
    /** Existing series, suggested while typing. */
    seriesNames: string[];
    /** Existing characters, suggested while typing. */
    characterNames: string[];
    /** The description box's height in lines. */
    descriptionRows: number;
}>();
</script>

<template>
    <div class="grid gap-4">
        <div class="grid gap-2">
            <Label for="name">Name</Label>
            <Input id="name" type="text" v-model="form.name" />
            <InputError :message="form.errors.name" />
        </div>

        <div class="grid gap-2">
            <Label for="price">Price</Label>
            <Input
                id="price"
                type="text"
                inputmode="decimal"
                placeholder="0.00"
                v-model="form.price"
            />
            <InputError :message="form.errors.price" />
        </div>

        <div class="grid gap-2">
            <Label for="series">Series</Label>
            <SuggestInput
                id="series"
                v-model="form.series"
                :suggestions="seriesNames"
                placeholder="e.g. The Simpsons (or a new one)"
            />
            <InputError :message="form.errors.series" />
        </div>

        <!-- The whole row is the tap target (phones). -->
        <Label
            for="is_scene"
            class="flex cursor-pointer items-start gap-3 rounded-md border p-3 font-normal"
        >
            <Checkbox
                id="is_scene"
                v-model="form.is_scene"
                class="mt-0.5"
                data-test="is-scene"
            />
            <span class="grid gap-0.5">
                <span class="font-medium">This is a scene</span>
                <span class="text-muted-foreground text-sm"
                    >Several drawings from one scene, as one listing. Shows a
                    "Scene" label and the Scenes filter.</span
                >
            </span>
        </Label>

        <div class="grid gap-2">
            <Label for="characters">Characters</Label>
            <NamesInput
                id="characters"
                v-model="form.characters"
                :suggestions="characterNames"
                placeholder="e.g. Sideshow Bob, then Enter"
            />
            <InputError :message="listError(form.errors, 'characters')" />
        </div>

        <div class="grid gap-2">
            <Label for="description">Description</Label>
            <Textarea
                id="description"
                v-model="form.description"
                :rows="descriptionRows"
                class="md:text-sm"
            />
            <InputError :message="form.errors.description" />
        </div>
    </div>
</template>
