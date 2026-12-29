<script setup lang="ts">
/**
 * Several names in one box, like a piece's characters: type a name and
 * press Enter (or a comma) to add it; existing names are suggested, and a
 * new one is created on save. Each name shows as a chip with a remove
 * button. While the box has focus, the existing names not yet chosen are
 * listed under it (NameSuggestions); tapping one adds it and keeps the list
 * open for the next. A name left typed in the box is added when the box
 * loses focus, so pressing Save doesn't drop it.
 */
import { X } from '@lucide/vue';
import { computed, ref } from 'vue';
import NameSuggestions from '@/components/NameSuggestions.vue';
import { Input } from '@/components/ui/input';

const props = defineProps<{
    id: string;
    suggestions: string[];
    placeholder?: string;
}>();

const model = defineModel<string[]>({ required: true });

const draft = ref('');

const focused = ref(false);

const suggestionList = ref<InstanceType<typeof NameSuggestions> | null>(null);

/** Suggestions not already chosen (compared ignoring case and spaces). */
const remainingSuggestions = computed(() =>
    props.suggestions.filter((name) => !includes(name)),
);

function normalized(name: string): string {
    return name.trim().toLowerCase().replace(/\s+/g, ' ');
}

function includes(name: string): boolean {
    return model.value.some(
        (chosen) => normalized(chosen) === normalized(name),
    );
}

function addDraft(): void {
    const name = draft.value.replace(/,/g, ' ').trim();
    draft.value = '';

    if (name !== '' && !includes(name)) {
        model.value = [...model.value, name];
    }
}

function pick(name: string): void {
    draft.value = '';

    if (!includes(name)) {
        model.value = [...model.value, name];
    }
}

function onBlur(): void {
    focused.value = false;
    addDraft();
}

function onKeydown(event: KeyboardEvent): void {
    if (suggestionList.value?.keyDown(event)) {
        return;
    }

    if (event.key === 'Escape' && focused.value) {
        // Close the list, not the dialog around the form.
        event.stopPropagation();
        focused.value = false;
    } else if (event.key === 'Enter' || event.key === ',') {
        // Enter would otherwise submit the whole form.
        event.preventDefault();
        addDraft();
    } else if (
        event.key === 'Backspace' &&
        draft.value === '' &&
        model.value.length > 0
    ) {
        model.value = model.value.slice(0, -1);
    }
}

function remove(name: string): void {
    model.value = model.value.filter((chosen) => chosen !== name);
}
</script>

<template>
    <div class="grid gap-2">
        <ul
            v-if="model.length > 0"
            class="flex flex-wrap gap-1.5"
            :aria-label="`Chosen (${model.length})`"
        >
            <li
                v-for="name in model"
                :key="name"
                class="bg-secondary text-secondary-foreground inline-flex items-center gap-1 rounded-full py-0.5 pr-1 pl-2.5 text-sm"
            >
                {{ name }}
                <button
                    type="button"
                    class="hover:bg-background/60 rounded-full p-0.5"
                    :aria-label="`Remove ${name}`"
                    @click="remove(name)"
                >
                    <X class="size-3.5" />
                </button>
            </li>
        </ul>
        <Input
            :id="id"
            v-model="draft"
            type="text"
            autocomplete="off"
            role="combobox"
            :aria-controls="`${id}-suggestions`"
            :aria-expanded="focused"
            :aria-activedescendant="suggestionList?.highlightedId"
            :placeholder="placeholder"
            @focus="focused = true"
            @input="focused = true"
            @keydown="onKeydown"
            @change="addDraft"
            @blur="onBlur"
        />
        <NameSuggestions
            v-if="focused"
            ref="suggestionList"
            :id="id"
            :names="remainingSuggestions"
            :query="draft"
            @pick="pick"
        />
    </div>
</template>
