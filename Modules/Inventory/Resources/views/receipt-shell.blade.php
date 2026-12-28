<style>
body:has(#receiving)>header{border-bottom:1px solid #364151}
body:has(#receiving)>header>div{max-width:none;padding:0 2%}
body:has(#receiving)>main{padding:24px 2.6%}
#rail{display:flex;flex-direction:column;gap:6px;padding:30px 14px;background:#151e29;border-right:1px solid #293442;color:#b6c3d4;width:210px;position:absolute;left:0;top:67px;min-height:calc(100vh - 67px);box-sizing:border-box}
#rail button{display:flex;align-items:center;gap:12px;font:500 14px system-ui;padding:13px 12px;background:none;color:inherit;border:none;border-radius:8px;cursor:pointer}
#rail button:hover,#rail button.active{background:#154046;color:#6de4d6}
#rail svg{width:18px;height:18px;stroke:currentColor;stroke-width:1.6;fill:none}
#rail strong{font-size:11px;color:#95a6bb;letter-spacing:1.45px;margin:0 12px 9px}
#rail hr{border:0;border-top:1px solid #354251;width:85%;margin:18px auto}
@media(min-width:1170px){body:has(#receiving){padding-left:210px}body:has(#receiving)>header{margin-left:-210px}body:has(#rail){background-image:linear-gradient(to right,#151e29 210px,transparent 210px)}}
@media(max-width:1169px){#rail{display:none}}
@media(max-width:650px){body:has(#receiving)>header nav{font-size:11px;gap:8px}body:has(#receiving)>header>div>a{font-size:14px}body:has(#receiving)>header>div{gap:6px;padding:0 12px}body:has(#receiving)>header button{padding:5px 8px}}

#rail button:disabled{opacity:.45;cursor:default}
#receiving #colorMode{margin-left:auto;font-size:12px;padding:5px 10px}
#receiving .crumb{flex-wrap:wrap}
#receiving .tools{margin-top:12px}
@media(min-width:1170px) and (max-width:1320px){
#receiving #count{grid-template-columns:1fr}
#receiving .summary{position:static}
}

/* UI-01: page-scoped layout and accessible light theme */
body:has(#receiving){background:#f4f6fb!important;color:#192641!important;min-height:100vh}
body:has(#receiving)>main{background:transparent!important;color:inherit;max-width:1600px;width:100%;min-width:0}
body:has(#receiving)>header{background:#172440!important;color:#fff!important}
body:has(#receiving)>header a,body:has(#receiving)>header button{color:#fff!important}
#rail{background:#fff;color:#40536b;border-color:#dce4ef}
#rail strong{color:#64748b}
#rail hr{border-color:#dce4ef}
#rail button:hover,#rail button.active{background:#e0f5f2;color:#087b73}
#rail button:focus-visible,#receiving button:focus-visible{outline:2px solid #0d9488;outline-offset:3px}
#receiving{--blue:#087f79}
#receiving .panel{box-shadow:0 8px 24px #152b4510}
#receiving .heading h1{color:var(--ink)!important}
#receiving .crumb b{color:var(--ink)}
@media(min-width:1170px){body:has(#receiving){padding-left:210px;background-image:linear-gradient(to right,#fff 210px,transparent 210px)!important}}
@media(max-width:1169px){#rail{display:flex;position:static;width:100%;min-height:0;flex-direction:row;flex-wrap:wrap;gap:6px;padding:10px;margin-bottom:16px;border:1px solid #dce4ef;border-radius:12px}#rail strong,#rail hr{display:none}#rail button{padding:9px 12px;font-size:13px}}
@media(max-width:680px){#rail button{flex:1 1 42%;justify-content:center}#receiving .modes{flex-wrap:wrap;gap:8px 16px}#receiving .steps{flex-wrap:wrap}#receiving .guide{padding:20px}#receiving .heading h1{font-size:26px}}
</style>
<style id="night" media="screen">
body:has(#receiving){background:#10171f;color:#e8eff7}
body:has(#receiving)>header{background:#19232f}
#receiving{--ink:#e8eff7;--muted:#aabbd0;--blue:#41d9c8;--line:#334252}
#receiving .steps{color:#aabbd0}
#receiving .steps li:before{background:#334252}
#receiving .steps b, #receiving .number, #receiving .sku i{background:#334252}
#receiving .current b{box-shadow:0 0 0 4px #163c42}
#receiving .past b{background:#163f37;color:#6ae5bc}
#receiving .panel, #receiving dialog{border:1px solid #334252;background:#19232f}
#receiving .meta{background:linear-gradient(105deg,#163c42,#19232f 45%)}
#receiving .secondary{color:#e8eff7;background:#19232f;border-color:#334252}
#receiving input:not([type=radio]){border:1px solid #334252;background:#19232f}
#receiving label{color:#e8eff7}
#receiving em{color:#ff9885}
#receiving .guide{background:linear-gradient(158deg,#163c42,#19232f)}
#receiving .guide b{color:#41d9c8}
#receiving .number,#receiving .sku i{color:#41d9c8;background:#163c42}
#receiving .titles{background:#10171f;color:#aabbd0}
#receiving .good{background:#163f37;color:#6ae5bc}
#receiving .bad{background:#3b3021;color:#ffd18d}
#receiving .warning{color:#ff9885}
#receiving .footnote,#receiving #noMatch{background:#10171f}
#receiving progress{background:#334252}
#receiving progress::-webkit-progress-value{background:#41d9c8}
#receiving progress::-webkit-progress-bar{background:#334252}
#receiving .pair.net{background:#163c42;color:#41d9c8}
#receiving .alert,#receiving #feedback:not(:empty){border:1px solid #71502b;color:#ffd18d;background:#3b3021}
html:has(#receiving){color-scheme:dark}
#receiving input:not([type=radio]){background:#121b26;border-color:#394858}
#receiving button:not(.secondary),#receiving .steps .current b{color:#052b2b}
#receiving .steps .current b{background:var(--blue)}
#receiving .dock{filter:hue-rotate(-62deg)}
body:has(#receiving)>header>div>a:before{background:linear-gradient(30deg,#13b4ac 50%,#64e9da 50%)}
body:has(#receiving)>header>div>a span{color:#64e9da}

#receiving .metrics button:not(.secondary){background:#19232f;color:#e8eff7}
#receiving .metrics button[aria-pressed=true]{background:#143438}
#receiving .tools button.secondary{background:#19232f}
#receiving .tools button.secondary:hover{background:#213349}


/* UI-01: dark theme overrides; toggled by existing #night script */
body:has(#receiving){background:#10171f!important;color:#e8eff7!important}
body:has(#receiving)>header{background:#19232f!important;color:#e8eff7!important}
#rail{background:#151e29;color:#b6c3d4;border-color:#334252}
#rail strong{color:#aabbd0}
#rail hr{border-color:#354251}
#rail button:hover,#rail button.active{background:#154046;color:#6de4d6}
#receiving{--blue:#41d9c8;color:var(--ink)}
#receiving .panel{box-shadow:0 8px 24px #0002}
#receiving .badge:not(.good):not(.bad){background:#334252;color:#e8eff7}
#receiving #feedback.success{color:#6ae5bc;background:#163f37;border-color:#286451}
@media(min-width:1170px){body:has(#receiving){background-image:linear-gradient(to right,#151e29 210px,transparent 210px)!important}}
</style>
<aside id="rail"><strong>QUẢN LÝ KHO</strong><button type="button" data-i="0"><svg><use href="#box"/></svg>Nhận hàng</button>
<button type="button" data-i="1"><svg><use href="#find"/></svg>Tra cứu phiếu</button>
<hr><strong>THAO TÁC</strong><button type="button" data-i="2"><svg><use href="#paper"/></svg>Chọn chứng từ</button>
@if($draft && !$blocked)
<button type="button" data-i="3"><svg><use href="#list"/></svg>Kiểm tra phiếu</button>
<button type="button" data-i="4"><svg><use href="#paper"/></svg>Báo cáo</button>
<button type="button" data-i="5"><svg><use href="#swap"/></svg>Xuất CSV</button>
@endif
</aside>
