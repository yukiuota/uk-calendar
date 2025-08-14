(function () {
    const root = document.getElementById('uk-calendar-root');
    const hidden = document.getElementById('uk-calendar-data');
    if (!root || !hidden || typeof flatpickr === 'undefined') return;

    const i18n = (window.UKC_DATA && UKC_DATA.i18n) || {
        addSlot: '時間帯を追加',
        remove: '削除',
        start: '開始',
        end: '終了'
    };

    // 内部状態: [{ date: 'YYYY-MM-DD', slots: [{start:'HH:MM', end:'HH:MM'}] }]
    let state = Array.isArray(UKC_DATA && UKC_DATA.saved) ? UKC_DATA.saved : [];

    // stateをhiddenへ同期
    function syncToHidden() {
        hidden.value = JSON.stringify(state);
    }

    function ensureDateEntry(dateStr) {
        let found = state.find(d => d.date === dateStr);
        if (!found) {
            found = {
                date: dateStr,
                slots: []
            };
            state.push(found);
            state.sort((a, b) => a.date.localeCompare(b.date));
        }
        return found;
    }

    function removeDate(dateStr) {
        state = state.filter(d => d.date !== dateStr);
    }

    function renderList(container) {
        container.innerHTML = '';
        if (state.length === 0) {
            const p = document.createElement('p');
            p.textContent = '未選択';
            p.style.color = '#666';
            container.appendChild(p);
            return;
        }
        state.forEach(entry => {
            const row = document.createElement('div');
            row.className = 'ukc-row';

            const dateEl = document.createElement('div');
            dateEl.className = 'ukc-date';
            dateEl.textContent = entry.date;

            const slotsWrap = document.createElement('div');
            slotsWrap.style.flex = '1';
            slotsWrap.style.display = 'flex';
            slotsWrap.style.flexDirection = 'column';
            slotsWrap.style.gap = '4px';

            entry.slots.forEach((slot, idx) => {
                const slotEl = document.createElement('div');
                slotEl.className = 'ukc-slot';

                const start = document.createElement('input');
                start.type = 'time';
                start.value = slot.start || '';
                start.addEventListener('change', () => {
                    slot.start = start.value;
                    syncToHidden();
                });

                const sep = document.createElement('span');
                sep.textContent = '-';

                const end = document.createElement('input');
                end.type = 'time';
                end.value = slot.end || '';
                end.addEventListener('change', () => {
                    slot.end = end.value;
                    syncToHidden();
                });

                const removeBtn = document.createElement('button');
                removeBtn.type = 'button';
                removeBtn.className = 'ukc-remove';
                removeBtn.textContent = i18n.remove;
                removeBtn.addEventListener('click', () => {
                    entry.slots.splice(idx, 1);
                    if (entry.slots.length === 0) {
                        // スロットが無くなっても日付は保持（ユーザーが後で追加できるため）
                    }
                    syncToHidden();
                    renderList(container);
                });

                slotEl.appendChild(start);
                slotEl.appendChild(sep);
                slotEl.appendChild(end);
                slotEl.appendChild(removeBtn);
                slotsWrap.appendChild(slotEl);
            });

            const actions = document.createElement('div');
            actions.className = 'ukc-actions';
            const addSlot = document.createElement('button');
            addSlot.type = 'button';
            addSlot.textContent = i18n.addSlot;
            addSlot.addEventListener('click', () => {
                entry.slots.push({
                    start: '',
                    end: ''
                });
                syncToHidden();
                renderList(container);
            });

            const removeDateBtn = document.createElement('button');
            removeDateBtn.type = 'button';
            removeDateBtn.className = 'ukc-remove';
            removeDateBtn.textContent = '日付削除';
            removeDateBtn.addEventListener('click', () => {
                const dateToRemove = entry.date;
                removeDate(dateToRemove);
                // Flatpickr選択からも外す
                try {
                    const current = fp.selectedDates.map(d => fp.formatDate(d, 'Y-m-d'));
                    const next = current.filter(d => d !== dateToRemove);
                    fp.setDate(next, true);
                } catch (e) {}
                syncToHidden();
                renderList(container);
            });

            actions.appendChild(addSlot);
            actions.appendChild(removeDateBtn);

            row.appendChild(dateEl);
            row.appendChild(slotsWrap);
            row.appendChild(actions);

            container.appendChild(row);
        });
    }

    const container = document.createElement('div');
    container.className = 'ukc-container';

    const input = document.createElement('input');
    input.type = 'text';
    input.placeholder = 'クリックして日付を選択';

    const list = document.createElement('div');
    list.className = 'ukc-selected-list';

    container.appendChild(input);
    container.appendChild(list);
    root.appendChild(container);

    // 曜日色分け: Flatpickr の dayCreate で土日クラス付与
    const fp = flatpickr(input, {
        mode: 'multiple',
        dateFormat: 'Y-m-d',
        locale: (window.flatpickr && window.flatpickr.l10ns && window.flatpickr.l10ns.ja) || undefined,
        onChange: (selectedDates, dateStr, instance) => {
            // 選択集合を state に同期（既存スロットは保持）
            const selectedSet = new Set(selectedDates.map(d => instance.formatDate(d, 'Y-m-d')));
            // 追加
            for (const d of selectedSet) {
                ensureDateEntry(d);
            }
            // 削除
            state = state.filter(e => selectedSet.has(e.date));
            syncToHidden();
            renderList(list);
            // 入力欄表示も同期
            input.value = Array.from(selectedSet).join(', ');
        },
        onReady: (selectedDates, dateStr, instance) => {
            // 保存済みの state をカレンダーへ反映
            if (Array.isArray(state)) {
                const dates = state.map(s => s.date);
                instance.setDate(dates, true);
            }
        },
        disableMobile: true,
        weekNumbers: false,
        onDayCreate: function (dObj, dStr, fp, dayElem) {
            // 曜日判定（0=日曜,6=土曜）
            const date = dayElem.dateObj;
            if (!date) return;
            const dow = date.getDay();
            if (dow === 0) dayElem.classList.add('ukc-weekday-sun');
            if (dow === 6) dayElem.classList.add('ukc-weekday-sat');
        }
    });

    // 初期表示
    syncToHidden();
    renderList(list);
})();