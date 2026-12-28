<section id="countPanel">
    @if($blocked)
        <div class="alert" role="alert">Phiếu có mặt hàng cần số sê-ri. Chưa thể xác nhận khi quy tắc sê-ri chưa được duyệt.</div>
    @endif
    @unless($blocked)
        @include('inventory::receipt-tools')
    @endunless
    <form id="count"  method="post" action="{{ route('modules.inventory.receipts.confirm') }}">
        <section class="panel items">
            <div class="toolbar">
                <h2>Chi tiết hàng hóa <span class="number">{{ count($lines) }}</span></h2>
                <label class="search"><svg><use href="#find"/></svg><input type="search" id="filter" aria-label="Tìm mã hàng" placeholder="Tìm / quét SKU"></label>
            </div>
            <div class="gridrow titles" aria-hidden="true">
                <span>Mã hàng</span><span>Dự kiến</span><span>Thực nhận</span><span>Chấp nhận</span><span>Từ chối</span><span>Chênh lệch</span>
            </div>
            <fieldset id="entries" @disabled($blocked)>
                @foreach($lines as $row)
                    <article data-line="{{ $row['source_line_id'] }}" data-expected="{{ $row['expected_qty'] }}"
                        data-uom="{{ $row['uom'] }}" data-sku="{{ $row['sku'] }}"
                        data-short="{{ ($row['shortage_authorized'] ?? false) === true ? 1 : 0 }}">
                        <div class="gridrow">
                            <div class="sku"><i><svg><use href="#box"/></svg></i>
                                <div><h3>{{ $row['sku'] }}</h3><small>Dòng {{ $row['source_line_id'] }} · {{ $row['uom'] }}</small></div>
                            </div>
                            <div class="expected"><small>Dự kiến</small>{{ $row['expected_qty'] }}</div>
                            <label><small>Thực nhận</small><input aria-label="Thực nhận {{ $row['sku'] }}" type="number" name="received_qty" min="0" step="1" placeholder="—" required></label>
                            <label><small>Chấp nhận</small><input aria-label="Chấp nhận {{ $row['sku'] }}" type="number" name="accepted_qty" min="0" step="1" placeholder="—" required></label>
                            <div><small>Từ chối</small><output class="reject">—</output></div>
                            <div><small>Chênh lệch</small><output class="delta badge">—</output></div>
                        </div>
                        <div class="extras">
                            @if($row['lot_required'])<label>Mã lô <em>*</em><input name="lot" maxlength="100" placeholder="Nhập mã lô" required></label>@endif
                            @if($row['expiry_required'])<label>Hạn dùng <em>*</em><input name="expiry" type="date" required></label>@endif
                            <label class="reason" hidden>Lý do chênh lệch <em>*</em><input name="reason" maxlength="500" placeholder="Ghi rõ lý do thiếu hoặc từ chối"></label>
                        </div>
                        <p class="warning" aria-live="polite"></p>
                    </article>
                @endforeach
            </fieldset>
            <p id="noMatch" hidden>Không có dòng phù hợp. Hãy đổi bộ lọc hoặc xóa từ khóa.</p>
            <div class="footnote"><svg><use href="#info"/></svg>Chênh lệch = Thực nhận − Dự kiến. Từ chối = Thực nhận − Chấp nhận.</div>
        </section>
        <aside class="panel summary">
            <h2><svg><use href="#list"/></svg>Tổng hợp phiếu</h2>
            <div class="pair"><span>Đã kiểm nhận</span><b id="progressText">0 / {{ count($lines) }} dòng</b></div>
            <progress value="0" max="{{ count($lines) }}"></progress>
            <div id="totals"></div>
            <div id="diffNote" class="alert" hidden></div>
            <button id="submitReceipt" disabled>Kiểm tra phiếu <svg><use href="#arrow"/></svg></button>
            <small><svg><use href="#shield"/></svg>Chỉ ghi kho sau khi bạn xác nhận.</small>
            <div id="feedback" role="status" aria-live="polite" tabindex="-1"></div>
        </aside>
    </form>
    <dialog id="review" aria-labelledby="reviewTitle">
        <h2 id="reviewTitle">Xác nhận phiếu nhập</h2>
        <p>{{ $draft['source_id'] }} · {{ $draft['warehouse_id'] }} / {{ $draft['location_id'] }}</p>
        <div id="reviewLines"></div>
        <p>Chỉ số lượng chấp nhận được ghi tăng tồn kho.</p>
        <div class="bar"><button type="button" class="secondary" id="back">Kiểm tra lại</button><button type="button" id="post">Xác nhận nhập kho</button></div>
    </dialog>
</section>
