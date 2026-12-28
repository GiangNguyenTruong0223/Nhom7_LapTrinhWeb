@extends('layout')
@section('title', 'Nhận hàng · Kho')
@section('content')
@include('inventory::receipt-style')
@include('inventory::receipt-art')
@php
    $mode = old('mode', $values['mode'] ?? 'source') === 'receipt' ? 'receipt' : 'source';
    $fields = [
        'source_id'=>['Mã chứng từ', 'Mã trên chứng từ nguồn'],
        'source_event_id'=>['Mã sự kiện nguồn', 'Mã do hệ thống nguồn cấp'],
        'source_version'=>['Phiên bản', 'Phiên bản hiện tại'],
        'source_module'=>['Phân hệ nguồn', 'Tên phân hệ'],
        'warehouse_id'=>['Kho nhận', 'Mã kho'],
        'location_id'=>['Vị trí nhận', 'Mã vị trí trong kho'],
    ];
@endphp
@include('inventory::receipt-shell')
<div id="receiving">
    <div class="crumb"><a href="/">Ứng dụng</a> <span>›</span> Tồn kho <span>›</span> <b>Nhận hàng</b><button class="secondary" id="colorMode" type="button">Bật sáng</button><button class="secondary" id="helpButton" type="button">Trợ giúp</button></div>
    <div class="heading">
        <h1>Nhận hàng</h1>
        @if(!$receipt)
        <ol class="steps" aria-label="Tiến độ nhận hàng">
            @foreach(['Chứng từ','Kiểm nhận','Xác nhận','Kết quả'] as $stage)
                <li class="{{ $loop->iteration===($draft?2:1) ? 'current' : ($loop->first && $draft?'past':'') }}"><b>{{ $loop->iteration }}</b>{{ $stage }}</li>
            @endforeach
        </ol>
        @else
            <a class="secondary" href="{{ route('modules.inventory.receipts.index') }}">Nhận hàng mới</a>
        @endif
    </div>
    @if($notice)<div role="alert" class="alert">{{ $notice }}</div>@endif
    @if($errors->any())<div role="alert" class="alert">Kiểm tra các trường bắt buộc và định dạng mã phiếu.</div>@endif
    @if($draft || $receipt)
        <section class="panel meta">
            <svg class="dock" aria-hidden="true"><use href="#dock"/></svg>
            <div class="ref"><small>Chứng từ nguồn</small><h2>{{ $values['source_id'] ?? $receipt->source_id }}</h2>
                <span>{{ $values['source_module'] ?? $receipt->source_module }} · Phiên bản {{ $values['source_version'] ?? $receipt->source_version }}</span></div>
            <div class="metaItem"><small><svg><use href="#wh"/></svg> Kho nhận</small><b>{{ $values['warehouse_id'] ?? $receipt->warehouse_id }}</b></div>
            <div class="metaItem"><small><svg><use href="#pin"/></svg> Vị trí nhận</small><b>{{ $values['location_id'] ?? $receipt->location_id }}</b></div>
            <button type="button" id="switchDoc" class="secondary"><svg><use href="#swap"/></svg>Đổi chứng từ</button>
        </section>
    @endif
    <section class="panel lookup" @if($draft || $receipt) hidden @endif>
        <form action="{{ route('modules.inventory.receipts.lookup') }}" method="post" id="lookup">
            @csrf
            <div class="modes">
                <label><input type="radio" name="mode" value="source" @checked($mode==='source')><svg><use href="#box"/></svg>Nhận theo chứng từ</label>
                <label><input type="radio" name="mode" value="receipt" @checked($mode==='receipt')><svg><use href="#find"/></svg>Tra cứu phiếu</label>
            </div>
            <div class="pad">
                <h2 id="lookupTitle">Thông tin chứng từ</h2>
                <p id="lookupHint">Đối chiếu thông tin trên chứng từ trước khi kiểm nhận.</p>
                <fieldset id="source" @disabled($mode!=='source') @if($mode!=='source') hidden @endif>
                    <div class="fields">
                    @foreach($fields as $key=>[$label,$hint])
                        <label>{{ $label }} <em>*</em>
                            <input name="{{ $key }}" required maxlength="{{ $key==='source_event_id'?160:($key==='source_module'?40:100) }}"
                                value="{{ old($key,$values[$key] ?? '') }}" placeholder="{{ $hint }}" @if($errors->has($key)) aria-invalid="true" @endif>
                        </label>
                    @endforeach
                    </div>
                </fieldset>
                <fieldset id="receipt" @disabled($mode!=='receipt') @if($mode!=='receipt') hidden @endif>
                    <label>Mã phiếu nhận <em>*</em><input name="receipt_id" required maxlength="36" placeholder="Nhập mã phiếu sau khi xác nhận" value="{{ old('receipt_id',$values['receipt_id'] ?? '') }}"></label>
                </fieldset>
                @if(!$ready)
                    <div class="alert" role="status"><svg><use href="#info"/></svg><span><strong>Chưa kết nối nguồn nhận hàng.</strong> Liên hệ quản trị viên để xác minh chứng từ và quyền kho trước khi tiếp tục.</span></div>
                @endif
                <div class="bar"><small><svg><use href="#shield"/></svg>Chỉ tra cứu dữ liệu trong phạm vi được cấp quyền.</small>
                    <button @disabled(!$ready)>Tra cứu <svg><use href="#arrow"/></svg></button>
                </div>
            </div>
        </form>
        <aside class="guide">
            <svg class="dock" aria-hidden="true"><use href="#dock"/></svg>
            <h2>Quy trình nhận hàng</h2>
            <p><b>01 · Chọn chứng từ</b>Xác minh nguồn, kho và vị trí nhận.</p>
            <p><b>02 · Kiểm nhận từng dòng</b>Đếm hàng, kiểm tra lô và ghi rõ lý do nếu số lượng chênh lệch.</p>
            <p><b>03 · Xác nhận nhập kho</b>Chỉ lượng hàng đạt yêu cầu được ghi tăng tồn kho.</p>
            <p><b>04 · Lưu mã phiếu</b>Dùng mã phiếu để xem lại kết quả và đối chiếu sau khi nhận.</p>
        </aside>
    </section>
    @if($receipt)
        <section class="panel pad" id="historyPanel">
            <span class="badge good">Đã xác nhận</span><h2>Phiếu đã nhận</h2>
            <p>Mã phiếu {{ $receipt->id }} · {{ $receipt->confirmed_at }} UTC</p>
            @foreach($lines as $row)
                <article><h3>Dòng {{ $row->source_line_id }} · {{ $row->sku }} · {{ $row->uom }}</h3>
                    <p>Dự kiến {{ $row->expected_qty }} · Thực nhận {{ $row->received_qty }} · Chấp nhận {{ $row->accepted_qty }} · Từ chối {{ $row->rejected_qty }}</p>
                    <p>Lô {{ $row->lot ?? '—' }} · Hạn dùng {{ $row->expiry ?? '—' }} · Lý do {{ $row->reason ?? '—' }}</p>
                </article>
            @endforeach
        </section>
    @elseif($draft)
        @include('inventory::receipt-count')
    @endif
    <dialog id="guideBox" aria-labelledby="helpTitle">
        <h2 id="helpTitle">Hướng dẫn nhận hàng</h2>
        <p><b>1 · Tra cứu.</b> Dùng thông tin từ chứng từ được cấp. Mã sự kiện xác định lần giao. Để xem lại phiếu đã ghi, chọn Tra cứu phiếu và nhập mã phiếu nhận.</p>
        <p><b>2 · Kiểm đếm.</b> Bấm / và nhập SKU, nhấn Enter để tới dòng hàng. Chỉ nhập số nguyên theo đơn vị trên phiếu. Ví dụ nhận 9, đạt 8 thì từ chối 1. Ghi lý do khi có chênh lệch.</p>
        <p><b>3 · Đối chiếu.</b> Bấm Kiểm tra phiếu để xem tất cả dòng. Lưu nháp chỉ giữ dữ liệu trong trang đang mở.</p>
        <p><b>4 · Kết quả.</b> Lưu mã phiếu để tra cứu. Nếu mất phản hồi, gửi lại cùng yêu cầu. Không tạo lần nhận khác để thử lại.</p>
        <form method="dialog"><button>Đã hiểu</button></form>
    </dialog>
    <div id="toast" role="status" hidden></div>
    <noscript>Hãy bật JavaScript để tra cứu và xác nhận phiếu.</noscript>
</div>
@include('inventory::receipt-script')
@endsection
