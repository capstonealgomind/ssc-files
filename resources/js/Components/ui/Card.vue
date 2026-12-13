<script setup>
defineProps({
    class: {
        type: String,
        default: '',
    },
});
</script>

<template>
    <div
        :class="['sscevs-panel sscevs-surface rounded-2xl border', $props.class]"
    >
        <slot />
    </div>
</template>
