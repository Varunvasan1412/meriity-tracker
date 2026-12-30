<style>
@font-face { font-family: Inter; font-weight: normal; src: url("{{ resource_path('fonts/Inter-Regular.ttf') }}") format("truetype"); }
@font-face { font-family: Inter; font-weight: bold; src: url("{{ resource_path('fonts/Inter-Bold.ttf') }}") format("truetype"); }
@page { margin: 36px 40px 50px; }
body { font: 9pt/1.4 Inter, "DejaVu Sans"; color: #101010; }
table { width: 100%; border-collapse: collapse; } td, th { vertical-align: top; text-align: left; }
tr { page-break-inside: avoid; } p { margin: 0; }
.top { margin-bottom: 14px; border-bottom: 2px solid #093160; } .top td { padding-bottom: 9px; vertical-align: bottom; } .top img { height: 30px; }
.top .kind { text-align: right; color: #5A5664; font-size: 8pt; }
h1 { margin: 0; font-size: 19pt; line-height: 1.15; color: #093160; } .sub { margin: 3px 0 13px; color: #5A5664; }
h2 { margin: 17px 0 5px; font-size: 11.5pt; color: #093160; page-break-after: avoid; } h2 small { font-weight: normal; font-size: 8pt; color: #5A5664; }
h3 { margin: 9px 0 2px; font-size: 9pt; page-break-after: avoid; }
.key { padding: 11px 14px; background: #093160; color: #fff; font-size: 12.5pt; font-weight: bold; line-height: 1.3; }
.two { margin-top: 4px; } .two td { width: 50%; } .two td + td { padding-left: 18px; } ul { margin: 0 0 0 13px; padding: 0; } li { margin-bottom: 2px; }
.list th { padding: 4px 6px; border-bottom: 1px solid #101010; font-size: 7.8pt; font-weight: bold; color: #5A5664; }
.list td { padding: 4.5px 6px; border-bottom: 0.6px solid #DAD8E0; font-size: 8.6pt; } .list th:first-child, .list td:first-child { padding-left: 0; } .list th:last-child, .list td:last-child { padding-right: 0; }
.list th.r, .list td.r { text-align: right; white-space: nowrap; } .list .big { font-size: 10pt; font-weight: bold; } .list tr.sum td { border-top: 1px solid #101010; border-bottom: 0; font-weight: bold; }
.mute { color: #5A5664; } small { font-size: 7.6pt; color: #5A5664; }
.good { color: #1E7145; } .watch { color: #8A5300; } .risk, .bad, .late { color: #C0242B; } .idle { color: #5A5664; } .st { font-weight: bold; white-space: nowrap; }
.track { width: 100%; height: 7px; background: #E4E2EA; } .fill { height: 7px; background: #093160; }
.tiles td { width: 25%; padding: 10px 12px; border: 0.8px solid #DAD8E0; } .tiles b { display: block; font-size: 19pt; line-height: 1.1; color: #093160; } .tiles span { color: #5A5664; font-size: 8pt; }
.ask { margin-top: 14px; padding: 9px 13px 10px; border: 1px solid #C0242B; } .ask h2 { margin-top: 0; color: #C0242B; }
.note { margin-top: 13px; } .break { page-break-before: always; } .defs td { padding: 3px 0; font-size: 8pt; border: 0; } .defs td:first-child { width: 130px; font-weight: bold; }
.chart { width: 100%; } .ref { width: 66px; white-space: nowrap; }
</style>
