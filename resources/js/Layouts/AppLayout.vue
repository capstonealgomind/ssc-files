<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import VoterInactivityModal from '@/Components/VoterInactivityModal.vue';
import HeaderSearch from '@/Components/HeaderSearch.vue';
import SystemNotificationBell from '@/Components/SystemNotificationBell.vue';
import Dialog from '@/Components/ui/Dialog.vue';
import Button from '@/Components/ui/Button.vue';
import { useVoterInactivityLogout } from '@/composables/useVoterInactivityLogout';
import { useVoterPresenceHeartbeat } from '@/composables/useVoterPresenceHeartbeat';

defineProps({
    mainFlush: {
        type: Boolean,
        default: false,
    },
});

const page = usePage();
const user = computed(() => page.props.auth.user);
const isVoter = computed(() => user.value?.role === 'voter');
const isAdmin = computed(() => user.value?.role === 'admin');
const isCommittee = computed(() => user.value?.role === 'committee');
const showDevSupport = computed(() => isAdmin.value || isCommittee.value);
const developerSupportEmail = 'devs.support@gmail.com';
const emailCopied = ref(false);
let emailCopiedTimeout = null;
const now = ref(new Date());
let clockInterval = null;

const digitalTime = computed(() => {
    const d = now.value;
    let hours = d.getHours();
    const ampm = hours >= 12 ? 'PM' : 'AM';
    hours = hours % 12 || 12;
    const hh = String(hours).padStart(2, '0');
    const mm = String(d.getMinutes()).padStart(2, '0');
    const ss = String(d.getSeconds()).padStart(2, '0');
    return `${hh}:${mm}:${ss} ${ampm}`;
});

const digitalDate = computed(() => {
    return now.value.toLocaleDateString('en-US', {
        weekday: 'short',
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    });
});

async function copyDeveloperEmail() {
    try {
        await navigator.clipboard.writeText(developerSupportEmail);
        emailCopied.value = true;
        if (emailCopiedTimeout) {
            clearTimeout(emailCopiedTimeout);
        }
        emailCopiedTimeout = setTimeout(() => {
            emailCopied.value = false;
            emailCopiedTimeout = null;
        }, 2000);
    } catch {
        emailCopied.value = false;
    }
}

const { showWarning, secondsLeft, confirmStay, isTrackingEnabled } = useVoterInactivityLogout(isVoter);
useVoterPresenceHeartbeat(isVoter);

const showLogoutDialog = ref(false);
const loggingOut = ref(false);

const sidebarOpen = ref(false);
const studentMore = ref(null);
const sidebarCollapsed = ref(false);
const userMenuOpen = ref(false);
const userMenuRef = ref(null);
/** When true, auto layout may change collapse; cleared after manual toggle until next major breakpoint shift. */
const sidebarAutoMode = ref(true);

const DESKTOP_MIN = 1024;
const COLLAPSE_BELOW = 1280;
const EXPAND_ABOVE = 1440;
let lastViewportBand = null;

function viewportWidth() {
    return window.visualViewport?.width ?? window.innerWidth;
}

function viewportBand(width = viewportWidth()) {
    if (width < DESKTOP_MIN) return 'mobile';
    if (width < COLLAPSE_BELOW) return 'narrow';
    if (width < EXPAND_ABOVE) return 'medium';
    return 'wide';
}

function isDesktopViewport() {
    return viewportWidth() >= DESKTOP_MIN;
}

function syncSidebarToViewport() {
    const width = viewportWidth();
    const desktop = width >= DESKTOP_MIN;

    if (!desktop) {
        sidebarOpen.value = false;
        return;
    }

    // Drawer should never stay open once we hit desktop layout.
    sidebarOpen.value = false;
    studentMore.value?.close();

    if (!sidebarAutoMode.value) {
        return;
    }

    if (width < COLLAPSE_BELOW) {
        sidebarCollapsed.value = true;
    } else if (width >= EXPAND_ABOVE) {
        sidebarCollapsed.value = false;
    }
}

function toggleUserMenu() {
    userMenuOpen.value = !userMenuOpen.value;
}

function closeUserMenu() {
    userMenuOpen.value = false;
}

function onDocumentClick(event) {
    if (!userMenuRef.value) return;
    if (!userMenuRef.value.contains(event.target)) {
        closeUserMenu();
    }
}

function toggleSidebar() {
    if (isDesktopViewport()) {
        sidebarAutoMode.value = false;
        sidebarCollapsed.value = !sidebarCollapsed.value;
    } else {
        sidebarOpen.value = !sidebarOpen.value;
    }
}

function onViewportChange() {
    const band = viewportBand();
    if (band !== lastViewportBand) {
        sidebarAutoMode.value = true;
        lastViewportBand = band;
    }
    syncSidebarToViewport();
}

onMounted(() => {
    document.addEventListener('click', onDocumentClick);
    window.addEventListener('resize', onViewportChange);
    window.visualViewport?.addEventListener('resize', onViewportChange);
    window.visualViewport?.addEventListener('scroll', onViewportChange);
    syncSidebarToViewport();
    if (showDevSupport.value) {
        clockInterval = setInterval(() => {
            now.value = new Date();
        }, 1000);
    }
});

onUnmounted(() => {
    document.removeEventListener('click', onDocumentClick);
    window.removeEventListener('resize', onViewportChange);
    window.visualViewport?.removeEventListener('resize', onViewportChange);
    window.visualViewport?.removeEventListener('scroll', onViewportChange);
    if (emailCopiedTimeout) {
        clearTimeout(emailCopiedTimeout);
    }
    if (clockInterval) {
        clearInterval(clockInterval);
        clockInterval = null;
    }
});

const adminMenuItems = [
    {
        title: 'Profile',
        href: '/profile',
        icon: `<svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z" /></svg>`,
    },
    {
        title: 'Audit Logs',
        href: '/audit-logs',
        icon: `<svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>`,
    },
    {
        title: 'Registration Attempts',
        href: '/registration-attempts',
        icon: `<svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z" /></svg>`,
    },
];

const megaphoneIcon = `<svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5.882V19.24a1.76 1.76 0 01-3.417.592l-2.147-6.15M18 13a3 3 0 100-6M5.436 13.683A4.001 4.001 0 017 6h1.832c4.1 0 7.625-1.234 9.168-3v14c-1.543-1.766-5.067-3-9.168-3H7a3.988 3.988 0 01-1.564-.317z" /></svg>`;

const pageIcons = {
    dashboard: `<svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 7a2 2 0 012-2h4a2 2 0 012 2v4a2 2 0 01-2 2H5a2 2 0 01-2-2V7zM13 7a2 2 0 012-2h4a2 2 0 012 2v4a2 2 0 01-2 2h-4a2 2 0 01-2-2V7zM3 15a2 2 0 012-2h4a2 2 0 012 2v2a2 2 0 01-2 2H5a2 2 0 01-2-2v-2zM13 15a2 2 0 012-2h4a2 2 0 012 2v2a2 2 0 01-2 2h-4a2 2 0 01-2-2v-2z" /></svg>`,
    candidates: `<svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z" /></svg>`,
    elections: `<svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>`,
    voters: `<svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z" /></svg>`,
    announcements: megaphoneIcon,
    monitoring: `<svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 013 19.875v-6.75zM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V8.625zM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V4.125z" /></svg>`,
    reports: `<svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z" /></svg>`,
    support: `<svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z" /></svg>`,
    reactivation: `<svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182M15.75 12a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0z" /></svg>`,
};

const committeePageNav = {
    dashboard: { title: 'Dashboard', href: '/dashboard' },
    candidates: { title: 'Candidates', href: '/candidates' },
    elections: { title: 'Elections', href: '/elections' },
    voters: { title: 'Voters', href: '/voters' },
    announcements: { title: 'Announcements', href: '/announcements/manage' },
    monitoring: { title: 'Monitoring', href: '/monitoring' },
    reports: { title: 'Reports', href: '/reports' },
    support: { title: 'Support', href: '/support' },
    reactivation: { title: 'Reactivation Request', href: '/reactivation-requests' },
};

const navItems = computed(() => {
    const items = [];

    if (user.value?.role === 'voter') {
        items.push(
            {
                title: 'Dashboard',
                href: '/dashboard',
                icon: pageIcons.dashboard,
            },
            {
                title: 'Elections',
                href: '/elections',
                icon: pageIcons.elections,
            },
            {
                title: 'My Votes',
                href: '/my-votes',
                icon: `<svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" /></svg>`,
            },
            {
                title: 'Results',
                href: '/results',
                icon: `<svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" /></svg>`,
            },
            {
                title: 'Announcements',
                href: '/announcements',
                icon: megaphoneIcon,
            },
            {
                title: 'Live Standing',
                href: '/live-standing',
                icon: pageIcons.monitoring,
            },
            {
                title: 'Help & Support',
                href: '/help',
                icon: `<svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9.879 7.519c1.171-1.025 3.071-1.025 4.242 0 1.172 1.025 1.172 2.687 0 3.712-.203.179-.43.326-.67.442-.745.361-1.45.999-1.45 1.827v.75M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-9 5.25h.008v.008H12v-.008z" /></svg>`,
            },
            {
                title: 'FAQ',
                href: '/faq',
                icon: `<svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>`,
            },
        );
    }

    if (user.value?.role === 'committee') {
        const allowed = new Set(user.value?.allowed_pages || []);
        Object.entries(committeePageNav).forEach(([key, meta]) => {
            if (!allowed.has(key)) return;
            items.push({
                title: meta.title,
                href: meta.href,
                icon: pageIcons[key],
            });
        });
    }

    if (user.value?.role === 'admin') {
        items.push(
            {
                title: 'Dashboard',
                href: '/dashboard',
                icon: pageIcons.dashboard,
            },
            {
                title: 'Elections',
                href: '/elections',
                icon: pageIcons.elections,
            },
            {
                title: 'Candidates',
                href: '/candidates',
                icon: pageIcons.candidates,
            },
            {
                title: 'Voters',
                href: '/voters',
                icon: pageIcons.voters,
            },
            {
                title: 'Official Student Records',
                href: '/official-student-records',
                icon: `<svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 4h14v16H5zM8 9h8m-8 5h8" /></svg>`,
            },
            {
                title: 'Disabled Accounts',
                href: '/disabled-accounts',
                icon: `<svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636" /></svg>`,
            },
            {
                title: 'Reactivation Request',
                href: '/reactivation-requests',
                icon: pageIcons.reactivation,
            },
            {
                title: 'Support',
                href: '/support',
                icon: pageIcons.support,
            },
            {
                title: 'Announcements',
                href: '/announcements/manage',
                icon: pageIcons.announcements,
            },
            {
                title: 'Monitoring',
                href: '/monitoring',
                icon: pageIcons.monitoring,
            },
            {
                title: 'Reports',
                href: '/reports',
                icon: pageIcons.reports,
            },
            {
                title: 'Accounts',
                href: '/accounts',
                icon: `<svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z" /></svg>`,
            },
            {
                title: 'Permissions',
                href: '/permissions',
                icon: `<svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 5.25a3 3 0 013 3m3 0a6 6 0 01-7.029 5.912c-.563-.097-1.159.026-1.563.43L10.5 17.25H8.25v2.25H6v2.25H2.25v-2.818c0-.597.237-1.17.659-1.591l6.499-6.499c.404-.404.527-1 .43-1.563A6 6 0 1121.75 8.25z" /></svg>`,
            },
            {
                title: 'Settings',
                href: '/settings',
                icon: `<svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.324.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 011.37.49l1.296 2.247a1.125 1.125 0 01-.26 1.431l-1.003.827c-.293.24-.438.613-.431.992a6.759 6.759 0 010 .255c-.007.378.138.75.43.99l1.005.828c.424.35.534.954.26 1.43l-1.298 2.247a1.125 1.125 0 01-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.57 6.57 0 01-.22.128c-.331.183-.581.495-.644.869l-.213 1.28c-.09.543-.56.941-1.11.941h-2.594c-.55 0-1.02-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 01-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 01-1.369-.49l-1.297-2.247a1.125 1.125 0 01.26-1.431l1.004-.827c.292-.24.437-.613-.431-.992a6.932 6.932 0 010-.255c.007-.378-.138-.75-.43-.99l-1.004-.828a1.125 1.125 0 01-.26-1.43l1.297-2.247a1.125 1.125 0 011.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.087.22-.128.332-.183.582-.495.644-.869l.214-1.281z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>`,
            },
            {
                title: 'System',
                href: '/system',
                icon: `<svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 17.25v1.007a3 3 0 01-.879 2.122L7.5 21h9l-.621-.621A3 3 0 0115 18.257V17.25m6-12V15a2.25 2.25 0 01-2.25 2.25H5.25A2.25 2.25 0 013 15V5.25m18 0A2.25 2.25 0 0018.75 3H5.25A2.25 2.25 0 003 5.25m18 0V12a2.25 2.25 0 01-2.25 2.25H5.25A2.25 2.25 0 013 12V5.25" /></svg>`,
            },
        );
    }

    return items;
});

const adminNavGroups = [
    { title: 'Election operations', links: ['/dashboard', '/elections', '/candidates', '/monitoring', '/reports'] },
    { title: 'Student records & support', links: ['/voters', '/official-student-records', '/disabled-accounts', '/reactivation-requests', '/support'] },
    { title: 'Administration', links: ['/announcements/manage', '/accounts', '/permissions', '/settings', '/system'] },
];

const navigation = computed(() => {
    if (!isAdmin.value) return navItems.value;

    return adminNavGroups.flatMap(({ title, links }) => links.filter(href =>
        href !== '/disabled-accounts' || page.props.hasDisabledVoters,
    ).map((href, index) => ({
        ...navItems.value.find((item) => item.href === href),
        groupTitle: index === 0 ? title : null,
    })));
});

function isActive(href) {
    const path = page.url.split(/[?#]/, 1)[0];
    if (isVoter.value && href === '/my-votes' && path.startsWith('/ballot-receipt/')) return true;
    return path === href || path.startsWith(href + '/');
}

const studentPrimaryLinks = ['/dashboard', '/elections', '/my-votes', '/results'];
const studentBottomItems = computed(() => navItems.value.filter(item => studentPrimaryLinks.includes(item.href)));
const studentMoreItems = computed(() => navItems.value.filter(item => !studentPrimaryLinks.includes(item.href)));
const studentMoreActive = computed(() => isActive('/profile') || studentMoreItems.value.some(item => isActive(item.href)));

watch(showWarning, (visible) => {
    if (visible) studentMore.value?.close();
});

function openLogoutDialog() {
    closeUserMenu();
    showLogoutDialog.value = true;
}

function closeLogoutDialog() {
    if (loggingOut.value) {
        return;
    }
    showLogoutDialog.value = false;
}

function confirmLogout() {
    loggingOut.value = true;
    router.post('/logout', {}, {
        onFinish: () => {
            loggingOut.value = false;
        },
    });
}

function getInitials(name) {
    if (!name) return '?';
    return name.split(' ').map((n) => n[0]).slice(0, 2).join('').toUpperCase();
}
</script>

<template>
    <div class="sscevs-app flex h-screen overflow-hidden" :class="{ 'student-portal': isVoter, 'admin-portal': isAdmin }">

        <!-- Mobile overlay -->
        <div
            v-if="sidebarOpen"
            class="fixed inset-0 z-40 lg:hidden"
            style="background-color: rgba(0,0,0,0.4);"
            @click="sidebarOpen = false"
        />

        <!-- Sidebar -->
        <aside
            :class="[
                'sscevs-sidebar fixed inset-y-0 left-0 z-50 flex flex-col shrink-0 transition-[width,transform] duration-300 ease-in-out overflow-hidden',
                'lg:static lg:inset-auto',
                isVoter ? 'max-lg:hidden' : '',
                sidebarOpen ? 'sidebar-drawer-open' : 'sidebar-drawer-closed',
                sidebarCollapsed ? 'sidebar-collapsed' : 'sidebar-expanded',
            ]"
        >
            <!-- Logo / branding -->
            <div class="sidebar-brand-header border-b shrink-0">
                <Link
                    href="/dashboard"
                    class="block transition-all duration-300"
                    :class="sidebarCollapsed ? 'p-2' : 'px-3 sm:px-4 py-3 sm:py-4'"
                >
                    <template v-if="!sidebarCollapsed">
                        <div class="flex items-center justify-center gap-2 sm:gap-3 px-1">
                            <img
                                src="/images/bcc.png"
                                alt="Baao Community College"
                                class="sidebar-brand-logo object-contain"
                            />
                            <img
                                src="/images/ssc.png"
                                alt="Supreme Student Council"
                                class="sidebar-brand-logo object-contain"
                            />
                        </div>
                        <div class="mt-2 sm:mt-3 pt-2 sm:pt-3 border-t sidebar-border text-center px-1">
                            <p class="text-[clamp(0.55rem,1.1vw,0.625rem)] font-semibold uppercase tracking-[0.12em] leading-snug sidebar-text-muted">
                                Baao Community College
                            </p>
                            <p class="text-[clamp(0.75rem,1.6vw,0.875rem)] font-bold mt-1 tracking-tight sidebar-text-brand">
                                SSCEVS
                            </p>
                            <p class="text-[clamp(0.55rem,1.1vw,0.625rem)] mt-0.5 sidebar-text-muted">
                                E-Voting System
                            </p>
                        </div>
                    </template>

                    <template v-else>
                        <div class="flex flex-col items-center gap-2 sm:gap-3">
                            <img
                                src="/images/bcc.png"
                                alt="BCC"
                                class="sidebar-brand-logo-collapsed object-contain"
                            />
                            <img
                                src="/images/ssc.png"
                                alt="SSC"
                                class="sidebar-brand-logo-collapsed object-contain"
                            />
                        </div>
                    </template>
                </Link>
            </div>

            <!-- Navigation -->
            <nav aria-label="Main navigation" class="flex-1 min-h-0 px-1.5 sm:px-2 py-3 sm:py-4 space-y-0.5 sm:space-y-1 overflow-y-auto overflow-x-hidden overscroll-contain">
                <p
                    v-if="!isAdmin"
                    class="mb-2 text-[clamp(0.65rem,1.2vw,0.75rem)] font-medium uppercase tracking-wider whitespace-nowrap transition-all duration-300 overflow-hidden sidebar-text-muted"
                    :class="sidebarCollapsed ? 'px-0 h-0 opacity-0 mb-0' : 'px-2 h-auto opacity-100'"
                >
                    Platform
                </p>

                <template v-for="item in navigation" :key="item.href">
                    <p v-if="item.groupTitle && !sidebarCollapsed" class="admin-nav-heading">
                        {{ item.groupTitle }}
                    </p>
                    <Link
                        :href="item.href"
                        class="sidebar-nav-link sidebar-nav-item flex items-center gap-2.5 sm:gap-3 py-2 text-[clamp(0.75rem,1.4vw,0.875rem)] font-medium rounded-md relative group min-w-0"
                        :class="[
                            isActive(item.href) ? 'sidebar-nav-active' : '',
                            sidebarCollapsed ? 'px-2 sm:px-3 justify-center' : 'px-2.5 sm:px-3',
                        ]"
                        :aria-current="isActive(item.href) ? 'page' : undefined"
                        @click="sidebarOpen = false"
                    >
                        <span class="h-4 w-4 shrink-0" v-html="item.icon" />

                        <span
                            class="min-w-0 truncate transition-all duration-300 overflow-hidden"
                            :class="sidebarCollapsed ? 'w-0 opacity-0' : 'flex-1 opacity-100'"
                        >
                            {{ item.title }}
                        </span>

                        <span
                            v-if="sidebarCollapsed"
                            class="sidebar-tooltip absolute left-full ml-2 px-2 py-1 text-xs font-medium rounded-md whitespace-nowrap pointer-events-none opacity-0 group-hover:opacity-100 transition-opacity z-50 shadow-md"
                        >
                            {{ item.title }}
                        </span>
                    </Link>
                </template>
            </nav>

            <!-- User info at bottom -->
            <div class="border-t sidebar-border p-1.5 sm:p-2 shrink-0 space-y-1.5">
                <div
                    v-if="showDevSupport"
                    class="relative group rounded-md overflow-hidden"
                    :class="sidebarCollapsed ? 'px-1 py-1.5 flex justify-center' : 'px-2 py-2'"
                >
                    <template v-if="!sidebarCollapsed">
                        <p class="text-[clamp(0.6rem,1.1vw,0.7rem)] leading-snug sidebar-text-muted">
                            Having trouble with the system or need maintenance? Contact the developer:
                        </p>
                        <div class="mt-1 flex items-center gap-1 min-w-0">
                            <a
                                :href="`mailto:${developerSupportEmail}`"
                                class="min-w-0 flex-1 text-[clamp(0.65rem,1.2vw,0.75rem)] font-medium truncate sidebar-text-brand hover:underline"
                            >
                                {{ developerSupportEmail }}
                            </a>
                            <button
                                type="button"
                                class="sidebar-nav-link shrink-0 p-1 rounded-md"
                                :title="emailCopied ? 'Copied!' : 'Copy email'"
                                :aria-label="emailCopied ? 'Email copied' : 'Copy developer email'"
                                @click="copyDeveloperEmail"
                            >
                                <svg
                                    v-if="emailCopied"
                                    class="h-3.5 w-3.5"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                    stroke="currentColor"
                                    stroke-width="2"
                                >
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                </svg>
                                <svg
                                    v-else
                                    class="h-3.5 w-3.5"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                    stroke="currentColor"
                                    stroke-width="2"
                                >
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z" />
                                </svg>
                            </button>
                        </div>
                    </template>
                    <template v-else>
                        <button
                            type="button"
                            class="sidebar-nav-link flex items-center justify-center p-1.5 rounded-md"
                            :title="emailCopied ? 'Copied!' : `Copy email: ${developerSupportEmail}`"
                            :aria-label="emailCopied ? 'Email copied' : 'Copy developer email'"
                            @click="copyDeveloperEmail"
                        >
                            <svg
                                v-if="emailCopied"
                                class="h-4 w-4 shrink-0"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke="currentColor"
                                stroke-width="2"
                            >
                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                            </svg>
                            <svg
                                v-else
                                class="h-4 w-4 shrink-0"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke="currentColor"
                                stroke-width="2"
                            >
                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z" />
                            </svg>
                        </button>
                        <span
                            class="sidebar-tooltip absolute left-full ml-2 px-2 py-1.5 text-xs font-medium rounded-md whitespace-nowrap pointer-events-none opacity-0 group-hover:opacity-100 transition-opacity z-50 shadow-md leading-snug"
                        >
                            {{ emailCopied ? 'Copied!' : 'Copy developer email' }}<br>
                            <span class="opacity-70">{{ developerSupportEmail }}</span>
                        </span>
                    </template>
                </div>

                <Link
                    href="/profile"
                    class="sidebar-user-chip flex items-center gap-2 sm:gap-3 py-2 rounded-md overflow-hidden transition-all duration-300 relative group hover:opacity-90 min-w-0"
                    :class="sidebarCollapsed ? 'px-1 justify-center' : 'px-2'"
                    @click="sidebarOpen = false"
                >
                    <div class="sidebar-avatar h-8 w-8 rounded-full overflow-hidden flex items-center justify-center text-xs font-semibold shrink-0">
                        <img
                            v-if="user?.profile_photo_url"
                            :src="user.profile_photo_url"
                            alt=""
                            class="h-full w-full object-cover"
                        />
                        <template v-else>{{ getInitials(user?.name) }}</template>
                    </div>
                    <div
                        class="min-w-0 transition-all duration-300 overflow-hidden"
                        :class="sidebarCollapsed ? 'w-0 opacity-0' : 'flex-1 opacity-100'"
                    >
                        <p class="text-sm font-medium truncate">{{ user?.name }}</p>
                        <p class="text-xs truncate capitalize sidebar-text-muted">{{ user?.role }}</p>
                    </div>

                    <span
                        v-if="sidebarCollapsed"
                        class="sidebar-tooltip absolute left-full ml-2 px-2 py-1.5 text-xs font-medium rounded-md whitespace-nowrap pointer-events-none opacity-0 group-hover:opacity-100 transition-opacity z-50 shadow-md leading-snug"
                    >
                        {{ user?.name }}<br>
                        <span class="opacity-70 capitalize">{{ user?.role }}</span>
                    </span>
                </Link>
            </div>
        </aside>

        <!-- Main content area -->
        <div class="flex flex-col flex-1 min-w-0 overflow-hidden">
            <header class="app-header min-h-14 h-auto border-b flex flex-wrap items-center px-2 sm:px-4 py-1.5 gap-2 sm:gap-3 shrink-0 relative z-40 overflow-visible">

                <button
                    class="app-header-btn p-2 rounded-md transition-colors flex items-center justify-center shrink-0"
                    :class="{ 'max-lg:hidden': isVoter }"
                    style="color: hsl(240 3.8% 46.1%);"
                    :title="sidebarCollapsed ? 'Expand sidebar' : 'Collapse sidebar'"
                    @click="toggleSidebar"
                >
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
                    </svg>
                </button>

                <div class="flex-1 min-w-0 flex items-center gap-2 sm:gap-3 overflow-visible">
                    <div
                        class="min-w-0 overflow-hidden"
                        :class="showDevSupport
                            ? 'max-w-[45%] shrink sm:max-w-none sm:shrink-0'
                            : 'shrink-0 max-w-full'"
                    >
                        <slot name="header" />
                    </div>
                    <HeaderSearch v-if="showDevSupport" />
                </div>

                <div class="flex items-center gap-2 sm:gap-3 min-w-0 shrink-0">
                    <SystemNotificationBell v-if="isAdmin" />
                    <div
                        v-if="showDevSupport"
                        class="app-header-digital-clock shrink-0"
                        :title="`${digitalDate} ${digitalTime}`"
                        aria-live="polite"
                        aria-atomic="true"
                    >
                        <span class="digital-time">{{ digitalTime }}</span>
                        <span class="digital-date hidden sm:inline">{{ digitalDate }}</span>
                    </div>

                    <div
                        v-if="isAdmin"
                        ref="userMenuRef"
                        class="relative min-w-0"
                    >
                        <button
                            type="button"
                            class="flex items-center gap-2 rounded-md px-1 py-1 -mx-1 transition-colors hover:opacity-80 min-w-0"
                            :aria-expanded="userMenuOpen"
                            aria-haspopup="menu"
                            @click.stop="toggleUserMenu"
                        >
                            <div class="h-8 w-8 rounded-full overflow-hidden flex items-center justify-center text-xs font-semibold shrink-0" style="background-color: hsl(240 5.9% 10%); color: hsl(0 0% 98%);">
                                <img
                                    v-if="user?.profile_photo_url"
                                    :src="user.profile_photo_url"
                                    alt=""
                                    class="h-full w-full object-cover"
                                />
                                <template v-else>{{ getInitials(user?.name) }}</template>
                            </div>
                            <span class="hidden md:block text-sm font-medium max-w-[min(10rem,20vw)] truncate" style="color: hsl(240 10% 3.9%);">{{ user?.name }}</span>
                            <svg
                                class="hidden md:block h-4 w-4 shrink-0 transition-transform"
                                :class="userMenuOpen ? 'rotate-180' : ''"
                                style="color: hsl(240 3.8% 46.1%);"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke="currentColor"
                                stroke-width="2"
                            >
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                            </svg>
                        </button>

                        <div
                            v-if="userMenuOpen"
                            role="menu"
                            class="absolute right-0 mt-2 w-[min(14rem,90vw)] rounded-lg border py-1 shadow-lg z-50"
                            style="background-color: hsl(0 0% 100%); border-color: hsl(240 5.9% 90%);"
                        >
                            <Link
                                v-for="item in adminMenuItems"
                                :key="item.href"
                                :href="item.href"
                                role="menuitem"
                                class="flex items-center gap-2.5 px-3 py-2 text-sm transition-colors"
                                style="color: hsl(240 10% 3.9%);"
                                @mouseenter="$event.currentTarget.style.backgroundColor='hsl(240 4.8% 95.9%)'"
                                @mouseleave="$event.currentTarget.style.backgroundColor='transparent'"
                                @click="closeUserMenu"
                            >
                                <span
                                    class="shrink-0"
                                    style="color: hsl(240 3.8% 46.1%);"
                                    v-html="item.icon"
                                />
                                {{ item.title }}
                            </Link>
                        </div>
                    </div>

                    <Link
                        v-else
                        href="/profile"
                        class="flex items-center gap-2 rounded-md px-1 py-1 -mx-1 transition-colors hover:opacity-80 min-w-0"
                    >
                        <div class="h-8 w-8 rounded-full overflow-hidden flex items-center justify-center text-xs font-semibold shrink-0" style="background-color: hsl(240 5.9% 10%); color: hsl(0 0% 98%);">
                            <img
                                v-if="user?.profile_photo_url"
                                :src="user.profile_photo_url"
                                alt=""
                                class="h-full w-full object-cover"
                            />
                            <template v-else>{{ getInitials(user?.name) }}</template>
                        </div>
                        <span class="hidden md:block text-sm font-medium max-w-[min(10rem,20vw)] truncate" style="color: hsl(240 10% 3.9%);">{{ user?.name }}</span>
                    </Link>
                    <button
                        class="app-logout-btn inline-flex items-center gap-1.5 px-2 sm:px-3 py-1.5 text-sm font-medium rounded-md shrink-0"
                        @click="openLogoutDialog"
                    >
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                        </svg>
                        <span class="hidden sm:inline">Log out</span>
                    </button>
                </div>
            </header>

            <main
                class="app-main flex-1 min-h-0 min-w-0"
                :class="mainFlush
                    ? 'p-0 overflow-hidden flex flex-col'
                    : ['overflow-y-auto overflow-x-auto p-3 sm:p-4 lg:p-5', { 'student-page': isVoter, 'admin-page': isAdmin }]"
            >
                <slot />
            </main>

            <nav v-if="isVoter" aria-label="Student navigation" class="student-bottom-nav lg:hidden">
                <Link v-for="item in studentBottomItems" :key="item.href" :href="item.href"
                    class="student-bottom-item" :aria-current="isActive(item.href) ? 'page' : undefined">
                    <span class="student-bottom-icon" aria-hidden="true" v-html="item.icon" />
                    {{ item.href === '/dashboard' ? 'Home' : item.title }}
                </Link>
                <button type="button" class="student-bottom-item" aria-haspopup="dialog" aria-controls="student-more-menu"
                    :class="{ 'student-bottom-active': studentMoreActive }" @click="studentMore?.showModal()">
                    <span class="student-bottom-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="currentColor"><circle cx="5" cy="12" r="1.75" /><circle cx="12" cy="12" r="1.75" /><circle cx="19" cy="12" r="1.75" /></svg>
                    </span>
                    More
                </button>
            </nav>
        </div>

        <dialog v-if="isVoter" id="student-more-menu" ref="studentMore" class="student-more-menu"
            aria-labelledby="student-more-title" @click.self="studentMore?.close()">
            <div class="p-4 sm:p-5">
                <div class="mb-3 flex items-center justify-between gap-4">
                    <h2 id="student-more-title" class="text-lg font-semibold tracking-tight text-slate-950">More</h2>
                    <Button variant="ghost" autofocus @click="studentMore?.close()">Close</Button>
                </div>
                <nav aria-label="More student pages" class="grid gap-1">
                    <Link v-for="item in studentMoreItems" :key="item.href" :href="item.href" class="student-more-link"
                        :aria-current="isActive(item.href) ? 'page' : undefined" @click="studentMore?.close()">
                        <span class="size-5 shrink-0" aria-hidden="true" v-html="item.icon" />
                        {{ item.title }}
                    </Link>
                    <Link href="/profile" class="student-more-link" :aria-current="isActive('/profile') ? 'page' : undefined"
                        @click="studentMore?.close()">
                        <svg class="size-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <circle cx="12" cy="8" r="3" /><path d="M5 20v-2a7 7 0 0 1 14 0v2" />
                        </svg>
                        My Profile
                    </Link>
                </nav>
            </div>
        </dialog>

        <Dialog
            :show="showLogoutDialog"
            title="Log out"
            description="Are you sure you want to log out of SSCEVS?"
            :persistent="loggingOut"
            @close="closeLogoutDialog"
        >
            <p class="text-sm" style="color: hsl(240 3.8% 46.1%);">
                You will need to sign in again to continue.
            </p>
            <template #footer>
                <div class="flex justify-end gap-2">
                    <Button variant="outline" :disabled="loggingOut" @click="closeLogoutDialog">
                        Cancel
                    </Button>
                    <Button variant="destructive" :disabled="loggingOut" @click="confirmLogout">
                        {{ loggingOut ? 'Logging out…' : 'Log out' }}
                    </Button>
                </div>
            </template>
        </Dialog>

        <VoterInactivityModal
            v-if="isVoter && isTrackingEnabled"
            :show="showWarning"
            :seconds-left="secondsLeft"
            @confirm="confirmStay"
        />
    </div>
</template>
