<script setup lang="ts">
/**
 * The existing names (series, characters) as a tappable list under a text
 * box, narrowed by what's typed. Shown in the page rather than floating, so
 * a phone keyboard or the dialog's edge can't hide it. Tapping a name keeps
 * the box focused (pointerdown is cancelled), so picking doesn't count as
 * leaving the box. From the keyboard, the box keeps focus too: ↓ and ↑ move
 * through the names, Enter picks the highlighted one (keyDown, called by
 * the box).
 */
import { computed, ref, watch } from 'vue';

/** At most this many rows; typing narrows the rest. */
const MAX_SHOWN = 6;

const props = defineProps<{
    id: string;
    names: string[];
    query: string;
}>();

const emit = defineEmits<{
    pick: [name: string];
}>();

/** "The  Simpsons " and "the simpsons" are the same name. */
function normalized(name: string): string {
    return name.trim().toLowerCase().replace(/\s+/g, ' ');
}

const matches = computed(() => {
    const typed = normalized(props.query);

    return props.names
        .filter((name) => normalized(name).includes(typed))
        .filter((name) => normalized(name) !== typed)
        .slice(0, MAX_SHOWN);
});

/** The row ↓/↑ highlighted; -1 is none. */
const highlighted = ref(-1);

watch(matches, () => {
    highlighted.value = -1;
});

function optionId(index: number): string {
    return `${props.id}-suggestion-${index}`;
}

/** For the box's aria-activedescendant. */
const highlightedId = computed(() =>
    highlighted.value >= 0 ? optionId(highlighted.value) : undefined,
);

/**
 * Handles ↓, ↑ and Enter (on a highlighted name) for the box; true when the
 * key was used, so the box can skip its own handling.
 */
function keyDown(event: KeyboardEvent): boolean {
    const count = matches.value.length;

    if (count === 0) {
        return false;
    }

    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        const step = event.key === 'ArrowDown' ? 1 : -1;
        highlighted.value = (highlighted.value + step + count) % count;

        return true;
    }

    const name = matches.value[highlighted.value];

    if (event.key === 'Enter' && name !== undefined) {
        event.preventDefault();
        emit('pick', name);

        return true;
    }

    return false;
}

defineExpose({ keyDown, highlightedId });
</script>

<template>
    <ul
        v-if="matches.length > 0"
        :id="`${id}-suggestions`"
        role="listbox"
        :aria-label="`Existing ${id}`"
        class="bg-popover text-popover-foreground divide-y overflow-hidden rounded-md border shadow-sm"
    >
        <li v-for="(name, index) in matches" :key="name" role="none">
            <button
                :id="optionId(index)"
                type="button"
                role="option"
                tabindex="-1"
                :aria-selected="index === highlighted"
                class="hover:bg-accent aria-selected:bg-accent w-full px-3 py-2.5 text-left text-sm"
                :data-test="`${id}-suggestion`"
                @pointerdown.prevent
                @click="emit('pick', name)"
            >
                {{ name }}
            </button>
        </li>
    </ul>
</template>
