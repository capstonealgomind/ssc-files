<script setup>
import { computed } from 'vue';

const props = defineProps({
    winner: {
        type: Object,
        required: true,
    },
    headingTag: {
        type: String,
        default: 'h3',
    },
});

const initials = computed(() =>
    (props.winner.candidate_name ?? '?')
        .split(' ')
        .map((part) => part[0])
        .slice(0, 2)
        .join('')
        .toUpperCase(),
);
</script>

<template>
    <article
        class="flex min-w-0 flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm"
    >
        <div class="flex-1 p-4 sm:p-5">
            <component :is="headingTag" class="mb-4 text-sm font-semibold text-blue-800 [overflow-wrap:anywhere]">
                {{ winner.position_name }}
            </component>
            <div class="flex items-center gap-4">
                <img
                    v-if="winner.photo_url"
                    :src="winner.photo_url"
                    :alt="winner.candidate_name"
                    loading="lazy"
                    class="h-24 w-20 shrink-0 rounded-xl border border-slate-200 bg-slate-50 object-cover object-center"
                />
                <div
                    v-else
                    class="flex h-24 w-20 shrink-0 items-center justify-center rounded-xl border border-slate-200 bg-slate-100 text-xl font-semibold text-slate-700"
                >
                    {{ initials }}
                </div>
                <div class="min-w-0">
                    <p class="text-lg font-semibold leading-tight tracking-tight text-slate-950 [overflow-wrap:anywhere]">
                        {{ winner.candidate_name }}
                    </p>
                    <p
                        v-if="winner.partylist_name || winner.partylist_label"
                        class="mt-1.5 text-sm leading-snug text-slate-600 [overflow-wrap:anywhere]"
                    >
                        {{ winner.partylist_name || winner.partylist_label }}
                    </p>
                </div>
            </div>
        </div>
        <dl class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 border-t border-slate-100 bg-slate-50 px-4 py-3 sm:px-5">
            <dt class="text-sm font-medium text-slate-600">Winning votes</dt>
            <dd class="text-base font-semibold text-slate-950 tabular-nums">
                {{ winner.votes.toLocaleString() }}
                <span v-if="winner.percentage != null" class="ml-1 text-sm font-medium text-blue-800">({{ winner.percentage }}%)</span>
            </dd>
        </dl>
    </article>
</template>
