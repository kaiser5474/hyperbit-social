<x-layouts.app :title="__('Calendar')">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex items-center justify-between mb-6">
            <div>
                <h1 class="text-2xl font-bold text-gray-900">{{ __('Calendar') }}</h1>
                <p class="text-gray-600">{{ __('View your scheduled and published posts.') }}</p>
            </div>
            <a href="{{ route('posts.create') }}" class="inline-flex items-center px-4 py-2 bg-indigo-600 text-white font-medium rounded-lg hover:bg-indigo-700 transition">
                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6" />
                </svg>
                {{ __('Create Post') }}
            </a>
        </div>

        <div class="hb-cal-toolbar">
            <div class="hb-legend" role="group" aria-label="{{ __('Filter by status') }}">
                @foreach([
                    'scheduled' => __('Status: scheduled'),
                    'publishing' => __('Status: publishing'),
                    'published' => __('Status: published'),
                    'failed' => __('Status: failed'),
                ] as $status => $label)
                    <button type="button" class="hb-chip hb-chip-{{ $status }}" data-status="{{ $status }}" aria-pressed="true">
                        <span class="hb-chip-dot"></span>{{ $label }}
                    </button>
                @endforeach
            </div>

            <label class="hb-channel-filter">
                <span>{{ __('Account') }}</span>
                <select id="hb-channel-filter">
                    <option value="">{{ __('All accounts') }}</option>
                    @foreach($accounts as $account)
                        <option value="{{ $account->id }}">{{ $account->platform_name }} · {{ match ($account->platform) {
                            'facebook_page' => 'Facebook',
                            'instagram_business' => 'Instagram',
                            'youtube' => 'YouTube',
                            'threads' => 'Threads',
                            default => $account->platform,
                        } }}</option>
                    @endforeach
                </select>
            </label>
        </div>

        <div class="bg-white rounded-xl border border-gray-200 p-4 sm:p-6">
            <div id="calendar"></div>
        </div>
    </div>

    <style>
        .hb-cal-toolbar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 16px; }
        .hb-legend { display: flex; flex-wrap: wrap; gap: 8px; }
        .hb-chip { display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; border-radius: 999px; font-size: 13px; font-weight: 500; border: 1px solid; cursor: pointer; transition: opacity .15s, background .15s; background: var(--soft); border-color: var(--line); color: var(--ink); }
        .hb-chip[aria-pressed="false"] { opacity: .45; background: #fff; text-decoration: line-through; }
        .hb-chip-dot { width: 8px; height: 8px; border-radius: 999px; background: var(--main); }
        .hb-channel-filter { display: inline-flex; align-items: center; gap: 8px; font-size: 13px; color: #4b5563; }
        .hb-channel-filter select { border: 1px solid #d1d5db; border-radius: 8px; padding: 6px 32px 6px 10px; font-size: 13px; background-color: #fff; max-width: 280px; }

        /* Status palette, shared by chips and events */
        .hb-chip-scheduled, .hb-status-scheduled { --main: #2563eb; --soft: #eff6ff; --line: #bfdbfe; --ink: #1e3a8a; }
        .hb-chip-publishing, .hb-status-publishing { --main: #d97706; --soft: #fffbeb; --line: #fde68a; --ink: #78350f; }
        .hb-chip-published, .hb-status-published { --main: #16a34a; --soft: #f0fdf4; --line: #bbf7d0; --ink: #14532d; }
        .hb-chip-failed, .hb-status-failed { --main: #dc2626; --soft: #fef2f2; --line: #fecaca; --ink: #7f1d1d; }

        /* FullCalendar look */
        #calendar { --fc-border-color: #e5e7eb; --fc-today-bg-color: #eef2ff; --fc-page-bg-color: #fff; --fc-neutral-bg-color: #f9fafb; font-size: 13px; }
        #calendar .fc-toolbar-title { font-size: 20px; font-weight: 600; color: #111827; }
        #calendar .fc-toolbar-title::first-letter { text-transform: uppercase; }
        #calendar .fc-button { background: #fff; border: 1px solid #d1d5db; color: #374151; font-weight: 500; text-transform: capitalize; box-shadow: none; }
        #calendar .fc-button:hover { background: #f3f4f6; color: #111827; }
        #calendar .fc-button-primary:not(:disabled).fc-button-active, #calendar .fc-button-primary:not(:disabled):active { background: #4f46e5; border-color: #4f46e5; color: #fff; }
        #calendar .fc-button:focus { box-shadow: 0 0 0 2px #c7d2fe; }
        #calendar .fc-col-header-cell-cushion { color: #6b7280; font-weight: 600; text-transform: capitalize; padding: 8px 4px; }
        #calendar .fc-daygrid-day-number { color: #374151; font-weight: 500; }
        #calendar .fc-day-today .fc-daygrid-day-number { background: #4f46e5; color: #fff; border-radius: 999px; min-width: 26px; text-align: center; margin: 4px; padding: 2px 6px; }
        #calendar a { text-decoration: none; }

        #calendar .hb-event { background: var(--soft) !important; border: 0 !important; border-left: 3px solid var(--main) !important; border-radius: 6px; margin: 1px 4px 3px !important; padding: 0 !important; cursor: pointer; }
        #calendar .hb-event:hover { filter: brightness(.97); box-shadow: 0 1px 3px rgba(0,0,0,.12); }
        #calendar .fc-list-event.hb-event { background: transparent !important; border-left: 0 !important; }
        #calendar .fc-list-event.hb-event:hover td { background: var(--soft); }
        #calendar .fc-list-event-dot { border-color: var(--main); }

        .hb-ev { display: flex; align-items: center; gap: 4px; padding: 3px 6px; min-width: 0; color: var(--ink); line-height: 1.3; }
        .hb-ev-time { font-weight: 600; font-variant-numeric: tabular-nums; flex: none; }
        .hb-ev-status { flex: none; display: inline-flex; color: var(--main); }
        .hb-ev-icons { flex: none; display: inline-flex; gap: 2px; }
        .hb-ev-icons svg, .hb-ev-status svg { width: 13px; height: 13px; }
        .hb-ev-text { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; min-width: 0; color: #1f2937; }
        .hb-ev-stack { display: block; padding: 4px 6px; color: var(--ink); white-space: normal; }
        .hb-ev-stack .hb-ev-row { display: flex; align-items: center; gap: 4px; margin-bottom: 2px; }
        .hb-ev-stack .hb-ev-text { white-space: normal; display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; }
        .hb-ev-stack.hb-ev-month .hb-ev-text { -webkit-line-clamp: 2; font-size: 12px; }
        .hb-ev-accounts { color: #4b5563; font-size: 12px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        #calendar .fc-timegrid-event.hb-event { overflow: hidden; }
        #calendar .fc-timegrid-event .hb-ev-text { display: block; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; font-size: 12px; }

        .hb-list { display: flex; flex-direction: column; gap: 6px; padding: 2px 0; }
        .hb-list-top { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; }
        .hb-pill { display: inline-flex; align-items: center; gap: 4px; font-size: 12px; font-weight: 600; padding: 2px 8px; border-radius: 999px; background: var(--soft); color: var(--ink); border: 1px solid var(--line); }
        .hb-pill svg { width: 12px; height: 12px; color: var(--main); }
        .hb-account { display: inline-flex; align-items: center; gap: 4px; font-size: 12px; color: #374151; background: #f3f4f6; border-radius: 999px; padding: 2px 8px; }
        .hb-account svg { width: 12px; height: 12px; }
        .hb-account.hb-account-failed { background: #fef2f2; color: #991b1b; }
        .hb-list-text { color: #111827; white-space: normal; }
    </style>

    <link href="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.11/index.global.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.11/index.global.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const allEvents = @json($posts);

            const PLATFORM = {
                facebook_page: { label: 'Facebook', color: '#1877f2', path: 'M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z' },
                instagram_business: { label: 'Instagram', color: '#e1306c', path: 'M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zM12 0C8.741 0 8.333.014 7.053.072 2.695.272.273 2.69.073 7.052.014 8.333 0 8.741 0 12c0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98C8.333 23.986 8.741 24 12 24c3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98C15.668.014 15.259 0 12 0zm0 5.838a6.162 6.162 0 100 12.324 6.162 6.162 0 000-12.324zM12 16a4 4 0 110-8 4 4 0 010 8zm6.406-11.845a1.44 1.44 0 100 2.881 1.44 1.44 0 000-2.881z' },
                youtube: { label: 'YouTube', color: '#ff0000', path: 'M23.498 6.186a3.016 3.016 0 0 0-2.122-2.136C19.505 3.545 12 3.545 12 3.545s-7.505 0-9.377.505A3.017 3.017 0 0 0 .502 6.186C0 8.07 0 12 0 12s0 3.93.502 5.814a3.016 3.016 0 0 0 2.122 2.136c1.871.505 9.376.505 9.376.505s7.505 0 9.377-.505a3.015 3.015 0 0 0 2.122-2.136C24 15.93 24 12 24 12s0-3.93-.502-5.814zM9.545 15.568V8.432L15.818 12l-6.273 3.568z' },
                threads: { label: 'Threads', color: '#111827', path: 'M12 0C5.373 0 0 5.373 0 12s5.373 12 12 12 12-5.373 12-12S18.627 0 12 0zm0 4a8 8 0 110 16 8 8 0 010-16z' },
            };

            const STATUS_ICON = {
                scheduled: 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z',
                publishing: 'M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15',
                published: 'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z',
                failed: 'M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z',
            };

            const SVG_NS = 'http://www.w3.org/2000/svg';

            function el(tag, className, text) {
                const node = document.createElement(tag);
                if (className) node.className = className;
                if (text !== undefined) node.textContent = text;
                return node;
            }

            function platformIcon(platform) {
                const info = PLATFORM[platform] || { label: platform, color: '#6b7280', path: STATUS_ICON.scheduled };
                const svg = document.createElementNS(SVG_NS, 'svg');
                svg.setAttribute('viewBox', '0 0 24 24');
                svg.setAttribute('fill', info.color);
                svg.setAttribute('aria-label', info.label);
                const path = document.createElementNS(SVG_NS, 'path');
                path.setAttribute('d', info.path);
                svg.appendChild(path);
                return svg;
            }

            function statusIcon(status) {
                const svg = document.createElementNS(SVG_NS, 'svg');
                svg.setAttribute('viewBox', '0 0 24 24');
                svg.setAttribute('fill', 'none');
                svg.setAttribute('stroke', 'currentColor');
                svg.setAttribute('stroke-width', '2.2');
                const path = document.createElementNS(SVG_NS, 'path');
                path.setAttribute('stroke-linecap', 'round');
                path.setAttribute('stroke-linejoin', 'round');
                path.setAttribute('d', STATUS_ICON[status] || STATUS_ICON.scheduled);
                svg.appendChild(path);
                return svg;
            }

            function uniquePlatforms(channels) {
                return [...new Set(channels.map(c => c.platform))];
            }

            function tooltip(event) {
                const p = event.extendedProps;
                const accounts = p.channels.map(c => (PLATFORM[c.platform]?.label || c.platform) + ': ' + c.name).join('\n');
                return p.statusLabel + '\n' + accounts + '\n\n' + p.content;
            }

            function renderCompact(arg, showAccounts) {
                const p = arg.event.extendedProps;
                const wrap = el('div', 'hb-ev-stack' + (showAccounts ? '' : ' hb-ev-month'));
                const row = el('div', 'hb-ev-row');

                const status = el('span', 'hb-ev-status');
                status.appendChild(statusIcon(p.status));
                row.appendChild(status);
                if (arg.timeText) row.appendChild(el('span', 'hb-ev-time', arg.timeText));

                const icons = el('span', 'hb-ev-icons');
                uniquePlatforms(p.channels).forEach(pl => icons.appendChild(platformIcon(pl)));
                row.appendChild(icons);

                wrap.appendChild(row);
                if (showAccounts && p.channels.length) {
                    wrap.appendChild(el('div', 'hb-ev-accounts', p.channels.map(c => c.name).join(', ')));
                }
                wrap.appendChild(el('div', 'hb-ev-text', arg.event.title));
                return wrap;
            }

            function renderList(arg) {
                const p = arg.event.extendedProps;
                const wrap = el('div', 'hb-list');
                const top = el('div', 'hb-list-top');

                const pill = el('span', 'hb-pill');
                pill.appendChild(statusIcon(p.status));
                pill.appendChild(document.createTextNode(p.statusLabel));
                top.appendChild(pill);

                p.channels.forEach(c => {
                    const chip = el('span', 'hb-account' + (c.status === 'failed' ? ' hb-account-failed' : ''));
                    chip.appendChild(platformIcon(c.platform));
                    chip.appendChild(document.createTextNode(c.name));
                    top.appendChild(chip);
                });

                wrap.appendChild(top);
                wrap.appendChild(el('div', 'hb-list-text', p.content));
                return wrap;
            }

            const hiddenStatuses = new Set();
            let channelFilter = '';

            function visibleEvents() {
                return allEvents.filter(e => {
                    const p = e.extendedProps;
                    if (hiddenStatuses.has(p.status)) return false;
                    if (channelFilter && !p.channels.some(c => String(c.id) === channelFilter)) return false;
                    return true;
                });
            }

            const calendar = new FullCalendar.Calendar(document.getElementById('calendar'), {
                initialView: window.innerWidth < 768 ? 'listWeek' : 'dayGridMonth',
                headerToolbar: {
                    left: 'prev,next today',
                    center: 'title',
                    right: 'dayGridMonth,timeGridWeek,listMonth'
                },
                buttonText: {
                    today: @json(__('Today')),
                    month: @json(__('Month')),
                    week: @json(__('Week')),
                    list: @json(__('List')),
                },
                noEventsText: @json(__('No posts in this period.')),
                moreLinkText: n => '+' + n + ' ' + @json(__('more')),
                locale: '{{ app()->getLocale() }}',
                firstDay: 1,
                height: 'auto',
                dayMaxEvents: 3,
                nowIndicator: true,
                eventDisplay: 'block',
                allDaySlot: false,
                eventMinHeight: 72,
                slotEventOverlap: false,
                scrollTime: '07:00:00',
                expandRows: true,
                eventTimeFormat: { hour: '2-digit', minute: '2-digit', hour12: false },
                events: (info, success) => success(visibleEvents()),
                eventContent: arg => {
                    const type = arg.view.type;
                    const node = type.startsWith('list')
                        ? renderList(arg)
                        : renderCompact(arg, type.startsWith('timeGrid'));
                    return { domNodes: [node] };
                },
                eventDidMount: info => { info.el.title = tooltip(info.event); },
            });
            calendar.render();

            document.querySelectorAll('.hb-chip').forEach(chip => {
                chip.addEventListener('click', () => {
                    const status = chip.dataset.status;
                    const on = chip.getAttribute('aria-pressed') === 'true';
                    chip.setAttribute('aria-pressed', on ? 'false' : 'true');
                    on ? hiddenStatuses.add(status) : hiddenStatuses.delete(status);
                    calendar.refetchEvents();
                });
            });

            document.getElementById('hb-channel-filter').addEventListener('change', e => {
                channelFilter = e.target.value;
                calendar.refetchEvents();
            });
        });
    </script>
</x-layouts.app>
