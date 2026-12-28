    const el = id => document.getElementById(id);
    const cards = Array.from(document.querySelectorAll('#receiving .metrics button'));
    const noteTool = message => el('toolNote').textContent = message;
    let snapshot = null;
    function choose(value) {
        chosen = value;
        cards.forEach(card => card.setAttribute('aria-pressed', String(card.dataset.state === chosen)));
        filterItems();
    }
    cards.forEach(card => card.onclick = () => {
        filter.value = '';
        choose(card.dataset.state);
    });
    function refreshStates() {
        const sums = {all:rows.length, ok:0, diff:0, todo:0};
        for (const row of rows) {
            const line = read(row, false);
            const state = !line ? 'todo' :
                (line.rejected_qty || line.received_qty !== Number(row.dataset.expected)) ? 'diff' : 'ok';
            row.dataset.state = state;
            sums[state]++;
        }
        cards.forEach(card => card.querySelector('b').textContent = sums[card.dataset.state]);
    }
    // Avoid hiding a field while the operator is typing.
    fields.addEventListener('focusout', () => setTimeout(() => {
        if (!fields.contains(document.activeElement)) filterItems();
    }, 0));
    function go(row) {
        filter.value = '';
        choose('all');
        rows.forEach(item => item.classList.toggle('focusRow', item === row));
        row.scrollIntoView({block:'center'});
        const inputs = Array.from(row.querySelectorAll('input')).filter(input => !input.closest('[hidden]'));
        const target = inputs.find(input => !input.value || !input.validity.valid) || inputs[0];
        if (!fields.disabled) target.focus({preventScroll:true});
        noteTool('Đang kiểm tra ' + row.dataset.sku + ' · Dòng ' + row.dataset.line);
    }
    el('scan').onclick = () => { choose('all'); filter.focus(); filter.select(); };
    document.addEventListener('keydown', e => {
        if (e.key === '/' && !panel.hidden && !document.querySelector('dialog[open]') &&
            !e.target.matches('input,textarea,select,[contenteditable]')) {
            e.preventDefault();
            el('scan').click();
        }
    });
    filter.addEventListener('keydown', e => {
        if (e.key !== 'Enter') return;
        e.preventDefault();
        choose('all');
        const code = filter.value.trim().toLowerCase();
        const matches = rows.filter(row => row.dataset.sku.toLowerCase() === code);
        if (matches.length === 1) go(matches[0]);
        else noteTool(matches.length ? 'SKU có nhiều dòng. Chọn đúng dòng trên phiếu.' : 'Chưa khớp chính xác. Kiểm tra lại mã SKU.');
    });
    el('nextRow').onclick = () => {
        const row = rows.find(item => item.dataset.state === 'todo');
        if (!row) return noteTool('Đã nhập đủ các dòng. Hãy xem lại những dòng chênh lệch.');
        go(row);
        read(row);
    };
    const controls = Array.from(fields.querySelectorAll('input'));
    window.addEventListener('beforeunload', e => {
        if (complete || panel.hidden || !controls.some(input => input.value !== '')) return;
        e.preventDefault();
        e.returnValue = '';
    });
    function lockTools(locked) {
        el('saveDraft').disabled = el('nextRow').disabled = locked;
        el('restoreDraft').disabled = locked || !snapshot;
    }
    el('saveDraft').onclick = () => {
        notifyUser('Đã lưu nháp trong trang hiện tại.');
        snapshot = controls.map(input => input.value);
        lockTools(false);
        noteTool('Đã lưu nháp lúc ' + new Date().toLocaleTimeString('vi-VN') + ' trong trang này. Tải lại sẽ mất bản nháp.');
    };
    el('restoreDraft').onclick = () => {
        if (!snapshot || fields.disabled || !confirm('Thay toàn bộ dữ liệu đang nhập bằng bản nháp vừa lưu?')) return;
        controls.forEach((input,i) => input.value = snapshot[i]);
        rows.forEach(row => read(row));
        recalculate();
        filter.value = '';
        choose('all');
        feedback.textContent = '';
        notifyUser('Đã khôi phục bản nháp.');
        noteTool('Đã khôi phục bản nháp. Chưa ghi kho.');
    };
    const headings = ['Dòng','SKU','ĐVT','Dự kiến','Thực nhận','Chấp nhận','Từ chối','Lệch','Lô','Hạn dùng','Trạng thái','Lý do'];
    function records() {
        return rows.map(row => {
            const get = name => row.querySelector('[name="'+name+'"]')?.value ?? '';
            const line = read(row,false);
            return [row.dataset.line,row.dataset.sku,row.dataset.uom,row.dataset.expected,
                get('received_qty'),get('accepted_qty'),line ? line.rejected_qty : '',
                line ? line.received_qty - Number(row.dataset.expected) : '',get('lot'),get('expiry'),
                {ok:'Khớp',diff:'Chênh lệch',todo:'Cần kiểm tra'}[row.dataset.state],get('reason')];
        });
    }
    const sheet = el('report');
    const reportStatus = () => complete ? feedback.textContent : (retryBody ? 'Chưa xác minh kết quả' : 'Bản kiểm nhận · Chưa xác nhận nhập kho');
    el('openReport').onclick = () => {
        el('sheetStatus').textContent = reportStatus() + ' · Toàn bộ ' + rows.length + ' dòng';
        const body = sheet.querySelector('tbody');
        const head = sheet.querySelector('thead');
        body.replaceChildren();
        head.replaceChildren();
        [headings,...records()].forEach((values,i) => {
            const tr = (i ? body : head).insertRow();
            values.forEach(value => {
                const cell = document.createElement(i ? 'td' : 'th');
                cell.textContent = value === '' ? '—' : value;
                tr.append(cell);
            });
        });
        sheet.showModal();
    };
    el('closeReport').onclick = () => sheet.close();
    el('printReport').onclick = () => window.print();
    function quote(value) {
        let text = String(value);
        if (typeof value === 'string' && /^[\s\u0000-\u001f]*[=+@\-]/u.test(text)) text = "'" + text;
        return '"' + text.replaceAll('"','""') + '"';
    }
    el('csv').onclick = el('exportReport').onclick = () => {
        const lines = [['Chứng từ / Kho / Vị trí / Phiên bản','Tình trạng phiếu',...headings],
            ...records().map(row => [sheet.querySelector('p').textContent,reportStatus(),...row])];
        const content = lines.map(row => row.map(quote).join(',')).join('\r\n');
        const link = document.createElement('a');
        link.href = URL.createObjectURL(new Blob(['\uFEFF',content],{type:'text/csv;charset=utf-8'}));
        link.download = 'kiem-nhan.csv';
        link.click();
        setTimeout(() => URL.revokeObjectURL(link.href),30000);
    };
