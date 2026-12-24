<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Student Progress Report</title>
<style>
@page { margin: 20px 24px; }
body { font-family: 'DejaVu Sans', sans-serif; font-size: {{ $px }}px; color: #111; margin: 0; }
table { border-collapse: collapse; width: 100%; }
.head td { vertical-align: middle; text-align: center; }
.head img { height: 56px; }
.school { font-size: {{ $px + 7 }}px; font-weight: bold; margin: 0 0 2px 0; }
.title { font-size: {{ $px + 4 }}px; font-weight: bold; color: #c41230; margin: 0; letter-spacing: 1px; }
.grid td, .grid th { border: 1px solid #222; padding: 3px 4px; text-align: center; }
.grid th { background: #f1f1f1; }
.grid td.l { text-align: left; }
.info td { border: 1px solid #222; padding: 4px 6px; text-align: left; vertical-align: top; }
.lbl { font-weight: bold; }
.box { border: 1px solid #222; padding: 6px 8px; margin-top: 8px; }
.box .t { font-weight: bold; text-decoration: underline; margin-bottom: 4px; }
.comment { min-height: 70px; white-space: pre-wrap; }
.sig td { border: 1px solid #222; padding: 5px 8px; vertical-align: top; height: 70px; width: 50%; }
.sig img { height: 38px; }
.foot { margin-top: 8px; text-align: center; font-size: {{ $px - 1 }}px; color: #444; }
.watermark { position: fixed; top: 38%; left: 6%; font-size: 150px; font-weight: bold; color: #e6e6e6; transform: rotate(-35deg); z-index: -1; }
.muted { color: #666; }
</style>
</head>
<body>
@if ($d['provisional'])
<div class="watermark">DRAFT</div>
@endif

<table class="head">
    <tr>
        <td style="width: 18%">@if (isset($img['logo']))<img src="{{ $img['logo'] }}" alt="">@endif</td>
        <td>
            <p class="school">{{ strtoupper($d['school']['name']) }}</p>
            <p class="title">STUDENT PROGRESS REPORT</p>
        </td>
        <td style="width: 18%">@if (isset($img['report_logo']))<img src="{{ $img['report_logo'] }}" alt="">@endif</td>
    </tr>
</table>

@yield('content')

<div class="box">
    <div class="t">{{ $d['comment']['label'] }}:</div>
    <div class="comment">{{ $d['comment']['text'] }}</div>
</div>

<table class="sig" style="margin-top: 8px">
    <tr>
        @foreach ($d['signatories'] as $slot => $s)
        <td>
            <b>{{ $slot === 'homeroom' ? 'Homeroom Teacher' : ($s['title'] ?? 'Head') }}</b>: {{ $s['name'] }}<br>
            @php($key = $slot === 'homeroom' ? 'homeroom_signature' : ($d['template']['key'] === 'secondary' ? 'secondary_head_signature' : 'primary_head_signature'))
            @if (isset($img[$key]))<img src="{{ $img[$key] }}" alt="">@endif
            @if ($slot === 'head' && isset($img['stamp']))<img src="{{ $img['stamp'] }}" alt="" style="height: 44px">@endif
        </td>
        @endforeach
        <td style="width: 24%"><b>Date</b>: {{ $printedOn }}</td>
    </tr>
</table>

@if ($d['footer'] !== '')
<div class="foot">{{ $d['footer'] }}@if ($d['school']['motto'] !== '') &nbsp;|&nbsp; {{ $d['school']['motto'] }}@endif</div>
@endif
</body>
</html>
