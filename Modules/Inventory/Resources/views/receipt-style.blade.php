<style>
body:has(#receiving){margin:0;background:#f4f6fb;color:#192641;font:14px/1.5 system-ui,sans-serif}
body:has(#receiving)>header{background:#172440;color:white}
body:has(#receiving)>header>div,body:has(#receiving)>header nav, #receiving .heading, #receiving .bar, #receiving .toolbar, #receiving .pair, #receiving .reviewLine{display:flex;align-items:center;justify-content:space-between;gap:16px}
body:has(#receiving)>header>div,body:has(#receiving)>main{box-sizing:border-box;max-width:1380px;margin:auto;padding:0 4%}
body:has(#receiving)>main{padding-block:26px 50px}
body:has(#receiving)>header>div{min-height:66px}
body:has(#receiving)>header nav{gap:24px}
body:has(#receiving)>header a,body:has(#receiving)>header button{font:inherit;color:white;text-decoration:none}
body:has(#receiving)>header>div>a{font-size:18px;font-weight:800;letter-spacing:-.5px;display:flex;align-items:center}
body:has(#receiving)>header>div>a:before{content:"";width:30px;height:30px;background:linear-gradient(30deg,#867ffe 50%,#b9b6ff 50%);clip-path:polygon(50% 0,98% 25%,98% 75%,50% 100%,2% 75%,2% 25%);margin-right:10px}
body:has(#receiving)>header>div>a span{color:#a9b3ff}
body:has(#receiving)>header form{margin:0}
body:has(#receiving)>header button{border:1px solid #55617b;border-radius:7px;padding:6px 14px;background:none;cursor:pointer}
#receiving{--ink:#192641;--muted:#5d6e87;--blue:#5144dc;--line:#e3e8f2;color:var(--ink);font-variant-numeric:tabular-nums;overflow-wrap:anywhere}
#receiving *{box-sizing:border-box;min-width:0}
#receiving [hidden]{display:none!important}
#receiving .warning:empty,#receiving #feedback:empty{display:none}
#receiving fieldset{margin:0;padding:0;border:0}
#receiving svg:not(.dock){width:18px;height:18px;stroke:currentColor;fill:none;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round;flex-shrink:0}
#receiving .crumb, #receiving .steps, #receiving .steps li, #receiving .modes, #receiving .modes label, #receiving .meta, #receiving .sku, #receiving .footnote, #receiving .summary h2, #receiving .summary small, #receiving .metaItem small, #receiving .toolbar h2, #receiving .bar small{display:flex;align-items:center;gap:9px}
#receiving .crumb, #receiving small{color:var(--muted);font-size:13px}
#receiving a{text-decoration:none;color:inherit}
#receiving .crumb span{color:#8996ac}
#receiving h1,#receiving h2,#receiving h3{margin:0;font-weight:700;color:var(--ink)}
#receiving h1{font-size:31px;letter-spacing:-1px}
#receiving h2{font-size:18px;letter-spacing:-.35px}
#receiving h3{font-size:14px}
#receiving .heading{margin:8px 0 22px}
#receiving p{color:var(--muted);margin:6px 0 18px}
#receiving .steps{list-style:none;margin:0;padding:0;color:#65738b;font-size:13px;font-weight:600}
#receiving .steps li:before{content:"";height:1px;background:#cdd5e5;width:38px}
#receiving .steps li:first-child:before{display:none}
#receiving .steps b, #receiving .number, #receiving .sku i{display:grid;place-items:center;background:#e5eaf3;border-radius:50%;width:26px;height:26px;font-size:12px}
#receiving .steps .current{color:var(--blue)}
#receiving .current b{color:white;background:var(--blue);box-shadow:0 0 0 4px #e4e3ff}
#receiving .past b{font-size:0;background:#def5ed;color:#087861}
#receiving .past b:after{content:"✓";font-size:14px;position:absolute}
#receiving .panel, #receiving dialog{border:1px solid #dfe5ef;border-radius:16px;box-shadow:0 3px 9px #1d325205;background:white}
#receiving .pad{padding:30px}
#receiving .meta{padding:18px 26px;gap:3%;margin-bottom:22px;background:linear-gradient(105deg,#eff0ff,white 34%)}
#receiving .dock{width:144px;height:96px;flex:none}
#receiving .ref{flex:1.4}
#receiving .ref h2{font-size:21px;margin:3px 0}
#receiving .ref span{font-size:13px;color:var(--muted)}
#receiving .metaItem{flex:1;padding:4px 0 4px 3%;border-left:1px solid var(--line)}
#receiving .metaItem b{display:block;margin-top:7px;font-size:16px}
#receiving .metaItem svg, #receiving .summary h2 svg, #receiving .footnote svg{color:var(--blue)}
#receiving button,#receiving .secondary{display:inline-flex;justify-content:center;align-items:center;gap:8px;font:600 14px system-ui;color:white;background:var(--blue);padding:12px 18px;border:1px solid transparent;border-radius:9px;cursor:pointer}
#receiving .secondary{color:#34415c;background:white;border-color:#d6deeb}
#receiving button:hover{filter:brightness(.94)}
#receiving button:disabled{opacity:.55;cursor:not-allowed}
#receiving input:focus,#receiving button:focus-visible{outline:3px solid #c9ceff;outline-offset:1px}
#receiving input:not([type=radio]){border-radius:8px;border:1px solid #cbd5e4;padding:10px 11px;display:block;width:100%;margin-top:6px;background:white;font:400 14px/1.45 system-ui;color:var(--ink)}
#receiving input::placeholder{color:#8190a7}
#receiving input[aria-invalid=true]{border-color:#c43823}
#receiving label{font-size:13px;font-weight:600;color:#354361}
#receiving em{color:#c2410c;font-style:normal}
#receiving .lookup,#receiving #count{display:grid;grid-template-columns:minmax(0,1fr) 310px;gap:22px}
#receiving .lookup{overflow:hidden;gap:0}
#receiving .guide{background:linear-gradient(158deg,#eeefff,#f9fbff);padding:26px 32px;border-left:1px solid var(--line)}
#receiving .guide .dock{display:block;margin:0 auto 16px;width:180px;height:114px}
#receiving .guide b{display:block;margin:16px 0 3px;color:#393796}
#receiving .guide p{font-size:13px}
#receiving .modes{border-bottom:1px solid var(--line);gap:24px;padding:0 30px}
#receiving .modes label{position:relative;padding:18px 0;color:var(--muted);cursor:pointer}
#receiving .modes input{position:absolute;opacity:0}
#receiving .modes label:has(:checked){box-shadow:0 2px var(--blue);color:var(--blue)}
#receiving .modes label:focus-within{outline:2px solid #bbbaff}
#receiving .fields{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px 20px}
#receiving .bar{border-top:1px solid var(--line);margin-top:24px;padding-top:20px}
#receiving .bar small{max-width:65%}
#receiving .items{align-self:start;overflow:hidden}
#receiving .toolbar{padding:20px 22px}
#receiving .number,#receiving .sku i{color:#5248d8;background:#eeedff}
#receiving .search{position:relative;width:210px}
#receiving .search svg{position:absolute;left:11px;top:10px;color:var(--muted)}
#receiving .search input[type=search]{margin:0;font-size:13px;padding:8px 9px 8px 36px}
#receiving .gridrow{display:grid;align-items:center;grid-template-columns:minmax(130px,1.8fr) .8fr 1fr 1fr .75fr .95fr;gap:10px;text-align:center;font-weight:600}
#receiving .titles{background:#f6f8fc;padding:12px 22px;color:#51617b;font-size:12px;border-top:1px solid var(--line)}
#receiving .titles span:first-child{text-align:left}
#receiving article{border-top:1px solid var(--line);padding:20px 22px}
#receiving .sku{text-align:left;gap:11px}
#receiving .sku i{width:38px;height:38px;border-radius:10px;flex:none}
#receiving .sku i svg{width:21px;height:21px}
#receiving .sku small{font-size:12px;font-weight:400}
#receiving .gridrow>:not(.sku) small{display:none}
#receiving .gridrow input[type=number]{margin:0 auto;padding:8px 4px;text-align:center;font-weight:600;appearance:textfield;max-width:88px}
#receiving input::-webkit-inner-spin-button{appearance:none}
#receiving .badge{display:inline-flex;align-items:center;justify-content:center;padding:4px 10px;border-radius:7px;font-weight:600;font-size:12px;background:#edf1f6;color:#53617a}
#receiving .good{background:#def7ee;color:#097159}
#receiving .bad{background:#fff1da;color:#a74a0b}
#receiving .extras{display:flex;gap:14px;flex-wrap:wrap}
#receiving .extras label{margin-top:16px;flex:1 1 130px}
#receiving .extras .reason{flex:2 1 205px}
#receiving .warning{color:#ad381d;margin:10px 0 0;font-size:13px}
#receiving .footnote,#receiving #noMatch{margin:0;padding:16px 22px;color:var(--muted);background:#fafbfe;border-top:1px solid var(--line);font-size:12px}
#receiving .summary{padding:22px;align-self:start;position:sticky;top:14px}
#receiving .pair{margin-top:13px;color:var(--muted);font-size:14px}
#receiving .pair b{color:var(--ink)}
#receiving progress{width:100%;height:7px;border:none;display:block;background:#ebedf6;border-radius:10px;overflow:hidden;accent-color:var(--blue);margin:10px 0 18px}
#receiving progress::-webkit-progress-value{background:#574ae5}
#receiving progress::-webkit-progress-bar{background:#ebedf6}
#receiving .group{border-top:1px solid var(--line);padding:4px 0}
#receiving .pair.net{background:#f1f1ff;padding:11px 12px;border-radius:9px;color:#4336c5;font-weight:600}
#receiving .pair.net b{font-size:18px;color:inherit}
#receiving .summary button{width:100%;margin-top:18px}
#receiving .summary small{margin-top:12px;font-size:12px;justify-content:center}
#receiving .alert,#receiving #feedback:not(:empty){display:flex;align-items:flex-start;gap:9px;border:1px solid #f9d6a4;color:#944009;background:#fffaef;padding:12px 14px;margin:16px 0;border-radius:9px;font-size:13px}
#receiving #feedback.success{color:#076044;background:#ecfcf6;border-color:#bfecdb}
#receiving dialog{color:var(--ink);width:min(480px,94vw);padding:26px;margin:auto;max-height:86vh;overflow:auto}
#receiving dialog::backdrop{background:#10163288}
#receiving .reviewLine{padding:12px 0;border-top:1px solid var(--line)}
@media(max-width:1090px){
#receiving #count{grid-template-columns:1fr}
#receiving .summary{position:static}
#receiving .meta{padding:16px}
#receiving .dock{width:105px}
}
@media(max-width:840px){
#receiving .lookup{grid-template-columns:1fr}
#receiving .guide{border:none}
#receiving .meta{display:grid;grid-template-columns:1fr 1fr;gap:14px}
#receiving .metaItem{padding:0;border:0}
#receiving .meta .secondary{grid-column:1/-1}
#receiving .heading{align-items:start;flex-direction:column}
}
@media(max-width:680px){
body:has(#receiving)>main,body:has(#receiving)>header>div{padding:14px}
body:has(#receiving)>header nav{gap:10px;font-size:12px;flex-wrap:wrap}
#receiving .steps{gap:6px}
#receiving .steps li{font-size:12px;gap:5px}
#receiving .steps li:before{width:10px}
#receiving .steps b{width:21px;height:21px}
#receiving .toolbar,#receiving .bar{align-items:stretch;flex-direction:column}
#receiving .search,#receiving .bar small{max-width:none;width:100%}
#receiving .gridrow{grid-template-columns:repeat(4,minmax(0,1fr));font-size:14px}
#receiving .titles{display:none}
#receiving .sku{grid-column:span 3}
#receiving .gridrow>:not(.sku) small{display:block;font-size:11px;font-weight:500;margin-bottom:5px}
#receiving .pad,#receiving article,#receiving .toolbar{padding:16px}
#receiving .fields{grid-template-columns:1fr}
#receiving .modes{padding:0 14px;gap:14px}
#receiving input:not([type=radio]){font-size:16px}
#receiving .extras .reason{flex-basis:100%}
}
#receiving .steps{flex-wrap:wrap}
#receiving #helpButton{font-size:12px;padding:5px 10px}
#receiving #resultPanel{margin-bottom:20px;border-left:5px solid #17ae93;padding:22px}
#resultPanel h2{margin-top:10px}
#resultPanel .pair{border-top:1px solid var(--line);padding:10px 0;flex-wrap:wrap}
#receiving #toast{position:fixed;z-index:99;bottom:18px;left:50%;transform:translateX(-50%);max-width:94vw;width:max-content;padding:12px 20px;border-radius:12px;color:white;background:#126659;box-shadow:0 10px 32px #0003;pointer-events:none}
#receiving .share{display:flex;height:7px;border-radius:6px;overflow:hidden;background:#e2953d;margin:10px 0 6px}
#receiving .share i{background:#16b497}
#receiving .splitText{font-size:12px;color:var(--muted)}
#receiving #guideBox{max-width:min(94vw,530px);max-height:88vh;overflow:auto}
#receiving #review{max-height:89vh;overflow:auto}
#receiving #review .reviewLine{align-items:flex-start;flex-wrap:wrap;gap:4px}
#receiving #review .reviewLine small{width:100%;font-weight:400}
#receiving #count[aria-busy=true] #submitReceipt:before{content:"";width:14px;height:14px;border:2px solid currentColor;border-top-color:transparent;border-radius:50%;animation:whspin .7s linear infinite}
@keyframes whspin{to{transform:rotate(360deg)}}
@media(prefers-reduced-motion:reduce){#receiving #count[aria-busy=true] #submitReceipt:before{animation:none}}
@media(max-width:680px){
#receiving .steps{display:grid;grid-template-columns:1fr 1fr;gap:7px 18px}
#receiving .steps li:before{display:none}
#receiving .crumb a,#receiving .crumb span{display:none}
#receiving .crumb{gap:7px}
body>header>div,body>header nav{flex-wrap:wrap;gap:8px}
}
</style>
