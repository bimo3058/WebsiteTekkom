@once
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
<style>
    /* Styling Flatpickr untuk mengikuti tema desain */
    .flatpickr-calendar {
        z-index: 10050 !important;
        max-width: calc(100vw - 24px);
        width: 340px !important;
        padding-right: 12px !important;
        box-shadow: 0 8px 24px rgba(11, 38, 110, 0.12) !important;
        border: 1px solid #DFE1E7 !important;
        border-radius: 12px !important;
        font-family: inherit !important;
        padding-left: 8px !important;
        padding-bottom: 8px !important;
    }

    .flatpickr-days {
        width: 320px !important;
    }

    .dayContainer {
        width: 320px !important;
        min-width: 320px !important;
        max-width: 320px !important;
    }

    .flatpickr-calendar.hasTime .flatpickr-time {
        border-top: 1px solid #DFE1E7 !important;
        margin-top: 8px;
    }

    .flatpickr-months {
        margin-bottom: 8px !important;
    }

    .flatpickr-current-month {
        font-size: 14px !important;
        padding-top: 0px !important;
        display: flex !important;
        align-items: center !important;
        justify-content: center !important;
    }

    .flatpickr-current-month .flatpickr-monthDropdown-months {
        display: none !important;
    }

    .flatpickr-current-month .cur-month {
        font-size: 14px !important;
        font-weight: 600 !important;
        color: #353849 !important;
        padding-top: 0px !important;
        cursor: pointer;
    }

    .flatpickr-current-month .cur-month:hover {
        color: #0B266E !important;
    }

    .custom-month-dropdown {
        position: absolute;
        background: #fff;
        border: 1px solid #DFE1E7;
        border-radius: 12px;
        box-shadow: 0 8px 24px rgba(11, 38, 110, 0.12);
        z-index: 99999;
        width: 140px;
        max-height: 220px;
        overflow-y: auto;
        padding: 6px;
        font-family: inherit;
        visibility: hidden;
        opacity: 0;
        transform: translateY(-8px);
        transition: all 0.2s cubic-bezier(0.16, 1, 0.3, 1);
        pointer-events: none;
    }

    .custom-month-dropdown::-webkit-scrollbar {
        width: 6px;
    }

    .custom-month-dropdown::-webkit-scrollbar-track {
        background: transparent;
    }

    .custom-month-dropdown::-webkit-scrollbar-thumb {
        background: #DFE1E7;
        border-radius: 4px;
    }

    .custom-month-dropdown.show {
        visibility: visible;
        opacity: 1;
        transform: translateY(0);
        pointer-events: auto;
    }

    .custom-month-arrow svg {
        transition: transform 0.2s ease;
    }

    .custom-month-arrow.open svg {
        transform: rotate(180deg);
    }

    .custom-month-item {
        padding: 8px 12px;
        font-size: 13px;
        font-weight: 500;
        color: #353849;
        border-radius: 6px;
        cursor: pointer;
        transition: all 0.2s;
    }

    .custom-month-item:hover {
        background: #F6F8FA;
        color: #0B266E;
    }

    .custom-month-item.active {
        background: #0B266E !important;
        color: #fff !important;
    }


    .flatpickr-current-month .numInputWrapper {
        width: 65px !important;
        border-radius: 6px !important;
        margin-left: 4px;
    }

    .flatpickr-current-month input.cur-year {
        font-size: 14px !important;
        font-weight: 600 !important;
        color: #353849 !important;
        padding: 6px 8px !important;
        border: 1px solid transparent !important;
        border-radius: 6px !important;
        height: 32px !important;
        box-sizing: border-box !important;
        background: transparent !important;
        transition: all 0.2s;
    }

    .flatpickr-current-month .numInputWrapper:hover input.cur-year {
        border: 1px solid #DFE1E7 !important;
        background: #F9FAFB !important;
    }

    /* Customizing the arrows */
    .flatpickr-current-month .numInputWrapper span.arrowUp,
    .flatpickr-current-month .numInputWrapper span.arrowDown {
        border: none !important;
        border-left: 1px solid transparent !important;
        right: 1px;
    }

    .flatpickr-current-month .numInputWrapper:hover span.arrowUp,
    .flatpickr-current-month .numInputWrapper:hover span.arrowDown {
        border-left: 1px solid #DFE1E7 !important;
    }

    .flatpickr-current-month .numInputWrapper span.arrowUp {
        border-top-right-radius: 5px;
        top: 1px;
    }

    .flatpickr-current-month .numInputWrapper span.arrowDown {
        border-bottom-right-radius: 5px;
        bottom: 1px;
    }

    .flatpickr-current-month .numInputWrapper span:hover {
        background: #F0F2F5 !important;
    }

    /* Color of the arrow triangles */
    .flatpickr-current-month .numInputWrapper span.arrowUp:after {
        border-bottom-color: #666D80 !important;
        top: 35% !important;
    }

    .flatpickr-current-month .numInputWrapper span.arrowDown:after {
        border-top-color: #666D80 !important;
        top: 40% !important;
    }

    .flatpickr-current-month .numInputWrapper span.arrowUp:hover:after {
        border-bottom-color: #0B266E !important;
    }

    .flatpickr-current-month .numInputWrapper span.arrowDown:hover:after {
        border-top-color: #0B266E !important;
    }


    .flatpickr-day {
        border-radius: 8px !important;
        font-size: 13px !important;
        color: #353849 !important;
        max-width: 42px !important;
        height: 40px !important;
        line-height: 40px !important;
    }

    .flatpickr-day.selected,
    .flatpickr-day.selected:focus,
    .flatpickr-day.selected:hover {
        background: #0B266E !important;
        border-color: #0B266E !important;
        color: #fff !important;
        font-weight: 600;
    }

    .flatpickr-day.prevMonthDay,
    .flatpickr-day.nextMonthDay {
        color: #C1C7D0 !important;
    }

    .flatpickr-day:hover,
    .flatpickr-day.prevMonthDay:hover,
    .flatpickr-day.nextMonthDay:hover {
        background: #F6F8FA !important;
        border-color: #DFE1E7 !important;
    }

    .flatpickr-time input {
        color: #353849 !important;
        font-size: 14px !important;
        font-weight: 600 !important;
    }

    .flatpickr-time .flatpickr-time-separator {
        color: #808897 !important;
    }

    .flatpickr-time .numInputWrapper:hover {
        background: #F6F8FA !important;
    }
</style>
<script>
    window.mpCreateDateTimePicker = function (input, options = {}) {
        if (!input || input.matches(':disabled') || typeof window.flatpickr !== 'function') return null;
        if (input._flatpickr) return input._flatpickr;
        return window.flatpickr(input, {
            enableTime: true,
            dateFormat: "Y-m-d H:i",
            time_24hr: true,
            disableMobile: true,
            allowInput: true,
            monthSelectorType: "static",
            ...options,
            onReady: function (selectedDates, dateStr, instance) {
                // Buat custom dropdown untuk ganti bulan secara estetik
                const monthDropdown = document.createElement('div');
                monthDropdown.className = 'custom-month-dropdown';

                const monthsStr = instance.l10n.months.longhand;
                monthsStr.forEach((month, index) => {
                    const div = document.createElement('div');
                    div.className = 'custom-month-item';
                    div.textContent = month;
                    div.addEventListener('click', (e) => {
                        e.stopPropagation();
                        instance.changeMonth(index, false); // set bulan
                        monthDropdown.classList.remove('show');
                        if (instance.monthNav.querySelector('.custom-month-arrow')) {
                            instance.monthNav.querySelector('.custom-month-arrow').classList.remove('open');
                        }
                    });
                    monthDropdown.appendChild(div);
                });

                instance.calendarContainer.appendChild(monthDropdown);

                const monthElement = instance.monthNav.querySelector('.cur-month');
                if (monthElement) {
                    // Add simple arrow to element parent to avoid reset issue
                    const arrow = document.createElement('span');
                    arrow.className = 'custom-month-arrow';
                    arrow.innerHTML = `<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="#666D80" stroke-width="2" stroke-linecap="round"><polyline points="6 9 12 15 18 9"></polyline></svg>`;
                    arrow.style.marginLeft = '4px';
                    arrow.style.cursor = 'pointer';
                    arrow.style.display = 'inline-flex';
                    arrow.style.alignItems = 'center';
                    monthElement.parentNode.insertBefore(arrow, monthElement.nextSibling);

                    // Wrapper trigger
                    const toggleDropdown = (e) => {
                        e.stopPropagation();
                        monthDropdown.classList.toggle('show');

                        if (monthDropdown.classList.contains('show')) {
                            arrow.classList.add('open');
                        } else {
                            arrow.classList.remove('open');
                        }

                        const monthRect = monthElement.getBoundingClientRect();
                        const calRect = instance.calendarContainer.getBoundingClientRect();

                        monthDropdown.style.top = (monthRect.bottom - calRect.top + 3) + 'px';
                        monthDropdown.style.left = (monthRect.left - calRect.left - 6) + 'px';

                        const items = monthDropdown.querySelectorAll('.custom-month-item');
                        items.forEach((item, idx) => {
                            item.classList.toggle('active', idx === instance.currentMonth);
                        });

                        // Scroll into view safely
                        const activeItem = monthDropdown.querySelector('.custom-month-item.active');
                        if (activeItem && monthDropdown.classList.contains('show')) {
                            monthDropdown.scrollTop = activeItem.offsetTop - 10;
                        }
                    };

                    monthElement.addEventListener('click', toggleDropdown);
                    arrow.addEventListener('click', toggleDropdown);
                }

                // Hide if clicked out
                document.addEventListener('click', (e) => {
                    if (monthDropdown.classList.contains('show') && !instance.monthNav.contains(e.target) && !monthDropdown.contains(e.target)) {
                        monthDropdown.classList.remove('show');
                        if (monthElement.nextSibling && monthElement.nextSibling.classList) {
                            monthElement.nextSibling.classList.remove('open');
                        }
                    }
                });
            }
        });
    };
    window.mpCreatePinExpiryPicker = function (input) {
        const picker = window.mpCreateDateTimePicker(input, {
            dateFormat: 'Y-m-d\\TH:i',
            altInput: true,
            altFormat: 'd/m/Y H:i',
            minuteIncrement: 1,
            disableMobile: true,
            minDate: new Date(),
            appendTo: document.body
        });
        if (picker) {
            picker.altInput?.classList.add('mp-pin-date-display');
            picker.set('minDate', new Date());
        }
        return picker;
    };
    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.flatpickr-input:not([data-mp-picker-lazy])').forEach(input => {
            if (input.previousElementSibling?._flatpickr?.altInput === input) return;
            window.mpCreateDateTimePicker(input);
        });
    });
    window.mpInitRegistrationDates = function (form) {
        if (!form) return;
        form.querySelectorAll('input[name="dibuka_pada"],input[name="ditutup_pada"]').forEach(input => {
            if (input.matches(':disabled')) return;
            const picker = window.mpCreateDateTimePicker(input, {appendTo: document.body});
            if (picker) picker.set('clickOpens', true);
        });
    };
    function openRegistrationDate(event) {
        const input = event.target.closest?.('input[name="dibuka_pada"],input[name="ditutup_pada"]');
        if (!input || input.matches(':disabled')) return;
        window.mpInitRegistrationDates(input.form);
        input._flatpickr?.open();
    }
    document.addEventListener('click', openRegistrationDate);
    document.addEventListener('focusin', openRegistrationDate);
</script>
@endonce
