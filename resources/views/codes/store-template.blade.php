<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>{{ $business->name }} QR template</title>
    <style>
        *{box-sizing:border-box}body{margin:0;background:#eef0f4;color:#040B26;font-family:Arial,sans-serif}.toolbar{position:sticky;top:0;padding:12px;text-align:center;background:#040B26;color:white}.toolbar button{border:0;border-radius:10px;background:#FE6207;color:#fff;padding:11px 18px;font-weight:700}.sheet{margin:24px auto;background:#fff;box-shadow:0 8px 30px #0002}.card{display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;padding:20px}.qr svg{display:block;width:100%;height:100%}.name{font-weight:800}.url{margin-top:8px;color:#64748b;word-break:break-all}.business-card{width:85.6mm;height:54mm}.business-card .qr{width:28mm;height:28mm}.product-label{width:60mm;height:40mm}.product-label .qr{width:25mm;height:25mm}.table-card{width:148mm;height:210mm;border:12px solid #FE6207}.table-card .qr{width:90mm;height:90mm}.table-card .name{font-size:28px}.social-post{width:1080px;height:1080px;max-width:90vw;max-height:90vw;background:#040B26;color:#fff}.social-post .qr{width:42%;height:42%;padding:18px;background:white;border-radius:28px}.social-post .name{font-size:48px}.a4{width:210mm;min-height:297mm;padding:10mm;display:grid;grid-template-columns:repeat(3,1fr);gap:5mm}.a4 .card{height:60mm;border:1px dashed #ccd2dc}.a4 .qr{width:34mm;height:34mm}@media print{body{background:#fff}.toolbar{display:none}.sheet{margin:0;box-shadow:none}}
    </style>
</head>
<body>
<div class="toolbar"><button onclick="window.print()">Print / Save PDF</button></div>
@if($template === 'a4')
<main class="sheet a4">@for($i=0;$i<12;$i++)<div class="card"><div class="qr">{!! $qr !!}</div><div class="name">{{ $business->name }}</div><div class="url">Scan to shop</div></div>@endfor</main>
@else
<main class="sheet card {{ $template }}"><div class="qr">{!! $qr !!}</div><div class="name">{{ $business->name }}</div><div class="url">Scan to view our store<br>{{ $publicUrl }}</div></main>
@endif
</body>
</html>
