<script setup>
defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    title: {
        type: String,
        default: '',
    },
    description: {
        type: String,
        default: '',
    },
    wide: {
        type: Boolean,
        default: false,
    },
    size: {
        type: String,
        default: 'md',
        validator: (value) => ['md', 'lg', 'xl'].includes(value),
    },
    persistent: {
        type: Boolean,
        default: false,
    },
});

defineEmits(['close']);

const sizeClass = {
    md: 'max-w-md',
    lg: 'max-w-2xl',
    xl: 'max-w-4xl',
};
</script>

<template>
    <Teleport to="body">
        <Transition name="sscevs-overlay">
            <div
                v-if="show"
                class="fixed inset-0 z-50 flex items-center justify-center p-4"
            >
                <div
                    class="sscevs-backdrop fixed inset-0 cursor-pointer"
                    @click="!persistent && $emit('close')"
                />

                <div
                    class="sscevs-dialog-panel sscevs-surface relative z-10 flex max-h-[90dvh] w-full flex-col overflow-hidden rounded-2xl border"
                    :class="wide ? 'max-w-4xl' : sizeClass[size] || sizeClass.md"
                    role="dialog"
                    :aria-label="title || undefined"
                >
                    <div class="sscevs-overlay-heading flex shrink-0 items-start justify-between border-b px-4 py-4 sm:px-6">
                        <div class="min-w-0 pr-4">
                            <h2 class="text-lg font-semibold" style="color: hsl(240 10% 3.9%);">{{ title }}</h2>
                            <p v-if="description" class="text-sm mt-1" style="color: hsl(240 3.8% 46.1%);">{{ description }}</p>
                        </div>
                        <button
                            v-if="!persistent"
                            type="button"
                            aria-label="Close dialog"
                            class="sscevs-button grid size-9 shrink-0 cursor-pointer place-items-center rounded-lg hover:bg-blue-50"
                            style="color: hsl(240 3.8% 46.1%);"
                            @click="$emit('close')"
                        >
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>

                    <div class="min-h-0 flex-1 overflow-y-auto px-4 py-4 sm:px-6">
                        <slot />
                    </div>

                    <div
                        v-if="$slots.footer"
                        class="shrink-0 border-t px-4 py-4 sm:px-6"
                        style="border-color: hsl(240 5.9% 90%); background-color: hsl(240 4.8% 98%);"
                    >
                        <slot name="footer" />
                    </div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>
