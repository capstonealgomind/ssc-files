<script setup>
import { ref, computed, reactive, onMounted, onUnmounted } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Dialog from '@/Components/ui/Dialog.vue';
import LottieAnimation from '@/Components/LottieAnimation.vue';
import CandidatePositionRow from '@/Components/elections/CandidatePositionRow.vue';
import { usePdfDownload } from '@/composables/usePdfDownload';

const props = defineProps({
    verified:  { type: Boolean, required: true },
    graduated: { type: Boolean, default: false },
    elections: { type: Array,   default: () => [] },
});

const page = usePage();
const user = computed(() => page.props.auth.user);
const { downloadPdf, downloading } = usePdfDownload();

const expanded = ref({});
const ballotMode = ref({});
const selectionsExpanded = ref({});
const confirmElectionId = ref(null);
const showSuccessModal = ref(false);
const selections = reactive({});
const processingElectionId = ref(null);
const pendingReceiptId = ref(null);
const pendingSubmissionId = ref(null);
const voteProcessingMessage = ref('Preparing your receipt…');
const queuePhaseLabel = ref('Pending');
const queuePhase = ref('pending');
const jobsWaiting = ref(0);
let fallbackRedirectTimer = null;
let submissionPollTimer = null;

const voteSuccessAnimationSrc = '/animation/Election%20concept%20Lottie%20JSON%20animation.json';

const queuePhaseBadgeStyle = computed(() => {
    if (queuePhase.value === 'completed') {
        return { background: 'hsl(142 76% 94%)', color: 'hsl(142 71% 29%)', borderColor: 'hsl(142 50% 80%)' };
    }
    if (queuePhase.value === 'processing') {
        return { background: 'hsl(221 83% 94%)', color: 'hsl(221 83% 35%)', borderColor: 'hsl(221 70% 80%)' };
    }
    if (queuePhase.value === 'in_jobs_queue') {
        return { background: 'hsl(262 83% 95%)', color: 'hsl(262 60% 40%)', borderColor: 'hsl(262 40% 85%)' };
    }
    if (queuePhase.value === 'failed') {
        return { background: 'hsl(0 84% 95%)', color: 'hsl(0 72% 40%)', borderColor: 'hsl(0 70% 85%)' };
    }
    return { background: 'hsl(38 92% 94%)', color: 'hsl(38 62% 30%)', borderColor: 'hsl(38 70% 80%)' };
});

function toggle(id) {
    expanded.value[id] = !expanded.value[id];
}

function isSelectionsExpanded(electionId) {
    return selectionsExpanded.value[electionId] !== false;
}

function toggleSelections(electionId) {
    selectionsExpanded.value[electionId] = !isSelectionsExpanded(electionId);
}

function startBallot(election) {
    expanded.value[election.id] = false;
    ballotMode.value[election.id] = true;
    if (!selections[election.id]) {
        selections[election.id] = {};
    }
}

function cancelBallot(electionId) {
    ballotMode.value[electionId] = false;
    selections[electionId] = {};
}

function requiredSelections(group) {
    return Math.min(group.seats, group.candidates.length);
}

function selectedCandidateIds(electionId, group) {
    return selections[electionId]?.[group.position_id] ?? [];
}

function selectCandidate(electionId, group, candidateId) {
    const selected = selectedCandidateIds(electionId, group);
    const limit = requiredSelections(group);
    if (limit === 1) {
        selections[electionId][group.position_id] = [candidateId];
    } else if (selected.includes(candidateId)) {
        selections[electionId][group.position_id] = selected.filter(id => id !== candidateId);
    } else if (selected.length < limit) {
        selections[electionId][group.position_id] = [...selected, candidateId];
    }
}

function groupByPosition(candidates) {
    return candidates.reduce((acc, c) => {
        const key = c.position_id ?? 'unassigned';
        if (!acc[key]) {
            acc[key] = { position_id: c.position_id, position: c.position ?? 'Unassigned', seats: c.position_seats ?? 1, candidates: [] };
        }
        acc[key].candidates.push(c);
        return acc;
    }, {});
}

function positionGroups(election) {
    return Object.values(groupByPosition(election.candidates));
}

function ballotComplete(election) {
    const groups = positionGroups(election);
    return groups.length > 0 && groups.every(group =>
        selectedCandidateIds(election.id, group).length === requiredSelections(group),
    );
}

const submitForm = useForm({ selections: [] });

function openConfirm(election) {
    if (!ballotComplete(election)) return;
    confirmElectionId.value = election.id;
}

function closeConfirm(force = false) {
    if (!force && submitForm.processing) return;
    confirmElectionId.value = null;
}

function openSuccessModal() {
    showSuccessModal.value = true;
}

function clearFallbackRedirect() {
    if (fallbackRedirectTimer) {
        window.clearTimeout(fallbackRedirectTimer);
        fallbackRedirectTimer = null;
    }
}

function clearSubmissionPoll() {
    if (submissionPollTimer) {
        window.clearInterval(submissionPollTimer);
        submissionPollTimer = null;
    }
}

function goToReceipt() {
    if (!pendingReceiptId.value) return;

    const receiptId = pendingReceiptId.value;
    clearFallbackRedirect();
    clearSubmissionPoll();
    processingElectionId.value = null;
    pendingReceiptId.value = null;
    pendingSubmissionId.value = null;
    showSuccessModal.value = false;
    queuePhase.value = 'pending';
    queuePhaseLabel.value = 'Pending';
    jobsWaiting.value = 0;

    router.visit(`/ballot-receipt/${receiptId}`);
}

function applyQueueStatus(data) {
    queuePhase.value = data.queue_phase ?? data.status ?? 'pending';
    queuePhaseLabel.value = data.queue_label ?? 'Pending';
    jobsWaiting.value = data.jobs_waiting ?? 0;

    if (data.is_completed && data.ballot_receipt_id) {
        voteProcessingMessage.value = 'Ballot recorded. Opening your receipt…';
        return;
    }

    if (data.queue_phase === 'processing' || data.status === 'processing') {
        voteProcessingMessage.value = 'Worker is processing your ballot…';
        return;
    }

    if (data.queue_phase === 'in_jobs_queue' || data.in_jobs_queue) {
        const waiting = data.jobs_waiting ?? 0;
        voteProcessingMessage.value = waiting > 1
            ? `In the jobs queue (${waiting} ballot jobs waiting for a worker)…`
            : 'In the jobs queue — waiting for a worker…';
        return;
    }

    voteProcessingMessage.value = 'Pending — your ballot is queued for processing…';
}

async function pollSubmissionStatus(submissionId) {
    try {
        const response = await fetch(`/ballot-submissions/${submissionId}/status`, {
            method: 'GET',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });

        if (!response.ok) {
            throw new Error(`Status check failed (${response.status})`);
        }

        const data = await response.json();
        applyQueueStatus(data);

        if (data.is_completed && data.ballot_receipt_id) {
            pendingReceiptId.value = data.ballot_receipt_id;
            clearSubmissionPoll();
            fallbackRedirectTimer = window.setTimeout(goToReceipt, 900);
            return;
        }

        if (data.is_failed) {
            clearSubmissionPoll();
            clearFallbackRedirect();
            processingElectionId.value = null;
            pendingSubmissionId.value = null;
            showSuccessModal.value = false;
            window.alert(data.error_message || 'Unable to process your ballot. Please try again.');
            router.reload({ only: ['elections'], preserveScroll: true });
        }
    } catch {
        // Keep polling; transient network issues should not stop the flow.
    }
}

function startSubmissionPolling(submissionId) {
    clearSubmissionPoll();
    pendingSubmissionId.value = submissionId;
    pollSubmissionStatus(submissionId);
    submissionPollTimer = window.setInterval(() => {
        pollSubmissionStatus(submissionId);
    }, 1200);
}

function isProcessingElection(election) {
    return processingElectionId.value === election.id
        || (election.ballot_processing && pendingSubmissionId.value === election.ballot_submission_id)
        || (election.ballot_processing && processingElectionId.value === null && election.ballot_submission_id);
}

function submitBallot(election) {
    const groups = positionGroups(election);
    submitForm.selections = groups.flatMap(group =>
        selectedCandidateIds(election.id, group).map(candidateId => ({
            position_id: group.position_id,
            candidate_id: candidateId,
        })),
    );
    submitForm.post(`/elections/${election.id}/cast-vote`, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: (pageResult) => {
            closeConfirm(true);
            ballotMode.value[election.id] = false;
            selections[election.id] = {};

            const flash = pageResult?.props?.flash ?? page.props.flash ?? {};
            const receiptId = flash.ballot_receipt_id ?? null;
            const submissionId = flash.ballot_submission_id
                ?? page.props.elections?.find((item) => item.id === election.id)?.ballot_submission_id
                ?? null;

            processingElectionId.value = election.id;
            voteProcessingMessage.value = 'Your ballot is in the queue. The background worker will process it shortly…';
            queuePhase.value = 'pending';
            queuePhaseLabel.value = 'Pending';
            clearFallbackRedirect();
            clearSubmissionPoll();
            openSuccessModal();

            if (receiptId) {
                pendingReceiptId.value = receiptId;
                voteProcessingMessage.value = 'Ballot recorded. Opening your receipt…';
                queuePhase.value = 'completed';
                queuePhaseLabel.value = 'Completed';
                fallbackRedirectTimer = window.setTimeout(goToReceipt, 900);
                return;
            }

            if (submissionId) {
                startSubmissionPolling(submissionId);
            }
        },
        onError: () => {
            // Keep the confirm dialog open so the voter can see the error and retry.
        },
        onFinish: () => {
            submitForm.processing = false;
        },
    });
}

function phaseStyle(phase) {
    if (phase === 'open')     return { bg: 'hsl(142 76% 94%)', color: 'hsl(142 71% 29%)', dot: 'hsl(142 71% 45%)', label: 'Voting Open' };
    if (phase === 'upcoming') return { bg: 'hsl(221 83% 94%)', color: 'hsl(221 83% 35%)', dot: 'hsl(221 83% 53%)', label: 'Not Started' };
    return                             { bg: 'hsl(240 4.8% 95.9%)', color: 'hsl(240 3.8% 46.1%)', dot: 'hsl(240 3.8% 65%)', label: 'Voting Closed' };
}

function statusStyle(status) {
    if (status === 'active')    return { bg: 'hsl(142 76% 94%)', color: 'hsl(142 71% 29%)', dot: 'hsl(142 71% 45%)' };
    if (status === 'scheduled') return { bg: 'hsl(221 83% 94%)', color: 'hsl(221 83% 35%)', dot: 'hsl(221 83% 53%)' };
    return                             { bg: 'hsl(240 4.8% 95.9%)', color: 'hsl(240 3.8% 46.1%)', dot: 'hsl(240 3.8% 65%)' };
}

const confirmElection = computed(() =>
    props.elections.find(e => e.id === confirmElectionId.value) ?? null
);

onMounted(() => {
    const pending = props.elections.find(e => e.ballot_processing && e.ballot_submission_id);
    if (!pending) return;

    processingElectionId.value = pending.id;
    voteProcessingMessage.value = 'Pending — your ballot is queued for processing…';
    queuePhaseLabel.value = 'Pending';
    openSuccessModal();
    startSubmissionPolling(pending.ballot_submission_id);
});

onUnmounted(() => {
    clearFallbackRedirect();
    clearSubmissionPoll();
});
</script>

<template>
    <AppLayout>
        <Head title="Elections" />
        <template #header>
            <h1 class="text-base font-semibold" style="color:hsl(240 10% 3.9%);">Elections</h1>
        </template>

        <section v-if="graduated" class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-lg font-semibold">Graduated</h2>
            <p class="mt-2 text-sm text-slate-600">Graduated students are no longer eligible to vote. Previous ballots and receipts are in My Votes.</p>
            <Link href="/my-votes" class="mt-3 inline-flex text-sm font-semibold text-blue-800 underline">View My Votes</Link>
        </section>

        <div v-else-if="!verified" class="flex flex-col items-center justify-center py-20 text-center">
            <div class="h-16 w-16 rounded-full flex items-center justify-center mb-4"
                style="background:hsl(38 92% 94%);">
                <svg class="h-8 w-8" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                    style="color:hsl(38 62% 30%);">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                        d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                </svg>
            </div>
            <h2 class="text-lg font-semibold mb-1" style="color:hsl(240 10% 3.9%);">Account Pending Verification</h2>
            <p class="text-sm max-w-sm" style="color:hsl(240 3.8% 46.1%);">
                Your voter registration is under review. An administrator needs to verify your account before you can access elections and cast your vote.
            </p>
            <div class="mt-4 rounded-lg border px-5 py-3 text-sm" style="border-color:hsl(240 5.9% 90%); background:#fff;">
                <div class="flex items-center gap-2">
                    <span class="h-2 w-2 rounded-full" style="background:hsl(38 92% 50%);"></span>
                    <span style="color:hsl(240 3.8% 46.1%);">Logged in as</span>
                    <span class="font-medium" style="color:hsl(240 10% 3.9%);">{{ user.name }}</span>
                </div>
            </div>
        </div>

        <div v-else class="space-y-4">
            <div v-if="elections.length === 0"
                class="flex flex-col items-center justify-center py-20 text-center">
                <div class="h-14 w-14 rounded-full flex items-center justify-center mb-4"
                    style="background:hsl(240 4.8% 95.9%);">
                    <svg class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                        style="color:hsl(240 3.8% 46.1%);">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                            d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
                    </svg>
                </div>
                <p class="text-sm font-medium" style="color:hsl(240 10% 3.9%);">No active elections</p>
                <p class="text-xs mt-1" style="color:hsl(240 3.8% 46.1%);">Check back later for upcoming elections.</p>
            </div>

            <div v-for="election in elections" :key="election.id"
                class="student-panel overflow-x-clip">
                <div class="student-panel-header flex flex-col gap-4 rounded-t-2xl border-b px-4 py-5 sm:flex-row sm:items-center sm:px-6"
                    style="border-color:hsl(240 5.9% 90%);">
                    <div class="flex-1 min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <h2 class="text-xl font-semibold tracking-tight text-slate-950 [overflow-wrap:anywhere]">{{ election.title }}</h2>
                            <span class="inline-flex items-center gap-1 text-xs font-semibold px-2 py-0.5 rounded-full"
                                :style="{ background: statusStyle(election.status).bg, color: statusStyle(election.status).color }">
                                <span class="h-1.5 w-1.5 rounded-full"
                                    :style="{ background: statusStyle(election.status).dot }"></span>
                                {{ election.status_label }}
                            </span>
                            <span class="inline-flex items-center gap-1 text-xs font-semibold px-2 py-0.5 rounded-full"
                                :style="{ background: phaseStyle(election.voting_phase).bg, color: phaseStyle(election.voting_phase).color }">
                                <span class="h-1.5 w-1.5 rounded-full"
                                    :style="{ background: phaseStyle(election.voting_phase).dot }"></span>
                                {{ phaseStyle(election.voting_phase).label }}
                            </span>
                            <span v-if="election.has_voted"
                                class="inline-flex items-center gap-1 text-xs font-semibold px-2 py-0.5 rounded-full"
                                style="background:hsl(262 83% 94%); color:hsl(262 60% 35%);">
                                <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/>
                                </svg>
                                Ballot Submitted
                            </span>
                        </div>
                        <p v-if="election.description" class="text-xs mt-0.5 truncate" style="color:hsl(240 3.8% 46.1%);">
                            {{ election.description }}
                        </p>
                        <p class="text-xs mt-0.5" style="color:hsl(240 3.8% 46.1%);">
                            <span class="font-medium" style="color:hsl(240 10% 3.9%);">Voting period:</span>
                            {{ election.voting_period }}
                        </p>
                        <p v-if="election.voting_phase === 'upcoming'" class="text-xs mt-1" style="color:hsl(221 83% 40%);">
                            Voting opens on {{ election.voting_starts_at_display }}
                        </p>
                        <p v-else-if="election.voting_phase === 'closed' && !election.has_voted" class="text-xs mt-1" style="color:hsl(240 3.8% 46.1%);">
                            The voting period for this election has ended.
                        </p>
                    </div>
                    <div class="flex items-center gap-2 shrink-0 flex-wrap">
                        <button v-if="election.can_vote && !ballotMode[election.id] && !isProcessingElection(election)"
                            class="min-h-11 rounded-lg px-4 text-sm font-semibold text-white transition-opacity"
                            style="background:hsl(221 83% 53%);"
                            @mouseenter="$event.currentTarget.style.opacity='0.9'"
                            @mouseleave="$event.currentTarget.style.opacity='1'"
                            @click="startBallot(election)">
                            Cast Your Vote
                        </button>
                        <span
                            v-else-if="isProcessingElection(election)"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded text-xs font-semibold"
                            style="background:hsl(38 92% 94%); color:hsl(38 62% 30%);"
                        >
                            <span class="h-1.5 w-1.5 rounded-full animate-pulse" style="background:hsl(38 92% 45%);" />
                            {{ queuePhaseLabel }}
                        </span>
                        <button class="flex items-center gap-1 px-2.5 py-1.5 rounded border transition-colors text-xs font-medium"
                            style="border-color:hsl(240 5.9% 90%); color:hsl(240 10% 3.9%);"
                            @mouseenter="$event.currentTarget.style.background='hsl(240 4.8% 95.9%)'"
                            @mouseleave="$event.currentTarget.style.background=''"
                            @click="toggle(election.id)">
                            {{ expanded[election.id] ? 'Hide' : 'View' }} Candidates
                            <svg class="h-3.5 w-3.5 transition-transform" :class="expanded[election.id] ? 'rotate-180' : ''"
                                fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                            </svg>
                        </button>
                    </div>
                </div>

                <!-- Inline ballot queue progress (not a full-page overlay) -->
                <div
                    v-if="isProcessingElection(election)"
                    class="border-b px-4 sm:px-5 py-4"
                    style="border-color:hsl(240 5.9% 90%); background:hsl(221 83% 98%);"
                >
                    <div class="flex flex-col sm:flex-row sm:items-center gap-4">
                        <div class="mx-auto sm:mx-0 h-28 w-28 sm:h-32 sm:w-32 shrink-0">
                            <LottieAnimation
                                :src="voteSuccessAnimationSrc"
                                :loop="true"
                            />
                        </div>
                        <div class="min-w-0 flex-1 text-center sm:text-left space-y-2">
                            <p class="text-sm font-semibold" style="color:hsl(240 10% 3.9%);">
                                Ballot submitted — processing on this page
                            </p>
                            <p class="text-sm" style="color:hsl(240 3.8% 46.1%);">
                                {{ voteProcessingMessage }}
                            </p>
                            <div class="flex flex-wrap items-center justify-center sm:justify-start gap-2">
                                <span
                                    class="inline-flex items-center gap-1.5 rounded-md border px-2.5 py-1 text-xs font-semibold"
                                    :style="queuePhaseBadgeStyle"
                                >
                                    <span class="h-1.5 w-1.5 rounded-full animate-pulse" :style="{ background: queuePhaseBadgeStyle.color }" />
                                    {{ queuePhaseLabel }}
                                </span>
                                <span
                                    v-if="jobsWaiting > 0"
                                    class="inline-flex items-center rounded-md border px-2.5 py-1 text-xs font-medium"
                                    style="border-color:hsl(240 5.9% 90%); background:#fff; color:hsl(240 3.8% 46.1%);"
                                >
                                    Jobs in queue: {{ jobsWaiting }}
                                </span>
                            </div>
                            <p class="text-xs" style="color:hsl(240 3.8% 46.1%);">
                                Please keep this page open. If many people are voting, your ballot waits in line and the background worker will finish it. You will be taken to your receipt when it is done.
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Submitted ballot summary -->
                <div
                    v-if="election.has_voted && election.user_votes.length"
                    class="border-b text-sm"
                    style="border-color:hsl(240 5.9% 90%); background:hsl(262 83% 98%);"
                >
                    <div class="px-5 py-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                        <button
                            type="button"
                            class="flex items-center gap-2 text-left min-w-0"
                            :aria-expanded="isSelectionsExpanded(election.id)"
                            @click="toggleSelections(election.id)"
                        >
                            <div class="min-w-0">
                                <p class="text-xs font-semibold uppercase tracking-wide" style="color:hsl(262 60% 35%);">
                                    Your selections
                                    <span class="font-normal normal-case tracking-normal" style="color:hsl(262 40% 45%);">
                                        ({{ election.user_votes.length }}
                                        {{ election.user_votes.length === 1 ? 'position' : 'positions' }})
                                    </span>
                                </p>
                                <p v-if="election.receipt_number" class="text-xs mt-0.5" style="color:hsl(262 60% 35%);">
                                    Receipt: {{ election.receipt_number }}
                                </p>
                            </div>
                            <svg
                                class="h-3.5 w-3.5 shrink-0 transition-transform duration-200"
                                :class="{ 'rotate-180': isSelectionsExpanded(election.id) }"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke="currentColor"
                                style="color:hsl(262 60% 35%);"
                                aria-hidden="true"
                            >
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                            </svg>
                        </button>

                        <div v-if="election.receipt_id" class="flex items-center gap-2 shrink-0">
                            <a :href="`/ballot-receipt/${election.receipt_id}`"
                                class="text-xs font-medium px-2.5 py-1 rounded border"
                                style="border-color:hsl(262 40% 88%); color:hsl(262 60% 35%); background:#fff;">
                                View Receipt
                            </a>
                            <button
                                type="button"
                                :disabled="downloading"
                                @click="downloadPdf(election.pdf_url, election.pdf_filename)"
                                class="inline-flex items-center gap-1 text-xs font-semibold px-2.5 py-1 rounded text-white disabled:opacity-60"
                                style="background:hsl(221 83% 53%);">
                                <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                </svg>
                                {{ downloading ? '...' : 'PDF' }}
                            </button>
                        </div>
                    </div>

                    <div
                        v-show="isSelectionsExpanded(election.id)"
                        class="px-5 pb-3 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2"
                    >
                        <div
                            v-for="vote in election.user_votes"
                            :key="vote.candidate_id"
                            class="rounded border px-3 py-2"
                            style="border-color:hsl(262 40% 88%); background:#fff;"
                        >
                            <p class="text-xs" style="color:hsl(240 3.8% 46.1%);">{{ vote.position }}</p>
                            <p class="text-sm font-medium" style="color:hsl(240 10% 3.9%);">{{ vote.candidate }}</p>
                        </div>
                    </div>
                </div>

                <!-- Ballot form -->
                <div v-if="ballotMode[election.id]" class="p-4 pt-5 border-b" style="border-color:hsl(240 5.9% 90%); background:hsl(221 83% 98%);">
                    <div class="flex items-center justify-between mb-4">
                        <div>
                            <p class="text-sm font-semibold" style="color:hsl(240 10% 3.9%);">Cast Your Ballot</p>
                            <p class="text-xs mt-0.5" style="color:hsl(240 3.8% 46.1%);">Select the number of candidates shown for each position. Review carefully before submitting.</p>
                        </div>
                        <button class="text-xs font-medium px-2 py-1 rounded" style="color:hsl(240 3.8% 46.1%);"
                            @click="cancelBallot(election.id)">Cancel</button>
                    </div>

                    <p v-if="submitForm.errors.ballot" class="mb-3 text-xs rounded px-3 py-2"
                        style="background:hsl(0 84% 95%); color:hsl(0 72% 40%);">
                        {{ submitForm.errors.ballot }}
                    </p>

                    <div class="space-y-5">
                        <CandidatePositionRow
                            v-for="group in positionGroups(election)"
                            :key="group.position_id"
                            :group="group"
                            selectable
                            :label-style="{ color: 'hsl(221 83% 35%)' }"
                            :selection-limit="requiredSelections(group)"
                            :selected-count="selectedCandidateIds(election.id, group).length"
                            :is-selected="(candidateId) => selectedCandidateIds(election.id, group).includes(candidateId)"
                            @select="selectCandidate(election.id, group, $event)"
                        />
                    </div>

                    <div class="mt-5 flex items-center justify-end gap-2">
                        <button class="px-3 py-1.5 rounded border text-xs font-medium"
                            style="border-color:hsl(240 5.9% 90%); color:hsl(240 10% 3.9%);"
                            @click="cancelBallot(election.id)">Cancel</button>
                        <button class="px-4 py-1.5 rounded text-xs font-semibold text-white transition-opacity"
                            :style="{ background: ballotComplete(election) ? 'hsl(221 83% 53%)' : 'hsl(240 3.8% 65%)', cursor: ballotComplete(election) ? 'pointer' : 'not-allowed' }"
                            :disabled="!ballotComplete(election)"
                            @click="openConfirm(election)">
                            Submit Ballot
                        </button>
                    </div>
                </div>

                <div v-if="expanded[election.id]" class="p-4">
                    <div v-if="election.candidates.length === 0"
                        class="text-center py-8 text-sm" style="color:hsl(240 3.8% 46.1%);">
                        No candidates added yet.
                    </div>
                    <div v-else class="space-y-4">
                        <CandidatePositionRow
                            v-for="group in positionGroups(election)"
                            :key="group.position_id"
                            :group="group"
                            show-platform
                            @select="() => {}"
                        />
                    </div>
                </div>
            </div>
        </div>

        <Dialog
            :show="!!confirmElection"
            title="Confirm Your Ballot"
            description="Are you sure you want to submit your vote? This action cannot be undone."
            :persistent="submitForm.processing"
            @close="closeConfirm">
            <template v-if="confirmElection">
                <div
                    class="space-y-0 max-h-[min(40vh,16rem)] overflow-y-auto overscroll-contain rounded-md border -mx-1 px-3 py-1"
                    style="border-color:hsl(240 5.9% 90%);"
                >
                    <div
                        v-for="group in positionGroups(confirmElection)"
                        :key="group.position_id"
                        class="flex items-start justify-between gap-3 text-sm py-2.5 border-b last:border-0"
                        style="border-color:hsl(240 5.9% 90%);"
                    >
                        <span class="shrink-0" style="color:hsl(240 3.8% 46.1%);">{{ group.position }}</span>
                        <span class="font-medium text-right break-words" style="color:hsl(240 10% 3.9%);">
                            {{ group.candidates.filter(candidate => selectedCandidateIds(confirmElection.id, group).includes(candidate.id)).map(candidate => candidate.name).join(", ") }}
                        </span>
                    </div>
                </div>
            </template>
            <template v-if="confirmElection" #footer>
                <div class="space-y-3">
                    <p v-if="submitForm.errors.ballot" class="text-xs rounded px-3 py-2"
                        style="background:hsl(0 84% 95%); color:hsl(0 72% 40%);">
                        {{ submitForm.errors.ballot }}
                    </p>
                    <div class="flex justify-end gap-2">
                    <button class="px-3 py-1.5 rounded border text-xs font-medium"
                        style="border-color:hsl(240 5.9% 90%); color:hsl(240 10% 3.9%);"
                        :disabled="submitForm.processing"
                        @click="closeConfirm">Go Back</button>
                    <button class="px-4 py-1.5 rounded text-xs font-semibold text-white"
                        style="background:hsl(221 83% 53%);"
                        :disabled="submitForm.processing"
                        @click="submitBallot(confirmElection)">
                        {{ submitForm.processing ? 'Submitting…' : 'Confirm & Submit' }}
                    </button>
                    </div>
                </div>
            </template>
        </Dialog>

        <Dialog
            :show="showSuccessModal"
            :title="queuePhase === 'completed' ? 'Vote submitted' : 'Ballot received'"
            :description="queuePhase === 'completed'
                ? 'Your vote has been recorded. Opening your receipt…'
                : 'Your ballot was submitted successfully and is now in the queue.'"
            persistent
        >
            <div class="flex flex-col items-center text-center space-y-3 py-1">
                <div class="h-28 w-28 sm:h-32 sm:w-32">
                    <LottieAnimation
                        :src="voteSuccessAnimationSrc"
                        :loop="true"
                    />
                </div>
                <p class="text-sm font-semibold" style="color:hsl(142 71% 25%);">
                    {{ queuePhase === 'completed' ? 'Successfully recorded' : 'Submitted successfully' }}
                </p>
                <p class="text-sm" style="color:hsl(240 3.8% 46.1%);">
                    {{ voteProcessingMessage }}
                </p>
                <div class="flex flex-wrap items-center justify-center gap-2">
                    <span
                        class="inline-flex items-center gap-1.5 rounded-md border px-2.5 py-1 text-xs font-semibold"
                        :style="queuePhaseBadgeStyle"
                    >
                        <span class="h-1.5 w-1.5 rounded-full animate-pulse" :style="{ background: queuePhaseBadgeStyle.color }" />
                        {{ queuePhaseLabel }}
                    </span>
                    <span
                        v-if="jobsWaiting > 0"
                        class="inline-flex items-center rounded-md border px-2.5 py-1 text-xs font-medium"
                        style="border-color:hsl(240 5.9% 90%); background:#fff; color:hsl(240 3.8% 46.1%);"
                    >
                        Jobs in queue: {{ jobsWaiting }}
                    </span>
                </div>
                <p class="text-xs" style="color:hsl(240 3.8% 46.1%);">
                    Please keep this page open. You will be taken to your receipt when processing finishes.
                </p>
            </div>
        </Dialog>
    </AppLayout>
</template>
