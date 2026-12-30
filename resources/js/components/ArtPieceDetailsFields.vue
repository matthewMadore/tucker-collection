<script setup lang="ts">
/**
 * A piece's details fields, shared by the add dialog (StoreArtPiece) and
 * the edit form on the admin piece page: price, series, "This is a
 * scene", characters, the description (the gallery card's text, with a
 * countdown to its limit) and the extended description (the piece's page
 * only), each with its error.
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
        price: string;
        series: string;
        is_scene: boolean;
        characters: string[];
        description: string;
        extended_description: string;
        errors: Partial<Record<string, string>>;
    };
    /** Existing series, suggested while typing. */
    seriesNames: string[];
    /** Existing characters, suggested while typing. */
    characterNames: string[];
    /** The description box's height in lines. */
    descriptionRows: number;
    /** The most the description can be (ArtPiece::DESCRIPTION_MAX). */
    descriptionMax: number;
}>();
</script>

<template>
    <div class="grid gap-4">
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

        <!--
            The description is the gallery card's text, so it has a limit,
            counted down as she types; the rest goes in the extended
            description, shown only on the piece's own page. The card shows
            "…" when there's more.
        -->
        <div class="grid gap-2">
            <div class="flex items-baseline justify-between gap-2">
                <Label for="description">Description</Label>
                <span
                    id="description-count"
                    class="text-sm tabular-nums"
                    :class="
                        form.description.length > descriptionMax
                            ? 'text-red-600 dark:text-red-500'
                            : 'text-muted-foreground'
                    "
                    data-test="description-count"
                    aria-live="polite"
                >
                    {{ form.description.length }} / {{ descriptionMax }}
                </span>
            </div>
            <Textarea
                id="description"
                v-model="form.description"
                :rows="descriptionRows"
                aria-describedby="description-hint description-count"
                class="md:text-sm"
            />
            <p id="description-hint" class="text-muted-foreground text-sm">
                Shown on the gallery card, up to {{ descriptionMax }}
                characters.
            </p>
            <InputError :message="form.errors.description" />
        </div>

        <div class="grid gap-2">
            <Label for="extended_description">Extended description</Label>
            <Textarea
                id="extended_description"
                v-model="form.extended_description"
                :rows="descriptionRows + 1"
                aria-describedby="extended-description-hint"
                class="md:text-sm"
            />
            <p
                id="extended-description-hint"
                class="text-muted-foreground text-sm"
            >
                Optional. Shown after the description, only on the piece's own
                page; the card shows "…" when there's more.
            </p>
            <InputError :message="form.errors.extended_description" />
        </div>
    </div>
</template>
