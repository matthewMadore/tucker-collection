<script setup lang="ts">
/**
 * A text box that suggests existing names (a <datalist>) but accepts a new
 * one, for things the admin creates by typing, like a series or a scene.
 * Empty means none.
 */
import { Input } from '@/components/ui/input';

defineProps<{
    id: string;
    suggestions: string[];
    placeholder?: string;
}>();

const model = defineModel<string>({ required: true });
</script>

<template>
    <div>
        <Input
            :id="id"
            v-model="model"
            type="text"
            autocomplete="off"
            :list="`${id}-suggestions`"
            :placeholder="placeholder"
        />
        <datalist :id="`${id}-suggestions`">
            <option
                v-for="suggestion in suggestions"
                :key="suggestion"
                :value="suggestion"
            />
        </datalist>
    </div>
</template>
