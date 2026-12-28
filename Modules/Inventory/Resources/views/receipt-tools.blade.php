<style>
#receiving .metrics{display:grid;grid-template-columns:repeat(4,1fr);gap:14px;margin-bottom:16px}
#receiving .metrics button{background:white;color:var(--ink);border:1px solid var(--line);justify-content:start;text-align:left;padding:13px 17px;gap:14px;border-radius:13px}
#receiving .metrics button[aria-pressed=true]{border-color:var(--blue);box-shadow:0 0 0 1px var(--blue)}
#receiving .metrics svg{color:var(--tone);width:40px;height:40px;padding:10px;background:color-mix(in srgb,var(--tone) 13%,transparent);border-radius:12px}
#receiving .metrics b{display:block;font-size:22px}
#receiving .metrics small{font-weight:500}
#receiving .tools{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin:8px 0}
#receiving .tools button{font-size:13px;padding:8px 12px}
#receiving .tools button:hover{border-color:var(--blue)}
#receiving .tools button:disabled{opacity:.48}
#receiving #toolNote{margin:0 0 14px;font-size:13px;color:var(--muted)}
#receiving #report{width:min(1040px,94vw);max-height:90vh;overflow:auto}
#receiving #report table{border-collapse:collapse;width:100%;font-size:13px;white-space:nowrap}
#receiving #report td,#receiving #report th{text-align:left;padding:12px 9px;border-bottom:1px solid var(--line)}
#receiving #report td:last-child{white-space:normal;min-width:150px}
#receiving #report .sheet{overflow:auto;margin:16px 0}
#receiving .focusRow{outline:2px solid var(--blue);outline-offset:-3px}
@media(max-width:800px){
 #receiving .metrics{grid-template-columns:1fr 1fr;gap:9px}
 #receiving .metrics button{padding:10px;gap:8px}
 #receiving .metrics svg{width:30px;height:30px;padding:6px}
 #receiving .metrics small{font-size:12px}
 #receiving .tools button{padding:8px;flex:auto}
}
@media print{
 @page{size:landscape;margin:12mm}
 body:has(#report[open]){padding:0!important;background:white!important}
 body:has(#report[open]) *{visibility:hidden}
 body:has(#report[open]) :is(header,#rail),#receiving:has(#report[open]) > :not(#countPanel),#countPanel:has(#report[open]) > :not(#report){display:none!important}
 body:has(#report[open]) main{margin:0;padding:0;max-width:none}
 #receiving #report[open],#receiving #report[open] *{visibility:visible;color:black!important;overflow:visible;background:white!important}
 #receiving #report[open]{position:static;inset:auto;margin:0;width:100%;height:auto;max-width:none;max-height:none;border:none;box-shadow:none}
 #receiving #report[open] .tools, #receiving #report[open]::backdrop{display:none}
 #receiving #report[open] table{white-space:normal;font-size:10px;table-layout:fixed}
 #receiving #report[open] tr{break-inside:avoid}
}
</style>
<section class="panel" hidden id="resultPanel" aria-labelledby="resultTitle" tabindex="-1">
    <span class="badge good">Đã đối soát</span>
    <h2 id="resultTitle">Kết quả nhận hàng</h2>
    <p>Mã phiếu <b id="receiptCode"></b></p>
    <div id="resultLines"></div>
    <div class="tools">
        <button type="button" class="secondary" id="copyCode">Sao chép mã phiếu</button>
        <button type="button" id="openSaved">Xem phiếu đã lưu</button>
    </div>
</section>
<div class="metrics"  aria-label="Lọc dòng hàng">
    @foreach([['all','Tất cả dòng','box','#648aff'],['ok','Khớp số lượng','check','#16af87'],['diff','Có chênh lệch','swap','#ef9833'],['todo','Cần kiểm tra','list','#a07bea']] as [$key,$label,$icon,$color])
        <button type="button" data-state="{{ $key }}" style="--tone:{{ $color }}" aria-pressed="{{ $loop->first?'true':'false' }}">
            <svg><use href="#{{ $icon }}"/></svg><span><small>{{ $label }}</small><b>0</b></span>
        </button>
    @endforeach
</div>
<div class="tools">
    <button class="secondary" id="scan"><svg><use href="#find"/></svg>Tìm SKU</button>
    <button class="secondary" id="nextRow">Dòng cần kiểm tra</button>
    <button class="secondary" id="saveDraft"><svg><use href="#paper"/></svg>Lưu nháp</button>
    <button class="secondary" id="restoreDraft" disabled>Khôi phục</button>
    <button class="secondary" id="openReport"><svg><use href="#list"/></svg>Báo cáo</button>
    <button class="secondary" id="csv">Xuất CSV</button>
</div>
<div id="toolNote" role="status">Chọn thẻ để lọc · Nhấn / để tìm SKU, Enter để đến dòng hàng · Bản nháp chỉ giữ đến khi rời trang.</div>
<dialog id="report" aria-labelledby="reportName">
    <h2 id="reportName">Bảng đối chiếu hàng nhận</h2>
    <p>{{ $draft['source_id'] }} · {{ $draft['warehouse_id'] }} / {{ $draft['location_id'] }} · Phiên bản {{ $draft['source_version'] }}</p>
    <p id="sheetStatus"></p>
    <div class="sheet"><table><thead></thead><tbody></tbody></table></div>
    <div class="tools">
        <button class="secondary" id="closeReport">Đóng</button>
        <button class="secondary" id="exportReport">Xuất CSV</button>
        <button id="printReport">In / Lưu PDF</button>
    </div>
</dialog>
