<script>
(() => {
    const toast = document.getElementById('toast');
    let timer;
    function notifyUser(text) {
        clearTimeout(timer);
        toast.textContent = text;
        toast.hidden = false;
        timer = setTimeout(() => toast.hidden = true, 3400);
    }
    document.getElementById('helpButton').onclick = () => document.getElementById('guideBox').showModal();
    const lookup = document.getElementById('lookup');
    const panel = document.getElementById('countPanel');
    const mode = () => {
        const history = lookup.elements.mode.value === 'receipt';
        document.getElementById('lookupTitle').textContent = history ? 'Tra cứu phiếu đã nhận' : 'Thông tin chứng từ';
        document.getElementById('lookupHint').textContent = history ? 'Dùng mã phiếu đã được cấp khi xác nhận nhận hàng.' : 'Đối chiếu thông tin trên chứng từ trước khi kiểm nhận.';
        for (const name of ['source','receipt']) {
            const fields = document.getElementById(name);
            fields.hidden = fields.disabled = lookup.elements.mode.value !== name;
        }
    };
    mode();
    const switchDoc = document.getElementById('switchDoc');
    switchDoc?.addEventListener('click', () => {
        if (panel && Array.from(panel.querySelectorAll('#entries input')).some(input => input.value) && !document.querySelector('#feedback.success')
            && !confirm('Đổi chứng từ sẽ ẩn dữ liệu đang nhập. Tiếp tục?')) return;
        document.querySelector('.meta').hidden = true;
        document.querySelector('.lookup').hidden = false;
        document.querySelector('.steps')?.setAttribute('hidden','');
        document.querySelector('#historyPanel')?.setAttribute('hidden','');
        if (panel) panel.hidden = true;
        lookup.querySelector('fieldset:not([hidden]) input').focus();
    });
    const colorMode = document.getElementById('colorMode');
    const night = document.getElementById('night');
    colorMode.onclick = () => {
        const light = night.media === 'screen';
        night.media = light ? 'not all' : 'screen';
        colorMode.textContent = light ? 'Bật tối' : 'Bật sáng';
    };
    const links = Array.from(document.querySelectorAll('#rail button'));
    function showSection(index) {
        links.forEach((link,i) => {
            link.classList.toggle('active',index === i);
            if (i >= 3) link.disabled = !panel || panel.hidden || (i === 3 && document.getElementById('submitReceipt').disabled);
        });
    }
    function pickSection(index) {
        if (!document.querySelector('.lookup').hidden || !switchDoc) {
            lookup.elements.mode.value = index === 1 ? 'receipt' : 'source';
            mode();
            showSection(index);
            lookup.querySelector('fieldset:not([hidden]) input')?.focus();
        }
    }
    links[0].onclick = () => {
        if (panel && !panel.hidden) window.scrollTo(0,0);
        else if (document.querySelector('.lookup').hidden) switchDoc?.click();
        else pickSection(2);
    };
    switchDoc?.addEventListener('click', () => pickSection(2));
    for (const i of [1,2]) links[i].onclick = () => {
        if (document.querySelector('.lookup').hidden) switchDoc?.click();
        pickSection(i);
    };
    if (links[3]) {
        links[3].onclick = () => document.getElementById('submitReceipt').click();
        links[4].onclick = () => document.getElementById('openReport').click();
        links[5].onclick = () => document.getElementById('csv').click();
    }
    showSection(lookup.elements.mode.value === 'receipt' ? 1 : 0);
    lookup.addEventListener('input', () => {
        mode();
        showSection(lookup.elements.mode.value === 'receipt' ? 1 : 2);
        // Never confirm the old preview after changing the lookup.
        if (panel) panel.hidden = true;
        const historyPanel = document.getElementById('historyPanel');
        if (historyPanel) historyPanel.hidden = true;
    });
    lookup.addEventListener('submit', () => {
        const search = lookup.querySelector('button');
        search.disabled = true;
        search.textContent = 'Đang tra cứu…';
    });
    window.addEventListener('pageshow', event => {
        if (event.persisted) {
            const search = lookup.querySelector('button');
            search.disabled = !@json($ready);
            search.textContent = 'Tra cứu';
        }
    });
    @if($draft)
    const filter = document.getElementById('filter');
    const all = Array.from(document.querySelectorAll('#entries article'));
    let chosen = 'all';
    function filterItems() {
        const term = filter.value.trim().toLowerCase();
        for (const item of all) item.hidden = !item.dataset.sku.toLowerCase().includes(term) || (chosen !== 'all' && item.dataset.state !== chosen);
        document.getElementById('noMatch').hidden = all.some(row => !row.hidden);
    }
    filter.addEventListener('input', filterItems);
    @endif
    @if($draft && !$blocked)
    const reference = {{ Illuminate\Support\Js::from($draft) }};
    const form = document.getElementById('count');
    const fields = document.getElementById('entries');
    const submit = document.getElementById('submitReceipt');
    const feedback = document.getElementById('feedback');
    const rows = Array.from(fields.querySelectorAll('article'));
    let busy = false, complete = false, retryBody = null;

    function read(row, show = true) {
        const get = name => row.querySelector('[name="' + name + '"]');
        const received = get('received_qty').valueAsNumber;
        const accepted = get('accepted_qty').valueAsNumber;
        const expected = Number(row.dataset.expected);
        const reason = get('reason').value.trim();
        const valid = [received, accepted].every(n => Number.isSafeInteger(n) && n >= 0);
        const delta = received - expected;
        const rejected = received - accepted;
        row.querySelector('.delta').textContent = Number.isSafeInteger(received) ? String(delta) : '—';
        row.querySelector('.reject').textContent = valid && rejected >= 0 ? String(rejected) : '—';
        const deltaNode = row.querySelector('.delta');
        deltaNode.className = 'delta badge' + (valid ? (delta ? ' bad' : ' good') : '');
        if (valid) deltaNode.textContent = delta === 0 ? 'Khớp' : (delta > 0 ? '+' : '') + delta;
        row.querySelector('.reason').hidden = !(valid && (delta || rejected > 0)) && !reason;
        let error = '';
        if (!valid) error = 'Nhập hai số nguyên không âm.';
        else if (rejected < 0) error = 'Lượng chấp nhận không thể vượt thực nhận.';
        else if (delta > 0) error = 'Nhận thừa cần được duyệt. Chưa thể ghi kho.';
        else if (delta < 0 && row.dataset.short !== '1') error = 'Nguồn chưa cho phép nhận thiếu.';
        else if ((delta || rejected) && !reason) error = 'Ghi lý do thiếu hoặc từ chối hàng.';
        else if (get('lot') && !get('lot').value.trim()) error = 'Nhập mã lô.';
        else if (get('expiry') && !get('expiry').value) error = 'Nhập hạn dùng.';
        if (show) row.querySelector('.warning').textContent = error;
        if (error) return null;
        return {source_line_id:row.dataset.line, received_qty:received, accepted_qty:accepted,
            rejected_qty:rejected, reason:reason || null, lot:get('lot')?.value.trim() || null,
            expiry:get('expiry')?.value || null};
    }

    const review = document.getElementById('review');
    const post = document.getElementById('post');
    const back = document.getElementById('back');
    form.noValidate = true;
    const number = value => value.toLocaleString('vi-VN');
    function pair(parent, name, text, css = 'pair') {
        const item = document.createElement('div');
        item.className = css;
        const label = document.createElement('span');
        label.textContent = name;
        const value = document.createElement('b');
        value.textContent = text;
        item.append(label, value);
        parent.append(item);
    }
    function recalculate() {
        const groups = new Map();
        let done = 0, differences = 0;
        for (const row of rows) {
            const line = read(row, false);
            const uom = row.dataset.uom;
            if (!groups.has(uom)) groups.set(uom, [0n,0n,0n,0n]);
            const totals = groups.get(uom);
            totals[0] += BigInt(row.dataset.expected);
            if (line) {
                done++;
                totals[1] += BigInt(line.received_qty);
                totals[2] += BigInt(line.rejected_qty);
                totals[3] += BigInt(line.accepted_qty);
                if (line.rejected_qty || line.received_qty !== Number(row.dataset.expected)) differences++;
            }
        }
        document.getElementById('progressText').textContent = done + ' / ' + rows.length + ' dòng';
        document.querySelector('#count progress').value = done;
        const container = document.getElementById('totals');
        container.replaceChildren();
        for (const [unit, values] of groups) {
            const group = document.createElement('div');
            group.className = 'group';
            ['Dự kiến','Thực nhận','Từ chối','Chấp nhận'].forEach((label,i) =>
                pair(group,label,number(values[i]) + ' ' + unit,i===3 ? 'pair net' : 'pair'));
            if (values[1] > 0n) {
                const ratio = Number((values[3] * 1000n + values[1] / 2n) / values[1]) / 10;
                const chart = document.createElement('div');
                chart.className = 'share';
                const bar = document.createElement('i');
                bar.style.width = ratio + '%';
                chart.append(bar);
                const caption = document.createElement('div');
                caption.className = 'splitText';
                caption.textContent = 'Đạt ' + number(ratio) + '% · Từ chối ' +
                    number(Math.round((100 - ratio) * 10) / 10) + '% trên lượng thực nhận';
                group.append(chart, caption);
            }
            container.append(group);
        }
        refreshStates();
        const note = document.getElementById('diffNote');
        note.hidden = !differences && done === rows.length;
        note.textContent = done < rows.length ? 'Số thực nhận, từ chối và chấp nhận chỉ tính các dòng đã nhập đủ.' :
            differences + ' dòng có chênh lệch hoặc hàng bị từ chối.';
    }
    for (const row of rows) {
        row.addEventListener('input', () => {
            read(row);
            recalculate();
            feedback.textContent = '';
        });
    }
    @include('inventory::receipt-actions')
    recalculate();
    submit.disabled = false;
    showSection(0);
    const stages = document.querySelectorAll('.steps li');
    function stage(n) {
        stages.forEach((step,i) => {
            step.className = i < n ? 'past' : i === n ? 'current' : '';
            if (i === n) step.setAttribute('aria-current','step');
            else step.removeAttribute('aria-current');
        });
    }
    stage(1);
    review.onclose = () => { if (!busy && !complete && !retryBody) stage(1); };
    back.onclick = () => review.close();
    post.onclick = () => {
        review.close();
        send();
    };
    const errors = {
        401:'Phiên đăng nhập đã hết hạn. Hãy đăng nhập lại.',
        403:'Bạn không có quyền xác nhận tại kho hoặc vị trí này.',
        404:'Không tìm thấy chứng từ hoặc phân hệ đã bị tắt.',
        409:'Xung đột dữ liệu. Tra cứu lại phiên bản chứng từ và kiểm tra lần nhận trước.',
        415:'Định dạng yêu cầu không hợp lệ.',
        419:'Phiên làm việc đã hết hạn. Hãy tải lại trang.',
        422:'Dữ liệu chưa hợp lệ. Kiểm tra số lượng, lý do, lô và hạn dùng.',
        503:'Nguồn nhận hàng chưa sẵn sàng. Vui lòng thử lại sau.'
    };
    const uncertain = 'Chưa xác minh được kết quả. Hãy gửi lại đúng yêu cầu để đối soát.';
    form.addEventListener('submit', event => {
        event.preventDefault();
        if (busy || complete || panel.hidden) return;
        if (!retryBody) {
            choose('all');
            filter.value = '';
            filterItems();
            const lines = rows.map(row => read(row));
            if (lines.includes(null) || !form.checkValidity()) {
                rows[lines.indexOf(null)]?.scrollIntoView({block:'center'});
                form.reportValidity();
                feedback.textContent = 'Vui lòng sửa các dòng có cảnh báo.';
                return;
            }
            const details = document.getElementById('reviewLines');
            details.replaceChildren();
            rows.forEach((row, i) => pair(details, row.dataset.sku + ' · Dòng ' + row.dataset.line,
                number(lines[i].accepted_qty) + ' ' + row.dataset.uom, 'reviewLine'));
            rows.forEach((row,i) => {
                const data = lines[i];
                const info = document.createElement('small');
                info.textContent = 'Dự kiến ' + row.dataset.expected + ' · Thực nhận ' + data.received_qty +
                    ' · Từ chối ' + data.rejected_qty + (data.lot ? ' · Lô ' + data.lot : '') +
                    (data.expiry ? ' · Hạn ' + data.expiry : '') + (data.reason ? ' · ' + data.reason : '');
                details.children[i].append(info);
            });
            stage(2);
            review.showModal();
            return;
        }
        send();
    });
    async function send() {
        if (busy || complete || panel.hidden) return;
        if (!retryBody) retryBody = JSON.stringify({...reference, lines:rows.map(row => read(row))});
        form.setAttribute('aria-busy','true');
        el('openReport').disabled = el('csv').disabled = true;
        busy = true;
        lockTools(true);
        switchDoc.disabled = true;
        fields.disabled = submit.disabled = true;
        showSection(0);
        lookup.inert = true;
        submit.textContent = 'Đang xác nhận…';
        feedback.textContent = 'Đang kiểm tra chứng từ và ghi sổ kho.';
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 30000);
        try {
            const response = await fetch(form.action, {
                method:'POST', signal:controller.signal, body:retryBody, redirect:'error',
                headers:{'Content-Type':'application/json','Accept':'application/json',
                    'X-CSRF-TOKEN':lookup.elements._token.value}
            });
            if (!response.ok) {
                if (response.status < 500) retryBody = null;
                feedback.textContent = errors[response.status] || uncertain;
                return;
            }
            const result = await response.json();
            if (![200,201].includes(response.status) || result.status !== 'confirmed'
                || !result.receipt_id || result.request_id !== reference.request_id
                || typeof result.replayed !== 'boolean' || !Array.isArray(result.lines)) {
                throw new Error('Unexpected confirmation result');
            }
            if (!result.event_id || result.source_module !== reference.source_module ||
                result.source_id !== reference.source_id || result.source_version !== reference.source_version ||
                result.warehouse_id !== reference.warehouse_id || result.location_id !== reference.location_id) {
                throw new Error('Receipt source mismatch');
            }
            const posted = new Map(result.lines.map(item => [item.source_line_id,item]));
            if (posted.size !== rows.length || result.lines.length !== rows.length ||
                !rows.every(row => {
                    const item = posted.get(row.dataset.line);
                    const line = read(row,false);
                    return item && line && item.sku === row.dataset.sku && item.uom === row.dataset.uom &&
                        ['received_qty','accepted_qty','rejected_qty'].every(key => Number(item[key]) === line[key] && item[key] != null) &&
                        (line.accepted_qty > 0 ? !!item.movement_id : item.movement_id === null);
                })) throw new Error('Unverified receipt lines');
            complete = true;
            feedback.className = 'success';
            feedback.textContent = (result.replayed ? 'Phiếu đã xác nhận trước đó. Không ghi tăng lần nữa. ' :
                'Đã xác nhận nhận hàng. ') + 'Mã phiếu ' + result.receipt_id;
            stage(3);
            snapshot = null;
            el('toolNote').textContent = 'Phiếu đã ghi kho. Bạn có thể in hoặc xuất bảng đối chiếu.';
            ['saveDraft','restoreDraft','nextRow'].forEach(id => el(id).hidden = true);
            el('receiptCode').textContent = result.receipt_id;
            el('resultTitle').textContent = result.replayed ? 'Đã tìm thấy phiếu cũ · Không ghi tăng lần nữa' : 'Đã xác nhận phiếu nhập';
            result.lines.forEach(item => pair(el('resultLines'), item.sku + ' · Dòng ' + item.source_line_id,
                item.movement_id ? '+' + item.accepted_qty + ' ' + item.uom + ' · ' + item.movement_id : 'Không phát sinh biến động'));
            el('resultPanel').hidden = false;
            notifyUser('Đã đối chiếu kết quả với phiếu nhận.');
            el('resultPanel').focus();
            el('copyCode').onclick = async () => {
                try {
                    await navigator.clipboard.writeText(result.receipt_id);
                    notifyUser('Đã sao chép mã phiếu.');
                } catch { window.prompt('Sao chép mã phiếu', result.receipt_id); }
            };
            el('openSaved').onclick = () => {
                lookup.elements.mode.value = 'receipt';
                mode();
                lookup.elements.receipt_id.value = result.receipt_id;
                lookup.requestSubmit();
            };
            submit.hidden = true;
            document.getElementById('diffNote').hidden = true;
            document.querySelector('.summary small').hidden = true;
            feedback.hidden = true;

        } catch {
            feedback.textContent = uncertain;
        } finally {
            form.setAttribute('aria-busy','false');
            el('openReport').disabled = el('csv').disabled = false;
            if (!complete && !retryBody) stage(1);
            clearTimeout(timeout);
            busy = lookup.inert = false;
            fields.disabled = complete || !!retryBody;
            switchDoc.disabled = !complete && !!retryBody;
            lockTools(fields.disabled);
            if (!complete) feedback.focus();
            submit.disabled = complete;
            showSection(0);
            submit.textContent = complete ? 'Đã xác nhận' :
                retryBody ? 'Gửi lại yêu cầu' : 'Kiểm tra phiếu';
        }
    }
    @endif
})();
</script>
