'use strict';

const attendanceForm = document.querySelector('[data-attendance-form]');
if (attendanceForm) {
    const statuses = [...attendanceForm.querySelectorAll('[data-attendance-status]')];
    const summary = attendanceForm.querySelector('[data-attendance-summary]');
    const fill = attendanceForm.querySelector('[data-fill-present]');
    const unsaved = attendanceForm.querySelector('[data-unsaved]');
    let dirty = false;
    const update = () => {
        const remaining = statuses.filter(select => !select.value).length;
        summary.textContent = `${statuses.length - remaining} dari ${statuses.length} siswa terisi. ${remaining} belum dicatat.`;
    };
    const changed = () => {
        dirty = true;
        unsaved.hidden = false;
        update();
    };
    fill.hidden = false;
    fill.addEventListener('click', () => {
        const empty = statuses.filter(select => !select.value);
        if (!empty.length) return;
        empty.forEach(select => { select.value = 'present'; });
        changed();
    });
    attendanceForm.addEventListener('input', changed);
    attendanceForm.addEventListener('change', changed);
    attendanceForm.addEventListener('submit', () => { dirty = false; });
    window.addEventListener('beforeunload', event => {
        if (!dirty) return;
        event.preventDefault();
        event.returnValue = '';
    });
    update();
}

const printReport = document.querySelector('[data-print-report]');
if (printReport) {
    printReport.hidden = false;
    printReport.addEventListener('click', () => window.print());
}

const scheduleForm = document.querySelector('[data-schedule-form]');
if (scheduleForm) {
    const kind = scheduleForm.elements.namedItem('kind');
    const error = scheduleForm.querySelector('[data-schedule-error]');
    const syncKind = () => {
        scheduleForm.querySelectorAll('[data-schedule-kind]').forEach(fieldset => {
            const active = fieldset.dataset.scheduleKind === kind.value;
            fieldset.hidden = !active;
            fieldset.disabled = !active;
            fieldset.querySelectorAll('input, select').forEach(input => { input.required = active; });
        });
    };
    const validate = () => {
        const value = name => scheduleForm.elements.namedItem(name).value;
        const endTime = scheduleForm.elements.namedItem('end_time');
        const endDate = scheduleForm.elements.namedItem('end_date');
        endTime.setCustomValidity('');
        endDate.setCustomValidity('');
        let message = '';
        if (value('start_time') && value('end_time') && value('end_time') <= value('start_time')) {
            message = 'Jam selesai harus setelah jam mulai pada hari yang sama.';
            endTime.setCustomValidity(message);
        }
        if (kind.value === 'weekly' && value('start_date') && value('end_date')) {
            if (value('end_date') < value('start_date')) {
                const dateMessage = 'Tanggal akhir tidak boleh sebelum tanggal awal.';
                endDate.setCustomValidity(dateMessage);
                message ||= dateMessage;
            } else if (value('weekday')) {
                const start = new Date(`${value('start_date')}T00:00:00Z`);
                const end = new Date(`${value('end_date')}T00:00:00Z`);
                const offset = (Number(value('weekday')) % 7 - start.getUTCDay() + 7) % 7;
                if (start.getTime() + offset * 86400000 > end.getTime()) {
                    const dateMessage = 'Rentang tanggal harus memuat setidaknya satu hari mengajar yang dipilih.';
                    endDate.setCustomValidity(dateMessage);
                    message ||= dateMessage;
                }
            }
        }
        error.hidden = !message;
        error.textContent = message;
    };
    kind.addEventListener('change', syncKind);
    scheduleForm.addEventListener('input', validate);
    scheduleForm.addEventListener('change', validate);
    syncKind();
    validate();
}
