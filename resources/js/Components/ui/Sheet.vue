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
});

defineEmits(['close']);
</script>

<template>
    <Teleport to="body">
        <Transition name="sscevs-overlay">
            <div
                v-if="show"
                class="fixed inset-0 z-50"
            >
                <div
                    class="sscevs-backdrop fixed inset-0 cursor-pointer"
                    @click="$emit('close')"
                />

                <aside
                    class="sscevs-sheet-panel sscevs-surface fixed inset-y-0 right-0 z-50 flex w-full flex-col border-l sm:rounded-l-2xl"
                    :class="wide ? 'max-w-3xl' : 'max-w-md'"
                    role="dialog"
                    :aria-label="title || undefined"
                >
                    <div
                        class="sscevs-overlay-heading flex shrink-0 items-start justify-between border-b px-4 py-5 sm:px-6"
                    >
                        <div>
                            <h2 class="text-lg font-semibold" style="color: hsl(240 10% 3.9%);">{{ title }}</h2>
                            <p
                                v-if="description"
                                class="text-sm mt-1"
                                style="color: hsl(240 3.8% 46.1%);"
                            >
                                {{ description }}
                            </p>
                        </div>
                        <button
                            type="button"
                            aria-label="Close panel"
                            class="sscevs-button grid size-9 shrink-0 cursor-pointer place-items-center rounded-lg hover:bg-blue-50"
                            style="color: hsl(240 3.8% 46.1%);"
                            @click="$emit('close')"
                        >
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>

                    <div class="flex-1 overflow-y-auto px-6 py-5">
                        <slot />
                    </div>

                    <div
                        v-if="$slots.footer"
                        class="border-t px-6 py-4 shrink-0"
                        style="border-color: hsl(240 5.9% 90%); background-color: hsl(240 4.8% 95.9%);"
                    >
                        <slot name="footer" />
                    </div>
                </aside>
            </div>
        </Transition>
    </Teleport>
</template>
