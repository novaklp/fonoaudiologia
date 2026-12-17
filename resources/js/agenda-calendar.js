import { Calendar } from '@fullcalendar/core';
import dayGridPlugin from '@fullcalendar/daygrid';
import timeGridPlugin from '@fullcalendar/timegrid';
import listPlugin from '@fullcalendar/list';
import interactionPlugin from '@fullcalendar/interaction';
import esLocale from '@fullcalendar/core/locales/es';

function toLocalYmd(date) {
    const y = date.getFullYear();
    const m = String(date.getMonth() + 1).padStart(2, '0');
    const d = String(date.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
}

function toRoundedHm(date) {
    const h = String(date.getHours()).padStart(2, '0');
    const m = String(Math.floor(date.getMinutes() / 15) * 15).padStart(2, '0');
    return `${h}:${m}`;
}

function mapViewMode(mode, isMobile) {
    if (mode === 'day') return 'timeGridDay';
    if (mode === 'month') return 'dayGridMonth';
    if (mode === 'list') return 'listWeek';
    return isMobile ? 'listWeek' : 'timeGridWeek';
}

window.initAgendaCalendar = function initAgendaCalendar(el, config) {
    if (!el) return;
    if (el._fcCalendar) {
        el._fcCalendar.destroy();
    }

    let clinic = config.clinic || '';
    let syncing = false;
    const isMobile = window.matchMedia('(max-width: 767.98px)').matches;
    const initialView = mapViewMode(config.viewMode || 'week', isMobile);

    const getWire = () => {
        const root = el.closest('[wire\\:id]');
        return root && window.Livewire ? window.Livewire.find(root.getAttribute('wire:id')) : null;
    };

    const calendar = new Calendar(el, {
        plugins: [dayGridPlugin, timeGridPlugin, listPlugin, interactionPlugin],
        locale: esLocale,
        initialView,
        initialDate: config.anchorDate || undefined,
        headerToolbar: false,
        firstDay: 1,
        allDaySlot: false,
        slotMinTime: '07:30:00',
        slotMaxTime: '21:00:00',
        slotDuration: '00:15:00',
        slotLabelInterval: '00:30:00',
        slotLabelFormat: { hour: '2-digit', minute: '2-digit', hour12: false },
        eventTimeFormat: { hour: '2-digit', minute: '2-digit', hour12: false },
        nowIndicator: true,
        expandRows: true,
        stickyHeaderDates: true,
        height: 'auto',
        dayMaxEvents: 4,
        moreLinkClick: (info) => {
            const wire = getWire();
            if (wire) {
                wire.call('openDay', toLocalYmd(info.date));
            }
            return 'none';
        },
        events: async (info, successCallback, failureCallback) => {
            try {
                const params = new URLSearchParams({
                    start: toLocalYmd(info.start),
                    end: toLocalYmd(info.end),
                });
                if (clinic) {
                    params.set('clinic', String(clinic));
                }
                const response = await fetch(`${config.feedUrl}?${params.toString()}`, {
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json' },
                });
                if (!response.ok) {
                    throw new Error(`HTTP ${response.status}`);
                }
                const payload = await response.json();
                successCallback(Array.isArray(payload) ? payload : []);
            } catch (error) {
                failureCallback(error);
            }
        },
        eventContent: (arg) => {
            const props = arg.event.extendedProps || {};
            const wrap = document.createElement('div');
            wrap.className = 'fc-agenda-card';

            const head = document.createElement('div');
            head.className = 'fc-agenda-head';

            const timeSpan = document.createElement('span');
            timeSpan.className = 'fc-agenda-time';
            timeSpan.textContent = `${props.start_hm || arg.timeText}–${props.end_hm || ''}`;
            head.appendChild(timeSpan);

            if (props.clinic_name) {
                const clinicSpan = document.createElement('span');
                clinicSpan.className = 'fc-agenda-clinic';
                clinicSpan.textContent = props.clinic_name;
                head.appendChild(clinicSpan);
            }

            const titleEl = document.createElement('div');
            titleEl.className = 'fc-agenda-title';
            titleEl.textContent = arg.event.title || '';

            const statusEl = document.createElement('div');
            statusEl.className = 'fc-agenda-status';
            statusEl.textContent = props.status_label || '';

            wrap.appendChild(head);
            wrap.appendChild(titleEl);
            wrap.appendChild(statusEl);

            if (props.note) {
                const noteEl = document.createElement('div');
                noteEl.className = 'fc-agenda-note';
                noteEl.textContent = props.note;
                wrap.appendChild(noteEl);
            }

            return { domNodes: [wrap] };
        },
        eventDidMount: (info) => {
            const props = info.event.extendedProps || {};
            const parts = [
                `${props.start_hm || ''}–${props.end_hm || ''}`,
                info.event.title || '',
                props.clinic_name || '',
                props.status_label || '',
                props.note || '',
            ].filter(Boolean);
            info.el.setAttribute('title', parts.join(' · '));
            info.el.setAttribute('tabindex', '0');
            info.el.setAttribute('role', 'button');
            info.el.setAttribute('aria-label', parts.join(', '));
        },
        eventClick: (info) => {
            info.jsEvent.preventDefault();
            const wire = getWire();
            if (!wire) return;
            const props = info.event.extendedProps || {};
            if (props.kind === 'slot' && props.schedule_id && props.date) {
                wire.call('inspectSlot', Number(props.schedule_id), String(props.date));
            } else if (props.event_id) {
                wire.call('inspectEvent', Number(props.event_id));
            }
        },
        dateClick: (info) => {
            const wire = getWire();
            if (!wire) return;
            const dateStr = toLocalYmd(info.date);
            if (info.allDay) {
                wire.call('openDay', dateStr);
                return;
            }
            if (!config.canCreate) return;
            wire.call('openEmptySlot', dateStr, toRoundedHm(info.date));
        },
        datesSet: (info) => {
            if (syncing) return;
            const wire = getWire();
            if (!wire) return;
            const focusDate = info.view.type === 'dayGridMonth'
                ? toLocalYmd(info.view.currentStart)
                : toLocalYmd(info.start);
            wire.call('syncCalendarDate', focusDate, info.view.type);
        },
    });

    calendar.render();
    el._fcCalendar = calendar;
    window.dispatchEvent(new CustomEvent('agenda-fc-ready'));

    const onUpdated = () => {
        if (!el.isConnected) return;
        calendar.refetchEvents();
    };
    const onFilterChanged = (e) => {
        if (!el.isConnected) return;
        clinic = e.detail && typeof e.detail.clinic !== 'undefined' ? String(e.detail.clinic || '') : '';
        calendar.refetchEvents();
    };
    const onSetView = (e) => {
        if (!el.isConnected || !e.detail?.view) return;
        syncing = true;
        try {
            calendar.changeView(e.detail.view, e.detail.date || undefined);
        } finally {
            syncing = false;
        }
    };
    const onGoto = (e) => {
        if (!el.isConnected || !e.detail?.date) return;
        syncing = true;
        try {
            calendar.gotoDate(e.detail.date);
        } finally {
            syncing = false;
        }
    };

    window.addEventListener('agenda-updated', onUpdated);
    window.addEventListener('agenda-filter-changed', onFilterChanged);
    window.addEventListener('agenda-set-view', onSetView);
    window.addEventListener('agenda-goto', onGoto);
};
