{{-- contract: 015-print-and-printer-profiles v1 --}}
{{-- Document CSS, scoped to .pd. Used by the print layout and by the K4 preview. --}}
.pd{font-family:'Fira Sans','Noto Sans Bengali',sans-serif;color:#000;line-height:1.35;font-variant-numeric:tabular-nums;word-break:break-word;overflow-wrap:anywhere}
.pd *{box-sizing:border-box}
.pd .num{text-align:right;white-space:nowrap}
.pd-reprint{border:.4mm solid #000;text-align:center;font-weight:600;letter-spacing:.1em;padding:.8mm 0;margin-bottom:2mm}
.pd-head{text-align:center;margin-bottom:2mm}
.pd-head img{max-width:60%;max-height:16mm;object-fit:contain;margin:0 auto 1mm;display:block}
.pd-co{font-weight:600;font-size:1.2em}
.pd-title{text-align:center;font-weight:600;margin:2mm 0;padding:1mm 0;border-top:.3mm solid #000;border-bottom:.3mm solid #000}
.pd-meta{margin:0 0 2mm}
.pd-meta div{display:flex;justify-content:space-between;gap:2mm}
.pd-meta dt{font-weight:500}
.pd-meta dd{margin:0;text-align:right}
.pd table{width:100%;border-collapse:collapse}
.pd thead{display:table-header-group}
.pd tr,.pd .pd-line{break-inside:avoid;page-break-inside:avoid}
.pd th{font-weight:600;text-align:left;border-bottom:.3mm solid #000;padding:.8mm 1mm}
.pd th.num{text-align:right}
.pd td{padding:.8mm 1mm;border-bottom:.15mm solid #888;vertical-align:top}
.pd-line{padding:1mm 0;border-bottom:.15mm dashed #666}
.pd-line .n{font-weight:500}
.pd-line .d{display:flex;justify-content:space-between;gap:2mm}
.pd-tot{margin:2mm 0 0 auto;width:100%}
.pd-wide .pd-tot{width:60%}
.pd-tot div{display:flex;justify-content:space-between;gap:2mm;padding:.5mm 0;break-inside:avoid}
.pd-tot .s{font-weight:600;border-top:.3mm solid #000;font-size:1.08em}
.pd-note{margin-top:2mm;font-weight:600;text-align:center}
.pd-foot{margin-top:3mm;text-align:center;border-top:.15mm dashed #666;padding-top:1.5mm}
