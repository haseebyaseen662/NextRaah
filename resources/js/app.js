//
// NextRaah front-end entry point.
//
import Alpine from 'alpinejs';

window.Alpine = Alpine;

const initialQuery = new URLSearchParams(window.location.search).get('q') || '';

Alpine.store('shell', {
    query: initialQuery,
    debouncedQuery: initialQuery,
    _debounceTimer: null,

    setQuery(value) {
        this.query = value;
        clearTimeout(this._debounceTimer);
        this._debounceTimer = setTimeout(() => {
            this.debouncedQuery = this.query;
        }, 250);
    },
});

const STATUS_STYLES = {
    live: 'success',
    open: 'info',
    upcoming: 'warning',
    closed: 'muted',
};

function readDashboardData() {
    const el = document.getElementById('dashboard-data');
    if (!el) {
        return null;
    }

    try {
        return JSON.parse(el.textContent || '{}');
    } catch {
        return null;
    }
}

function readAppShellData() {
    const el = document.getElementById('app-shell-data');
    if (!el) {
        return null;
    }

    try {
        return JSON.parse(el.textContent || '{}');
    } catch {
        return null;
    }
}

Alpine.data('appShell', () => {
    const boot = readAppShellData() || {
        dashboardUrl: '/dashboard',
        markReadUrlTemplate: '/alerts/__ID__/read',
        alerts: [],
        unreadCount: 0,
    };

    return {
        sidebarOpen: false,
        alertsOpen: false,
        profileOpen: false,
        dashboardUrl: boot.dashboardUrl,
        markReadUrlTemplate: boot.markReadUrlTemplate,
        alerts: boot.alerts || [],
        unreadCount: Number(boot.unreadCount || 0),

        closeSidebar() {
            this.sidebarOpen = false;
        },

        closeProfile() {
            this.profileOpen = false;
        },

        toggleAlerts() {
            this.profileOpen = false;
            this.alertsOpen = !this.alertsOpen;
        },

        toggleProfile() {
            this.alertsOpen = false;
            this.profileOpen = !this.profileOpen;
        },

        markReadUrl(id) {
            return String(this.markReadUrlTemplate).replace('__ID__', String(id));
        },

        syncUnreadCount() {
            this.unreadCount = this.alerts.filter((item) => item.unread).length;
        },

        async markAlertRead(alert) {
            if (!alert || !alert.unread) {
                return;
            }

            alert.unread = false;
            this.syncUnreadCount();

            try {
                const token = document.querySelector('meta[name="csrf-token"]')?.content;
                const response = await fetch(this.markReadUrl(alert.id), {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        ...(token ? { 'X-CSRF-TOKEN': token } : {}),
                    },
                    credentials: 'same-origin',
                });

                if (response.ok) {
                    const data = await response.json();
                    if (typeof data.unread_count === 'number') {
                        // Never show a higher badge than unread items still in the dropdown.
                        this.unreadCount = Math.min(data.unread_count, this.alerts.filter((item) => item.unread).length);
                    }
                }
            } catch {
                // Keep optimistic UI; next page load reconciles.
            }
        },

        async openAlert(alert) {
            await this.markAlertRead(alert);
            this.alertsOpen = false;
            window.location.href = alert.href;
        },

        submitSearch() {
            const path = window.location.pathname.replace(/\/$/, '') || '/';
            const dashPath = new URL(this.dashboardUrl, window.location.origin).pathname.replace(/\/$/, '') || '/';
            if (path === dashPath) {
                return;
            }

            const q = (Alpine.store('shell')?.query || '').trim();
            window.location.href = q
                ? `${this.dashboardUrl}?q=${encodeURIComponent(q)}`
                : this.dashboardUrl;
        },
    };
});

Alpine.data('dashboardRefresh', () => {
    const boot = readDashboardData() || {
        universities: [],
        summary: {},
        upcoming: [],
        today: new Date().toISOString().slice(0, 10),
        refreshUrl: '/dashboard/refresh',
        datesUrl: '/dates',
    };

    return {
        refreshUrl: boot.refreshUrl,
        datesUrl: boot.datesUrl,
        today: boot.today,
        universities: boot.universities || [],
        summary: boot.summary || {},
        visibleUniversities: boot.universities || [],
        upcomingEvents: boot.upcoming || [],
        live: false,
        refreshing: false,
        statusLine: '',
        alertMessage: '',

        init() {
            this.applyFilters();
            this.live = true;

            const ssr = document.getElementById('dashboard-ssr');
            if (ssr) {
                ssr.remove();
            }

            this.$watch(
                () => Alpine.store('shell').debouncedQuery,
                () => this.applyFilters(),
            );
        },

        applyFilters() {
            const q = (Alpine.store('shell')?.debouncedQuery || '').trim().toLowerCase();

            if (!q) {
                this.visibleUniversities = this.universities;
            } else {
                this.visibleUniversities = this.universities
                    .map((university) => {
                        const nameHit =
                            (university.name || '').toLowerCase().includes(q) ||
                            (university.test_name || '').toLowerCase().includes(q);
                        const events = (university.events || []).filter((event) =>
                            (event.title || '').toLowerCase().includes(q),
                        );

                        if (!nameHit && events.length === 0) {
                            return null;
                        }

                        if (nameHit) {
                            return university;
                        }

                        return {
                            ...university,
                            events,
                            events_count: events.length,
                        };
                    })
                    .filter(Boolean);
            }

            const items = [];
            this.visibleUniversities.forEach((university) => {
                (university.events || []).forEach((event) => {
                    if (!event.event_date || event.event_date < this.today) {
                        return;
                    }

                    items.push({
                        ...event,
                        university_name: university.name,
                        university_initials: university.initials,
                    });
                });
            });

            this.upcomingEvents = items.sort((a, b) => a.event_date.localeCompare(b.event_date));
        },

        badgeClass(variant) {
            const map = {
                default: 'border-transparent bg-primary text-primary-foreground',
                secondary: 'border-transparent bg-secondary text-secondary-foreground',
                success: 'border-transparent bg-emerald-100 text-emerald-800',
                warning: 'border-transparent bg-amber-100 text-amber-800',
                info: 'border-transparent bg-orange-100 text-orange-800',
                danger: 'border-transparent bg-rose-100 text-rose-800',
                muted: 'border-transparent bg-muted text-muted-foreground',
            };
            return map[variant] || map.muted;
        },

        statusBadge(status) {
            return this.badgeClass(STATUS_STYLES[status] || 'muted');
        },

        formatDueLabel(event) {
            if (!event.event_date) {
                return 'Date TBA';
            }

            if (event.date_day && event.date_month) {
                return `${event.date_day} ${event.date_month}${event.date_year ? ' ' + event.date_year : ''}`;
            }

            return event.event_date;
        },

        async refresh({ quiet = false } = {}) {
            if (this.refreshing) {
                return;
            }

            this.refreshing = true;
            if (!quiet) {
                this.alertMessage = '';
                this.statusLine = 'Refreshing results…';
            }

            let payload = null;

            try {
                const response = await fetch(this.refreshUrl, {
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                });

                if (!response.ok) {
                    throw new Error('Refresh failed');
                }

                payload = await response.json();
            } catch {
                payload = null;
            }

            if (payload) {
                this.universities = payload.universities || [];
                this.summary = payload.summary || this.summary;
                if (payload.today) {
                    this.today = payload.today;
                }
                if (!quiet) {
                    this.alertMessage = payload.message || 'Results updated.';
                }
                this.applyFilters();
            } else if (!quiet) {
                this.alertMessage = 'Could not refresh right now. Try again shortly.';
            }

            this.refreshing = false;
            this.statusLine = '';
        },
    };
});

Alpine.start();

if (document.getElementById('admissions-dashboard')) {
    import('./admissions-dashboard.js').then((mod) => {
        mod.initAdmissionDashboard(document.getElementById('admissions-dashboard'));
    });
}
