<script setup lang="ts">
/**
 * A text box that lists existing names under it while it has focus (see
 * NameSuggestions) but accepts a new one, for things the admin creates by
 * typing, like a series. Empty means none.
 */
import { ref } from 'vue';
import NameSuggestions from '@/components/NameSuggestions.vue';
import { Input } from '@/components/ui/input';

defineProps<{
    id: string;
    suggestions: string[];
    placeholder?: string;
}>();

const model = defineModel<string>({ required: true });

const focused = ref(false);

const suggestionList = ref<InstanceType<typeof NameSuggestions> | null>(null);

function pick(name: string): void {
    model.value = name;
    focused.value = false;
}

function onKeydown(event: KeyboardEvent): void {
    if (suggestionList.value?.keyDown(event)) {
        return;
    }

    if (event.key === 'Escape' && focused.value) {
        // Close the list, not the dialog around the form.
        event.stopPropagation();
        focused.value = false;
    }
}
</script>

<template>
    <div class="grid gap-1">
        <Input
            :id="id"
            v-model="model"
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
            @blur="focused = false"
        />
        <NameSuggestions
            v-if="focused"
            ref="suggestionList"
            :id="id"
            :names="suggestions"
            :query="model"
            @pick="pick"
        />
    </div>
</template>
