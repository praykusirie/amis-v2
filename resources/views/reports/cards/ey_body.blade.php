@php($b = $d['body'])
<table class="info" style="margin: 8px 0">
    <tr>
        <td colspan="2"><span class="lbl">Student's Name:</span> {{ strtoupper($d['student']['name']) }}</td>
        <td><span class="lbl">Class:</span> {{ $d['class']['name'] }}</td>
    </tr>
    <tr>
        <td><span class="lbl">Term:</span> {{ $d['term']['name'] }}</td>
        <td colspan="2"><span class="lbl">Academic Year:</span> {{ $d['term']['academic_year'] }}</td>
    </tr>
</table>

@foreach ($b['categories'] as $cat)
<table class="grid" style="margin-top: 6px">
    <tr>
        <th style="text-align: left">{{ $cat['name'] }}</th>
        @foreach ($b['scale'] as $option)
        <th style="width: 14%">{{ $option['label'] }}</th>
        @endforeach
    </tr>
    @foreach ($cat['skills'] as $skill)
    <tr>
        <td class="l">{{ $skill['label'] }}</td>
        @foreach ($b['scale'] as $option)
        <td>{{ $skill['rating'] === $option['label'] ? '✓' : '' }}</td>
        @endforeach
    </tr>
    @endforeach
</table>
@endforeach

@if (($b['show_scale_box'] ?? false) && $b['scale'] !== [])
<div class="box">
    <div class="t">Rating scale</div>
    @foreach ($b['scale'] as $option)
    <div><b>{{ $option['label'] }}</b>@if ($option['legend']) ({{ $option['legend'] }})@endif @if ($option['description']) - {{ $option['description'] }}@endif</div>
    @endforeach
</div>
@endif
