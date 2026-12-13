<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Button from '@/Components/ui/Button.vue';
import OfficialImportSummaryDialog from '@/Components/OfficialImportSummaryDialog.vue';
import Dialog from '@/Components/ui/Dialog.vue';
import Input from '@/Components/ui/Input.vue';
import InputError from '@/Components/ui/InputError.vue';
import { formatStudentIdForDisplay } from '@/formatStudentIdForDisplay';

const props = defineProps(['records', 'headers', 'filters', 'options', 'imports', 'summary', 'preview', 'removed', 'sort', 'latestFullBatch', 'batch', 'importMetadata', 'unappliedTotal']);
const activeUrl = '/official-student-records';
const removedUrl = '/removed-student-records';
const url = props.removed ? removedUrl : activeUrl;
const title = props.removed ? 'Removed Student Records' : 'Official Student Records';
const previewOpen = ref(true);
const selectedCategory = ref(null);
const detail = ref(null);
const restoring = ref(null);
const emailEdit = ref(null);
const deleting = ref(null);
const deleteConfirmText = ref('');
const selectedIds = ref([]);
const pendingBulkIds = ref([]);
const selectedSet = computed(() => new Set(selectedIds.value));
const pageIds = computed(() => props.records.data.map((record) => record.id));
const selectableIds = computed(() => (props.selectionIds ?? []).map(Number));
const selectedCount = computed(() => selectedIds.value.length);
const allPageSelected = computed(() => pageIds.value.length > 0 && pageIds.value.every((id) => selectedSet.value.has(id)));
const allFilteredSelected = computed(() => selectableIds.value.length > 0 && selectableIds.value.every((id) => selectedSet.value.has(id)));
watch(selectableIds, (ids) => {
    const allowed = new Set(ids);
    selectedIds.value = selectedIds.value.filter((id) => allowed.has(id));
});
const absent = computed(() => restoring.value && props.latestFullBatch != null
    && Number(restoring.value.last_full_batch_id) !== Number(props.latestFullBatch));
const restore = useForm({ confirmed: true, acknowledged: false, restore_access: false });
const emailForm = useForm({ email: '' });
const deleteForm = useForm({ confirmation: '', ids: [] });
const confirm = useForm({ token: '', confirmed: true });
const counts = { added: 'Added', updated: 'Updated', retained: 'Retained', removed: 'Removed' };

function countFor(result, key) {
    return (result?.[key] ?? 0) + (key === 'updated' ? (result?.reactivated ?? 0) : 0);
}

function confirmSync() {
    confirm.token = props.preview.token;
    confirm.post(activeUrl + '/confirm');
}

function startRestore(record) {
    restore.reset();
    restore.restore_access = !record.removed_at;
    restore.clearErrors();
    restoring.value = record;
}

function restoreStudent() {
    restore.post(removedUrl + '/' + restoring.value.id + '/restore', {
        preserveScroll: true,
        onSuccess: () => { restoring.value = null; },
    });
}
const filters = reactive({ ...props.filters, sort: props.sort });
const exportHref = computed(() => {
    const params = new URLSearchParams(Object.entries(filters)
        .filter(([key, value]) => key !== 'sort' && value !== undefined && value !== null && String(value).trim() !== '')
        .map(([key, value]) => [key, String(value)]));
    return `${url}/export${params.size ? `?${params.toString()}` : ''}`;
});
const upload = useForm({ file: null, mode: 'add_update', roster_period: 'current' });
const fileInput = ref(null);
const summaryLabels = {
    processed: 'Processed', added: 'Added', duplicates: 'Duplicates Skipped',
    ...counts, invalid: 'Invalid',
};

function search() {
    router.get(url, Object.fromEntries(Object.entries(filters).filter(([, value]) => value)), {
        preserveScroll: true,
        preserveState: true,
    });
}

function changeFilter(field) {
    if (field === 'department') delete filters.course;
    if (field === 'department' || field === 'course') delete filters.year_level;
    if (field !== 'section') delete filters.section;
    search();
}

function importRecords() {
    previewOpen.value = true;
    confirm.clearErrors();
    upload.post(url, {
        onSuccess: () => {
            upload.reset();
            if (fileInput.value) fileInput.value.value = '';
            Object.keys(filters).forEach((key) => delete filters[key]);
        },
    });
}

function startEmailEdit(record) {
    emailForm.clearErrors();
    emailForm.email = record.email ?? '';
    emailEdit.value = record;
}

function saveEmail() {
    if (!emailEdit.value) return;
    emailForm.patch(`${activeUrl}/${emailEdit.value.id}/email`, {
        preserveScroll: true,
        onSuccess: () => { emailEdit.value = null; },
    });
}

function startDelete(record) {
    deleteForm.reset();
    deleteForm.clearErrors();
    deleteConfirmText.value = '';
    pendingBulkIds.value = [];
    deleting.value = record;
}

function toggleSelected(id) {
    selectedIds.value = selectedSet.value.has(id)
        ? selectedIds.value.filter((selected) => selected !== id)
        : [...selectedIds.value, id];
}

function togglePageSelection() {
    selectedIds.value = allPageSelected.value
        ? selectedIds.value.filter((id) => !pageIds.value.includes(id))
        : [...new Set([...selectedIds.value, ...pageIds.value])];
}

function selectAllFiltered() {
    selectedIds.value = [...selectableIds.value];
}

function clearSelection() {
    selectedIds.value = [];
}

function startBulkDelete() {
    if (props.removed || selectedIds.value.length === 0) return;
    deleteForm.reset();
    deleteForm.clearErrors();
    deleteConfirmText.value = '';
    deleting.value = null;
    pendingBulkIds.value = [...selectedIds.value];
}

function deleteRecord() {
    if ((!deleting.value && !pendingBulkIds.value.length) || deleteConfirmText.value !== 'DELETE') return;
    deleteForm.confirmation = deleteConfirmText.value;
    if (pendingBulkIds.value.length) {
        deleteForm.ids = [...pendingBulkIds.value];
        deleteForm.delete(`${activeUrl}/bulk`, {
            preserveScroll: true,
            onSuccess: () => { clearSelection(); pendingBulkIds.value = []; },
        });
        return;
    }
    deleteForm.delete(`${activeUrl}/${deleting.value.id}`, {
        preserveScroll: true,
        onSuccess: () => { deleting.value = null; },
    });
}
</script>

<template>
    <AppLayout>
        <Head :title="title" />
        <template #header>
            <h1 class="text-base font-semibold">{{ title }}</h1>
        </template>

        <div class="space-y-4">
            <p v-if="$page.props.flash?.success" role="status" class="rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-900">{{ $page.props.flash.success }}</p>
            <Link v-if="removed" :href="activeUrl" class="text-sm font-medium underline">Back to Official Student Records</Link>
            <section v-else aria-labelledby="import-title" class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <header class="flex items-center gap-4 bg-linear-to-r from-slate-950 to-blue-950 px-5 py-5 text-white sm:px-7">
                    <div class="flex size-11 shrink-0 items-center justify-center rounded-xl border border-white/20 bg-white/10 text-blue-100">
                        <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M12 16V4m-4 4 4-4 4 4M5 15v4a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-4" />
                        </svg>
                    </div>
                    <div>
                        <h2 id="import-title" class="text-lg font-semibold tracking-tight sm:text-xl">Import student records</h2>
                        <p class="mt-0.5 text-sm text-blue-100">Upload the official student list from Excel or CSV.</p>
                    </div>
                </header>
                <form class="grid gap-5 p-5 sm:p-7 lg:grid-cols-2" @submit.prevent="importRecords">
                    <div class="min-w-0">
                        <label for="official-file" class="mb-2 block text-sm font-semibold text-slate-900">Student records file</label>
                        <div class="relative flex min-h-24 flex-col justify-center rounded-xl border border-dashed border-slate-400 bg-slate-50 p-4 transition-colors hover:border-blue-600 hover:bg-blue-50 focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-blue-700">
                            <input id="official-file" ref="fileInput" type="file" accept=".xlsx,.xls,.csv"
                                class="absolute inset-0 size-full cursor-pointer opacity-0 disabled:cursor-wait"
                                :disabled="upload.processing"
                                :aria-invalid="!!upload.errors.file"
                                :aria-describedby="upload.errors.file ? 'official-file-formats official-file-error' : 'official-file-formats'"
                                @change="upload.file = $event.target.files[0] ?? null" />
                            <p aria-live="polite" class="text-sm font-semibold text-blue-950 [overflow-wrap:anywhere]">{{ upload.file?.name || 'Choose a file' }}</p>
                            <p id="official-file-formats" class="mt-1 text-xs text-slate-600">XLSX, XLS, or CSV</p>
                        </div>
                        <p v-if="upload.errors.file" id="official-file-error" role="alert" class="mt-2 text-sm text-destructive">{{ upload.errors.file }}</p>
                    </div>
                    <div class="min-w-0">
                        <label for="official-import-mode" class="mb-2 block text-sm font-semibold text-slate-900">Import mode</label>
                        <select id="official-import-mode" v-model="upload.mode" :disabled="upload.processing" aria-describedby="official-mode-help"
                            class="min-h-11 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm font-medium text-slate-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-700">
                            <option value="add_update">Add/Update Records</option>
                            <option value="full">Full Synchronization</option>
                        </select>
                        <p id="official-mode-help" aria-live="polite" class="mt-2 rounded-lg px-3 py-2 text-sm leading-relaxed"
                            :class="upload.mode === 'full' ? 'bg-amber-50 text-amber-900' : 'bg-slate-50 text-slate-700'">
                            {{ upload.mode === 'full'
                                ? 'Use the file as the complete list. After confirmation, students missing from it move to Removed Student Records.'
                                : 'Add new students and update existing records. Students missing from the file stay active.' }}
                        </p>
                        <label for="official-roster-period" class="mt-3 mb-1 block text-sm font-semibold text-slate-900">Roster school year</label>
                        <select id="official-roster-period" v-model="upload.roster_period" :disabled="upload.processing"
                            class="sscevs-control min-h-11 w-full rounded-lg border bg-white px-3 text-sm">
                            <option value="current">Current school year</option>
                            <option value="incoming">Next school year, before rollover</option>
                        </select>
                        <p class="mt-1 text-xs text-slate-600">Choose next school year to preserve the outgoing year levels for graduation.</p>
                    </div>
                    <footer class="flex flex-col gap-4 border-t border-slate-200 pt-4 sm:flex-row sm:items-center sm:justify-between lg:col-span-2">
                        <p class="max-w-xl text-sm leading-relaxed text-slate-600">
                            Include an <strong class="font-semibold text-slate-900">Email</strong> column. Students must use the matching email when registering.
                        </p>
                        <Button type="submit" :disabled="!upload.file || upload.processing"
                            class="min-h-11 w-full shrink-0 rounded-lg bg-blue-900 px-5 text-white hover:bg-blue-800 sm:w-auto">
                            {{ upload.processing ? 'Preparing preview…' : 'Review import' }}
                        </Button>
                    </footer>
                </form>
            </section>

            <p v-if="confirm.errors.file || $page.props.errors?.file" role="alert" class="text-sm text-destructive">
                {{ confirm.errors.file || $page.props.errors.file }}
            </p>
            <Dialog :show="!!preview && previewOpen" wide :persistent="confirm.processing"
                :title="preview?.full ? 'Review Full Synchronization' : 'Review Add/Update Records'" @close="previewOpen = false">
                <p class="mb-3 text-sm">{{ preview?.filename }} · {{ preview?.incoming ? 'Next school year' : 'Current school year' }}</p>
                <p v-if="preview?.full" class="mb-3 rounded-lg bg-amber-50 p-3 text-sm text-amber-900">Every active student missing from this file will move to Removed Student Records after confirmation.</p>
                <p v-if="preview?.full" class="mb-3 text-sm font-semibold text-slate-900">{{ preview.counts.accounts_to_restrict || 0 }} linked voter account(s) will lose access.</p>
                <dl class="mb-4 space-y-1 text-sm">
                    <div v-for="(label, key) in { added: 'Official records added', ...counts, account_updated: 'Account year levels to update', account_unchanged: 'Account year levels unchanged', invalid: 'Invalid import rows' }" :key="key" class="flex justify-between gap-3">
                        <dt>{{ label }}</dt><dd>{{ countFor(preview?.counts, key) }}</dd>
                    </div>
                </dl>
                <details v-if="preview?.counts.account_changes?.length" class="mb-3 rounded-lg border p-3 text-sm" open>
                    <summary class="cursor-pointer font-semibold">Account year-level changes</summary>
                    <ul class="mt-2 max-h-48 space-y-1 overflow-auto">
                        <li v-for="change in preview.counts.account_changes" :key="change.account_id">
                            Row {{ change.row }} · {{ change.student_id }} · {{ change.from || 'No year level' }} → {{ change.to }}
                        </li>
                    </ul>
                </details>
                <details v-if="preview?.counts.issues?.length || preview?.counts.account_issues?.length" class="mb-3 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm" open>
                    <summary class="cursor-pointer font-semibold">Rows that need review</summary>
                    <ul class="mt-2 max-h-48 space-y-1 overflow-auto">
                        <li v-for="(issue, index) in [...(preview.counts.issues || []), ...(preview.counts.account_issues || [])]" :key="index">
                            Row {{ issue.row || '—' }} · {{ issue.message }}
                        </li>
                    </ul>
                </details>
                <InputError :message="confirm.errors.file" />
                <div class="mt-4 flex justify-end gap-2">
                    <Button variant="outline" :disabled="confirm.processing" @click="previewOpen = false">Cancel</Button>
                    <Button :variant="preview?.full ? 'destructive' : 'navy'" :disabled="confirm.processing || (preview?.full && !!preview.counts.invalid)" @click="confirmSync">Confirm import</Button>
                </div>
            </Dialog>

            <section v-if="summary" class="space-y-4 rounded-xl border bg-white p-4 shadow-sm sm:p-5" aria-live="polite">
                <p v-if="summary.import_status === 'completed' && summary.account_updated != null" class="text-sm text-slate-700">
                    Registered accounts updated {{ summary.account_updated }} · Unchanged {{ summary.account_unchanged }} · Needs review {{ summary.account_issues?.length || 0 }}
                </p>
                <details v-if="summary.account_issues?.length" class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm">
                    <summary class="cursor-pointer font-semibold">Review skipped account updates</summary>
                    <ul class="mt-2 max-h-48 space-y-1 overflow-auto">
                        <li v-for="(issue, index) in summary.account_issues" :key="index">
                            Row {{ issue.row || '—' }} · {{ issue.student_id }} · {{ issue.message }}
                        </li>
                    </ul>
                </details>
                <div class="flex flex-col gap-4 border-b pb-4 sm:flex-row sm:items-center sm:justify-between">
                    <div class="min-w-0">
                        <h2 class="text-lg font-semibold tracking-tight">Import summary</h2>
                        <div v-if="importMetadata" class="mt-1 text-sm text-muted-foreground">
                            <p class="break-all">{{ importMetadata.filename }}</p>
                            <p class="mt-0.5 tabular-nums">{{ importMetadata.date }}</p>
                        </div>
                    </div>
                    <div class="shrink-0 rounded-lg border bg-muted px-4 py-2">
                        <p class="text-xs font-medium text-muted-foreground">Total Students in Table</p>
                        <p class="text-2xl font-semibold tabular-nums">{{ records.total.toLocaleString() }}</p>
                    </div>
                </div>
                <div v-if="summary.import_status === 'rejected' || summary.error" role="alert"
                    class="space-y-1 rounded-lg border border-red-200 bg-red-50 p-4 text-sm leading-relaxed text-red-950">
                    <h3 class="font-semibold">Import rejected</h3>
                    <p v-if="summary.error">{{ summary.error }}</p>
                    <p v-else-if="summary.invalid">
                        {{ summary.invalid.toLocaleString() }} {{ summary.invalid === 1 ? 'row failed' : 'rows failed' }} validation.
                        Review the specific row errors below, correct the spreadsheet, and upload it again.
                    </p>
                    <p v-else>The file contained no importable student records. Add student records below the header row and upload it again.</p>
                    <p class="text-red-800">
                        No student records were changed.
                        <span v-if="unappliedTotal">{{ unappliedTotal.toLocaleString() }} rows were left unapplied.</span>
                    </p>
                </div>
                <div class="grid grid-cols-2 gap-2 text-sm lg:grid-cols-4 xl:grid-cols-7">
                    <button v-for="(label, key) in summaryLabels" :key="key" type="button"
                        class="flex min-w-0 flex-col justify-between gap-2 rounded-lg border px-3 py-2.5 text-left transition-colors hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2"
                        :class="key === 'invalid' && summary.invalid ? 'border-amber-200 bg-amber-50 text-amber-900 hover:bg-amber-100' : ''"
                        @click="selectedCategory = key">
                        <span class="text-xs font-medium">{{ label }}</span>
                        <span class="text-xl font-semibold tabular-nums">{{ countFor(summary, key) }}</span>
                    </button>
                </div>
                <details v-if="summary.issues?.length" :key="batch" :open="summary.import_status === 'rejected'" class="rounded-lg border">
                    <summary class="cursor-pointer rounded-lg bg-muted px-3 py-2.5 text-sm font-medium focus-visible:outline-2 focus-visible:outline-offset-2">Review import issues</summary>
                    <ul class="max-h-80 divide-y overflow-auto px-3 text-sm">
                        <li v-for="issue in summary.issues" :key="issue.row" class="break-words py-2.5">
                            <strong>Row {{ issue.row }}</strong> · {{ issue.message }}
                            <div v-for="(difference, field) in issue.differences" :key="field">
                                {{ field }} · Existing: {{ difference.existing }} · Uploaded: {{ difference.uploaded }}
                            </div>
                        </li>
                    </ul>
                </details>
            </section>

            <p v-if="!removed && !summary" class="text-sm">No student imports yet.</p>
            <OfficialImportSummaryDialog :batch="batch" :metadata="importMetadata" :category="selectedCategory"
                :title="summaryLabels[selectedCategory]" :total="countFor(summary, selectedCategory)"
                @close="selectedCategory = null" />

            <form class="flex flex-wrap items-center gap-2" @submit.prevent="search">
                <Input v-model="filters.search" type="search" placeholder="Search student records" aria-label="Search student records" @change="search" />
                <select v-for="(values, field) in options" :key="field" v-model="filters[field]"
                    @change="changeFilter(field)" :aria-label="headers[field]" class="rounded-md border bg-white px-2 py-2 text-sm">
                    <option :value="undefined">{{ headers[field] }}</option>
                    <option v-for="value in values" :key="value" :value="value">{{ field === 'section' ? 'Section ' + value : value }}</option>
                </select>
                <select v-if="removed" v-model="filters.sort" aria-label="Sort removed records" class="rounded-md border px-2 py-2 text-sm" @change="search">
                    <option value="date">Most recently removed</option>
                    <option value="name">Name A–Z</option>
                </select>
                <a :href="exportHref" class="inline-flex min-h-9 items-center rounded-md border bg-white px-3 text-sm font-medium shadow-sm transition-colors hover:bg-muted">
                    Export Excel
                </a>
            </form>

            <section v-if="!removed" class="flex flex-wrap items-center gap-2 rounded-lg border bg-white px-3 py-2">
                <Button v-if="selectedCount" size="sm" variant="destructive" @click="startBulkDelete">Delete ({{ selectedCount }})</Button>
                <button v-if="selectableIds.length && !allFilteredSelected" type="button" class="text-xs font-medium text-blue-700 underline" @click="selectAllFiltered">
                    Select all {{ selectableIds.length }}
                </button>
                <button v-if="selectedCount" type="button" class="text-xs text-muted-foreground underline" @click="clearSelection">Clear selection</button>
                <span class="ml-auto text-xs text-muted-foreground">{{ selectedCount ? `${selectedCount} selected` : `${records.total} records` }}</span>
            </section>

            <section class="overflow-hidden rounded-xl border bg-white">
                <div class="admin-table-scroll">
                    <table class="w-full min-w-[760px] text-left text-sm">
                        <thead class="border-b bg-slate-200 text-slate-900">
                            <tr>
                                <th v-if="!removed" scope="col" class="w-10 px-3 py-3">
                                    <input type="checkbox" aria-label="Select all on this page" title="Select all on this page"
                                        :checked="allPageSelected" :disabled="!pageIds.length" class="h-4 w-4 accent-blue-600" @change="togglePageSelection" />
                                </th>
                                <th v-for="(label, field) in headers" :key="field" scope="col"
                                    :class="{ 'text-center': field === 'section' }"
                                    class="whitespace-nowrap px-4 py-3 text-xs font-semibold">{{ label }}</th>
                                <th scope="col" class="px-4 py-3 text-xs font-semibold">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="record in records.data" :key="record.id"
                                class="border-b border-slate-200 even:bg-slate-50 last:border-b-0 hover:bg-blue-50">
                                <td v-if="!removed" class="w-10 px-3 py-3">
                                    <input type="checkbox" :aria-label="`Select ${record.full_name}`" :checked="selectedSet.has(record.id)"
                                        class="h-4 w-4 accent-blue-600" @change="toggleSelected(record.id)" />
                                </td>
                                <td v-for="(_, field) in headers" :key="field"
                                    :class="{
                                        'whitespace-nowrap font-mono text-xs text-slate-600': field === 'student_id',
                                        'min-w-40 font-medium text-slate-900': field === 'full_name',
                                        'max-w-56 break-all text-slate-700': field === 'email',
                                        'min-w-44 text-slate-700': field === 'department' || field === 'course',
                                        'whitespace-nowrap': field === 'year_level',
                                        'text-center': field === 'section',
                                    }"
                                    class="px-4 py-3 align-middle leading-snug">
                                    <span v-if="field === 'section'" class="inline-block min-w-7 rounded-md bg-slate-100 px-1.5 py-1 text-xs font-semibold text-slate-700">{{ record[field] }}</span>
                                    <span v-else-if="field === 'email' && !record[field]" class="text-amber-700">Missing email</span>
                                    <template v-else-if="field === 'student_id'">{{ formatStudentIdForDisplay(record[field]) }}</template>
                                    <template v-else>{{ record[field] }}</template>
                                    <span v-if="field === 'full_name' && (removed || record.voter_access_restricted)" class="mt-1 block text-xs text-slate-600">
                                        {{ record.linked_voter_count ? `${record.linked_voter_count} linked account(s) · Access restricted` : 'No linked voter account' }}
                                    </span>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3">
                                    <template v-if="!removed">
                                        <Button size="sm" variant="outline" @click="startEmailEdit(record)">Edit Email</Button>
                                        <Button v-if="record.voter_access_restricted" size="sm" variant="outline" class="ml-2" @click="startRestore(record)">Review voter access</Button>
                                        <Button size="sm" variant="destructive" class="ml-2" @click="startDelete(record)">Delete</Button>
                                    </template>
                                    <template v-else>
                                        <Button size="sm" variant="outline" @click="detail = record">View details</Button>
                                        <Button size="sm" variant="outline" class="ml-2" @click="startRestore(record)">Restore Student</Button>
                                    </template>
                                </td>
                            </tr>
                            <tr v-if="!records.data.length"><td :colspan="Object.keys(headers).length + (removed ? 1 : 2)" class="p-4 text-center">No student records found.</td></tr>
                        </tbody>
                    </table>
                </div>
                <nav class="flex flex-wrap items-center justify-between gap-3 border-t bg-slate-50 px-4 py-2.5 text-sm" aria-label="Student record pages">
                    <span class="tabular-nums text-slate-600">
                        <strong class="font-semibold text-slate-900">{{ records.total.toLocaleString() }}</strong>
                        {{ records.total === 1 ? 'record' : 'records' }}
                        <span aria-hidden="true" class="mx-1 text-slate-400">·</span>
                        Page {{ records.current_page }} of {{ records.last_page }}
                    </span>
                    <div class="flex items-center gap-2">
                        <component v-for="control in [
                            { label: 'Previous', url: records.prev_page_url, arrow: '←' },
                            { label: 'Next', url: records.next_page_url, arrow: '→' },
                        ]" :key="control.label" :is="control.url ? Link : 'span'" :href="control.url || undefined"
                            :aria-disabled="control.url ? undefined : true"
                            class="inline-flex min-h-9 items-center gap-1.5 rounded-md border px-3 font-medium"
                            :class="control.url ? 'bg-white text-slate-700 shadow-sm transition-colors hover:bg-slate-100 focus-visible:ring-2 focus-visible:ring-slate-500' : 'bg-slate-100 text-slate-500'">
                            <span v-if="control.label === 'Previous'" aria-hidden="true">{{ control.arrow }}</span>
                            {{ control.label }}
                            <span v-if="control.label === 'Next'" aria-hidden="true">{{ control.arrow }}</span>
                        </component>
                    </div>
                </nav>
            </section>

            <Dialog :show="!!detail" :title="removed ? 'Removed student details' : 'Student details'" @close="detail = null">
                <dl class="space-y-2 text-sm">
                    <div v-for="(label, field) in headers" :key="field"><dt class="font-semibold">{{ label }}</dt><dd>{{ detail?.[field] }}</dd></div>
                </dl>
                <section v-if="!removed" class="mt-5 border-t pt-4">
                    <h3 class="mb-2 text-sm font-semibold">Email update history</h3>
                    <p v-if="!detail?.email_updates?.length" class="text-sm text-muted-foreground">No manual email updates recorded.</p>
                    <ul v-else class="max-h-56 divide-y overflow-auto rounded-md border text-sm">
                        <li v-for="(change, index) in detail.email_updates" :key="`${change.record_id}-${change.created_at}-${index}`" class="space-y-1 p-3">
                            <p><span class="font-medium">Old:</span> {{ change.old_email || 'None' }}</p>
                            <p><span class="font-medium">New:</span> {{ change.new_email }}</p>
                            <p class="text-xs text-muted-foreground">Updated by {{ change.administrator_name || 'Administrator' }} · {{ change.created_at }}</p>
                        </li>
                    </ul>
                </section>
            </Dialog>
            <Dialog :show="!!emailEdit" title="Update official student email" :description="emailEdit?.full_name" @close="emailEdit = null">
                <form class="space-y-4" @submit.prevent="saveEmail">
                    <p class="text-sm text-muted-foreground">Student ID: <span class="font-mono">{{ emailEdit?.student_id }}</span></p>
                    <div class="space-y-1.5">
                        <label for="official-record-email" class="text-sm font-medium">Email address</label>
                        <Input id="official-record-email" v-model="emailForm.email" type="email" autocomplete="email" required :error="!!emailForm.errors.email" />
                        <p v-if="emailForm.errors.email" role="alert" class="text-sm text-destructive">{{ emailForm.errors.email }}</p>
                    </div>
                    <div class="flex justify-end gap-2">
                        <Button type="button" variant="outline" @click="emailEdit = null">Cancel</Button>
                        <Button type="submit" :disabled="emailForm.processing || !emailForm.email">{{ emailForm.processing ? 'Saving...' : 'Save email' }}</Button>
                    </div>
                </form>
            </Dialog>
            <Dialog :show="!!deleting || pendingBulkIds.length > 0" :title="pendingBulkIds.length ? `Remove ${pendingBulkIds.length} Official Student Records` : 'Remove Official Student Record'" :description="deleting?.full_name" @close="deleting = null; pendingBulkIds = []">
                <form class="space-y-4" @submit.prevent="deleteRecord">
                    <p class="text-sm">This moves {{ pendingBulkIds.length ? `${pendingBulkIds.length} selected records` : 'the record' }} to Removed Student Records. You can restore them later. Type <strong>DELETE</strong> to confirm.</p>
                    <div class="space-y-1.5">
                        <label for="delete-official-record" class="text-sm font-medium">Confirmation</label>
                        <Input id="delete-official-record" v-model="deleteConfirmText" autocomplete="off" placeholder="Type DELETE" :error="!!deleteForm.errors.confirmation" />
                        <p v-if="deleteForm.errors.confirmation" role="alert" class="text-sm text-destructive">{{ deleteForm.errors.confirmation }}</p>
                    </div>
                    <div class="flex justify-end gap-2">
                        <Button type="button" variant="outline" @click="deleting = null">Cancel</Button>
                        <Button type="submit" variant="destructive" :disabled="deleteForm.processing || deleteConfirmText !== 'DELETE'">
                            {{ deleteForm.processing ? 'Removing...' : 'Delete Record' }}
                        </Button>
                    </div>
                </form>
            </Dialog>
            <Dialog :show="!!restoring" :title="restoring?.removed_at ? 'Restore Student' : 'Restore voter access'" @close="restoring = null">
                <p v-if="restoring?.removed_at" class="text-sm">Return {{ restoring.full_name }} to Official Student Records?</p>
                <p v-else class="text-sm">Confirm that {{ restoring?.full_name }} is eligible to regain voter access.</p>
                <label v-if="restoring?.removed_at && absent" class="mt-3 flex gap-2 text-sm">
                    <input v-model="restore.acknowledged" type="checkbox" />
                    I confirm restoration even though this student is absent from the latest authoritative list.
                </label>
                <label v-if="restoring?.removed_at && restoring.linked_voter_count === 1" class="mt-3 flex gap-2 text-sm">
                    <input v-model="restore.restore_access" type="checkbox" />
                    Also restore voter access. I have reviewed the linked account’s eligibility.
                </label>
                <p v-if="restore.errors.restore" role="alert" class="text-sm text-destructive">{{ restore.errors.restore }}</p>
                <div class="mt-4 flex justify-end gap-2">
                    <Button variant="outline" @click="restoring = null">Cancel</Button>
                    <Button :disabled="restore.processing || (restoring?.removed_at && absent && !restore.acknowledged)" @click="restoreStudent">
                        {{ restoring?.removed_at ? 'Restore Student' : 'Restore voter access' }}
                    </Button>
                </div>
            </Dialog>

            <section v-if="!removed && imports.length" class="space-y-2 rounded-xl border bg-white p-4">
                <h2 class="pb-2 font-semibold">Recent import activity</h2>
                <ul class="max-h-96 divide-y overflow-y-auto rounded-lg border text-sm">
                    <li v-for="entry in imports" :key="entry.id">
                        <Link :href="url" :data="{ import: entry.id }"
                            :aria-current="Number(batch) === entry.id ? 'true' : undefined"
                            :class="Number(batch) === entry.id ? 'bg-blue-50' : 'hover:bg-muted'"
                            class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-4 py-3 transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset">
                            <div class="min-w-0">
                                <p class="break-words font-medium">{{ entry.filename }}</p>
                                <p class="mt-1 text-xs text-muted-foreground">
                                    <time :datetime="entry.created_at.replace(' ', 'T')">{{ entry.created_at }}</time>
                                    · Administrator #{{ entry.administrator_id }}
                                </p>
                            </div>
                            <span class="shrink-0 text-xs font-medium text-blue-700">
                                {{ Number(batch) === entry.id ? 'Selected summary' : 'View summary →' }}
                            </span>
                        </Link>
                    </li>
                </ul>
            </section>
        </div>
    </AppLayout>
</template>
