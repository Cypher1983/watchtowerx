<template>
    <div class="relative" ref="container">
        <!-- Input area: badges + search -->
        <div
            class="flex flex-wrap gap-1.5 min-h-[38px] px-2.5 py-1.5 rounded-lg border cursor-text transition-all"
            :class="focused ? 'border-(--text-accent) shadow-[0_0_0_2px_color-mix(in_srgb,var(--text-accent)_20%,transparent)]' : 'border-(--btn-default-border)'"
            style="background: var(--surface-subtle);"
            @click="focusInput"
        >
            <span
                v-for="item in selectedItems"
                :key="item.id"
                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium bg-blue-500/15 text-blue-300 border border-blue-500/25 select-none"
            >
                {{ item.name }}
                <button
                    type="button"
                    class="opacity-60 hover:opacity-100 transition-opacity leading-none"
                    @click.stop="remove(item.id)"
                    :aria-label="`Remove ${item.name}`"
                >
                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </span>

            <input
                :id="inputId"
                ref="inputRef"
                v-model="search"
                type="text"
                :placeholder="selectedItems.length === 0 ? placeholder : ''"
                class="flex-1 min-w-[120px] bg-transparent text-sm outline-hidden py-0.5"
                style="color: var(--text-primary);"
                autocomplete="off"
                @focus="onFocus"
                @blur="onBlur"
                @keydown.escape="onEscape"
                @keydown.backspace="onBackspace"
            />
        </div>

        <!-- Dropdown -->
        <Transition
            enter-active-class="transition-all duration-100 ease-out"
            enter-from-class="opacity-0 translate-y-[-4px]"
            enter-to-class="opacity-100 translate-y-0"
            leave-active-class="transition-all duration-75 ease-in"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div
                v-if="open"
                class="absolute z-50 mt-1 w-full rounded-lg border border-(--border-primary) overflow-auto max-h-52 shadow-xl"
                style="background: var(--bg-card);"
            >
                <template v-if="filtered.length > 0">
                    <button
                        v-for="item in filtered"
                        :key="item.id"
                        type="button"
                        class="w-full text-left px-3 py-2 text-sm flex items-center gap-2.5 transition-colors"
                        :class="isSelected(item.id) ? 'text-blue-300 bg-blue-500/10' : 'hover:bg-(--surface-subtle)'"
                        style="color: isSelected(item.id) ? undefined : 'var(--text-primary)'"
                        @mousedown.prevent="toggle(item.id)"
                    >
                        <svg v-if="isSelected(item.id)" class="w-3.5 h-3.5 shrink-0 text-blue-400" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd" />
                        </svg>
                        <span v-else class="w-3.5 h-3.5 shrink-0" />
                        <span :class="isSelected(item.id) ? 'text-blue-300' : 'text-(--text-primary)'">{{ item.name }}</span>
                    </button>
                </template>
                <p v-else class="px-3 py-2.5 text-sm text-(--text-secondary)">
                    No sites match "{{ search }}"
                </p>
            </div>
        </Transition>
    </div>
</template>

<script setup>
import { ref, computed } from 'vue';

const props = defineProps({
    modelValue: { type: Array, default: () => [] },
    options:    { type: Array, default: () => [] },
    placeholder: { type: String, default: 'Search and select sites…' },
    // Lets a <label for="..."> point at the search box, which is the control.
    inputId: { type: String, default: undefined },
});

const emit = defineEmits(['update:modelValue']);

const search   = ref('');
const open     = ref(false);
const focused  = ref(false);
const inputRef = ref(null);

const selectedItems = computed(() =>
    props.options.filter(opt => props.modelValue.includes(opt.id))
);

const filtered = computed(() => {
    const q = search.value.trim().toLowerCase();
    return q
        ? props.options.filter(opt => opt.name.toLowerCase().includes(q))
        : props.options;
});

const isSelected = (id) => props.modelValue.includes(id);

const toggle = (id) => {
    const next = isSelected(id)
        ? props.modelValue.filter(v => v !== id)
        : [...props.modelValue, id];
    emit('update:modelValue', next);
    search.value = '';
    inputRef.value?.focus();
};

const remove = (id) => {
    emit('update:modelValue', props.modelValue.filter(v => v !== id));
};

const focusInput = () => inputRef.value?.focus();

const onFocus = () => {
    focused.value = true;
    open.value    = true;
};

const onBlur = () => {
    setTimeout(() => {
        focused.value = false;
        open.value    = false;
        search.value  = '';
    }, 150);
};

const close = () => {
    open.value   = false;
    search.value = '';
    inputRef.value?.blur();
};

// Escape closes only the innermost open thing: with the list open it closes
// the list and keeps focus here (so a surrounding dialog stays open); with the
// list closed it is left to bubble, e.g. to close that dialog.
const onEscape = (event) => {
    if (!open.value) return;
    event.stopPropagation();
    open.value   = false;
    search.value = '';
};

const onBackspace = () => {
    if (!search.value && props.modelValue.length > 0) {
        remove(props.modelValue[props.modelValue.length - 1]);
    }
};
</script>
