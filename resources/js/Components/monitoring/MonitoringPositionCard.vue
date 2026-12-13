<script setup>
defineProps({
    position: {
        type: Object,
        required: true,
    },
    anonymous: { type: Boolean, default: false },
});
</script>

<template>
    <div
        class="min-w-0 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm"
    >
        <div
            class="flex flex-wrap items-baseline justify-between gap-2 border-b border-slate-200 bg-slate-50 px-4 py-4"
        >
            <h3 class="text-sm font-semibold tracking-tight text-blue-900 [overflow-wrap:anywhere]">
                {{ position.name }}
            </h3>
            <span
                class="inline-flex items-center rounded-md px-2 py-0.5 text-xs font-medium tabular-nums"
                style="background-color: hsl(240 4.8% 95.9%); color: hsl(240 5.9% 10%);"
            >
                {{ position.total_votes.toLocaleString() }} {{ position.total_votes === 1 ? 'vote' : 'votes' }}
            </span>
        </div>

        <div class="divide-y divide-slate-100">
            <div
                v-for="(candidate, index) in position.candidates"
                :key="anonymous ? index : candidate.id"
                class="px-4 py-3"
            >
                <div class="flex items-start justify-between gap-3 mb-2">
                    <span v-if="anonymous" class="text-sm font-semibold text-slate-900">Rank {{ candidate.rank }}</span>
                    <div v-else class="flex items-start gap-2 min-w-0">
                        <svg
                            v-if="candidate.show_trophy"
                            class="h-4 w-4 shrink-0 mt-0.5"
                            viewBox="0 0 24 24"
                            fill="currentColor"
                            style="color: hsl(43 96% 56%);"
                            aria-hidden="true"
                        >
                            <path d="M6 4h12v2.5c0 2.5-1.5 4.5-3.5 5.5L12 18l-2.5-6C7.5 11 6 9 6 6.5V4zm2 0v2.5c0 1.6.9 3 2.2 3.7L12 13.5l1.8-3.3C15.1 9.5 16 8.1 16 6.5V4H8z" />
                        </svg>
                        <span
                            v-else
                            class="w-4 shrink-0"
                            aria-hidden="true"
                        />
                        <p class="min-w-0 text-sm leading-snug [overflow-wrap:anywhere]">
                            <span class="font-semibold" style="color: hsl(240 10% 3.9%);">
                                {{ candidate.name }}
                            </span>
                            <span v-if="candidate.partylist_name || candidate.partylist_label" class="block text-xs text-slate-600">
                                {{ candidate.partylist_name || candidate.partylist_label }}
                            </span>
                        </p>
                    </div>
                    <p class="text-sm font-medium shrink-0 tabular-nums" style="color: hsl(240 10% 3.9%);">
                        {{ candidate.votes.toLocaleString() }} ({{ candidate.percentage }}%)
                    </p>
                </div>

                <div
                    class="h-2 rounded-full overflow-hidden"
                    style="background-color: hsl(240 4.8% 95.9%);"
                >
                    <div
                        class="h-full rounded-full transition-all duration-500"
                        :style="{
                            width: `${candidate.percentage}%`,
                            backgroundColor: (anonymous ? candidate.rank === 1 : candidate.is_leader)
                                ? '#173560'
                                : '#94a3b8',
                        }"
                    />
                </div>
            </div>

            <div
                v-if="position.candidates.length === 0"
                class="px-4 py-8 text-center text-sm"
                style="color: hsl(240 3.8% 46.1%);"
            >
                No candidates for this position.
            </div>
        </div>
    </div>
</template>
