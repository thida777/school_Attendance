/* Take Attendance, step 2 and 3 (only runs on the marking page).
   Each student has a hidden input statuses[id] = present / absent / permission, shown two ways:
   - List (default): a row with ✓ ✗ 📄 buttons, one tap sets the status
   - Cards: tap a card to go Present → Absent → Permission (ច្បាប់) → Present
   The counts, ring, filter and review pop-up follow. The browser remembers List or Cards. */
const NEXT = { present: 'absent', absent: 'permission', permission: 'present' };
const LOOK = {
    present: { badge: 'bg-success text-success-content', icon: 'check', label: 'text-success', button: 'btn-success' },
    absent: { badge: 'bg-error text-error-content', icon: 'x', label: 'text-error', button: 'btn-error', tile: ['border-error', 'bg-error/10'], row: 'bg-error/10' },
    permission: { badge: 'bg-warning text-warning-content', icon: 'file-text', label: 'text-warning', button: 'btn-warning', tile: ['border-warning', 'bg-warning/10'], row: 'bg-warning/10' },
};
const VIEWS = {
    list: 'rounded-box border-base-300 divide-base-300 divide-y overflow-hidden border',
    cards: 'grid grid-cols-2 gap-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6 2xl:grid-cols-8',
};

export function initAttendance(form, drawIcons) {
    const text = window.attendanceText;
    const items = [...form.querySelectorAll('[data-student]')];
    if (!items.length) return;

    const input = (item) => item.querySelector('input[type=hidden]');
    const statusOf = (item) => (LOOK[input(item).value] ? input(item).value : 'present');
    const count = (status) => items.filter((i) => statusOf(i) === status).length;
    const dialog = form.querySelector('[data-review-dialog]');
    const list = form.querySelector('[data-students]');
    let filter = 'all';
    let view = 'list';
    let lastChange = null;
    let undoTimer;

    function drawItem(item) {
        const status = statusOf(item);
        const look = LOOK[status];
        const away = status !== 'present';

        // List row: the chosen button is coloured, the row is tinted when the student is away
        const row = item.querySelector('[data-row]');
        row.classList.remove('bg-error/10', 'bg-warning/10');
        if (look.row) row.classList.add(look.row);
        row.querySelectorAll('[data-set]').forEach((btn) => {
            const on = btn.dataset.set === status;
            btn.classList.remove('btn-success', 'btn-error', 'btn-warning');
            if (on) btn.classList.add(LOOK[btn.dataset.set].button);
            btn.setAttribute('aria-checked', on);
        });
        row.querySelector('[data-row-avatar]')?.classList.toggle('opacity-60', away);

        // Card
        const tile = item.querySelector('[data-tile]');
        tile.classList.remove('border-error', 'bg-error/10', 'border-warning', 'bg-warning/10');
        if (look.tile) tile.classList.add(...look.tile);
        tile.classList.toggle('att-tile', !away);
        tile.classList.toggle('border-transparent', !away);
        tile.classList.toggle('bg-base-200/60', !away);
        tile.setAttribute('aria-pressed', away);
        tile.setAttribute('aria-label', `${item.dataset.name}: ${text[status]}`);

        const badge = tile.querySelector('[data-badge]');
        badge.className = `absolute end-1.5 top-1.5 grid size-5 place-items-center rounded-full ${look.badge}`;
        badge.innerHTML = `<i data-lucide="${look.icon}" class="size-3"></i>`;
        tile.querySelector('[data-avatar]').classList.toggle('grayscale', status === 'absent');
        tile.querySelector('[data-avatar]').classList.toggle('opacity-60', away);

        const label = tile.querySelector('[data-label]');
        label.textContent = text[status];
        label.className = `text-xs font-semibold ${look.label}`;
    }

    function drawView() {
        list.className = VIEWS[view];
        items.forEach((item) => {
            item.querySelector('[data-row]').hidden = view !== 'list';
            item.querySelector('[data-tile]').hidden = view !== 'cards';
        });
        form.querySelectorAll('[data-view]').forEach((btn) => {
            btn.classList.toggle('btn-active', btn.dataset.view === view);
            btn.setAttribute('aria-pressed', btn.dataset.view === view);
        });
        form.querySelectorAll('[data-hint]').forEach((hint) => (hint.hidden = hint.dataset.hint !== view));
    }

    function draw() {
        const q = form.querySelector('[data-search]').value.trim().toLowerCase();
        let visible = 0;
        items.forEach((item) => {
            const show = (filter === 'all' || statusOf(item) === filter) && (!q || item.dataset.searchText.includes(q));
            item.hidden = !show;
            if (show) visible++;
        });
        list.classList.toggle('hidden', visible === 0);
        const empty = form.querySelector('[data-empty]');
        empty.classList.toggle('hidden', visible > 0);
        empty.classList.toggle('flex', visible === 0);

        const present = count('present');
        const absent = count('absent');
        const permission = count('permission');
        // Permission is a missed lesson too: the rate is present ÷ all students
        const rate = Math.round((100 * present) / items.length);
        form.querySelectorAll('[data-count="present"]').forEach((el) => (el.textContent = present));
        form.querySelectorAll('[data-count="absent"]').forEach((el) => (el.textContent = absent));
        form.querySelectorAll('[data-count="permission"]').forEach((el) => (el.textContent = permission));
        form.querySelectorAll('[data-count="all"]').forEach((el) => (el.textContent = items.length));
        form.querySelectorAll('[data-if-permission]').forEach((el) => el.classList.toggle('hidden', permission === 0));

        const ring = form.querySelector('[data-ring]');
        ring.style.setProperty('--value', rate);
        ring.setAttribute('aria-valuenow', rate);
        ring.textContent = `${rate}%`;
        ring.classList.toggle('text-success', rate >= 80);
        ring.classList.toggle('text-warning', rate < 80);

        const parts = [`<span class="font-semibold">${present}</span> ${text.presentLower}`];
        if (absent) parts.push(`<span class="text-error font-semibold">${absent}</span> ${text.absentLower}`);
        if (permission) parts.push(`<span class="text-warning font-semibold">${permission}</span> ${text.permissionLower}`);
        form.querySelector('[data-bar]').innerHTML = absent + permission === 0
            ? `<span class="text-success font-semibold">✓ ${text.allPresent}</span>`
            : parts.join(' · ');

        // Review pop-up: a reason row for each student who is away (absent or with permission)
        form.querySelectorAll('[data-reason-row]').forEach((row) => {
            const status = statusOf(items.find((i) => i.dataset.student === row.dataset.reasonRow));
            row.classList.toggle('hidden', status === 'present');
            row.querySelectorAll('[data-row-status]').forEach((el) => el.classList.toggle('hidden', el.dataset.rowStatus !== status));
        });
        form.querySelector('[data-reasons]').classList.toggle('hidden', absent + permission === 0);
        form.querySelector('[data-all-present-note]')?.classList.toggle('hidden', absent + permission > 0);
        form.querySelectorAll('[data-review-rate]').forEach((el) => (el.textContent = `${rate}%`));
        const bar = form.querySelector('[data-review-bar]');
        if (bar) {
            bar.value = rate;
            bar.className = `progress mt-3 w-full ${rate >= 90 ? 'progress-success' : rate >= 80 ? 'progress-warning' : 'progress-error'}`;
        }
        drawIcons();
    }

    function showUndo(message) {
        const toast = document.querySelector('[data-undo]');
        toast.querySelector('[data-undo-text]').textContent = message;
        toast.classList.remove('hidden');
        clearTimeout(undoTimer);
        undoTimer = setTimeout(() => toast.classList.add('hidden'), 4000);
    }

    function setStatus(item, status) {
        if (statusOf(item) === status) return;
        lastChange = { item, from: statusOf(item) };
        input(item).value = status;
        drawItem(item);
        draw();
        showUndo(`${item.dataset.name} → ${text[status]}`);
    }

    // List: ✓ ✗ 📄 set the status; Cards: a tap goes to the next status
    form.addEventListener('click', (e) => {
        const item = e.target.closest('[data-student]');
        if (!item) return;
        const set = e.target.closest('[data-set]');
        if (set) setStatus(item, set.dataset.set);
        else if (e.target.closest('[data-tile]')) setStatus(item, NEXT[statusOf(item)]);
    });

    document.querySelector('[data-undo-button]').addEventListener('click', () => {
        if (!lastChange) return;
        input(lastChange.item).value = lastChange.from;
        drawItem(lastChange.item);
        lastChange = null;
        document.querySelector('[data-undo]').classList.add('hidden');
        draw();
    });

    form.querySelectorAll('[data-filter]').forEach((tab) => tab.addEventListener('click', () => {
        filter = tab.dataset.filter;
        form.querySelectorAll('[data-filter]').forEach((t) => t.classList.toggle('tab-active', t === tab));
        draw();
    }));
    form.querySelector('[data-search]').addEventListener('input', draw);
    // Enter in the search box must not submit the attendance
    form.querySelector('[data-search]').addEventListener('keydown', (e) => e.key === 'Enter' && e.preventDefault());

    form.querySelector('[data-all-present]').addEventListener('click', () => {
        items.forEach((item) => {
            input(item).value = 'present';
            drawItem(item);
        });
        draw();
    });

    // List or Cards, remembered in this browser
    try { if (localStorage.getItem('attendance-view') === 'cards') view = 'cards'; } catch {}
    form.querySelectorAll('[data-view]').forEach((btn) => btn.addEventListener('click', () => {
        view = btn.dataset.view;
        try { localStorage.setItem('attendance-view', view); } catch {}
        drawView();
    }));

    // Step 3: review pop-up
    form.querySelector('[data-review]').addEventListener('click', () => dialog.showModal());
    dialog.querySelectorAll('[data-close]').forEach((b) => b.addEventListener('click', () => dialog.close()));

    // Only one submit, even with a double tap
    form.addEventListener('submit', () => form.querySelectorAll('button:not([type=button])').forEach((b) => (b.disabled = true)));

    items.forEach(drawItem);
    drawView();
    draw();
}
